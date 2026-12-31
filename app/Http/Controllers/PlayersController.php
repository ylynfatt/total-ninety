<?php

namespace App\Http\Controllers;

use App\Enums\PlayerPosition;
use App\Http\Requests\StorePlayerRequest;
use App\Http\Requests\UpdatePlayerRequest;
use App\Models\GameEvent;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A team's squad. Players are the missing half of match events: the gamecast
 * editor has always offered goal-scorer, assist and substitution pickers, but
 * nothing could put anyone in them until a team had a roster.
 *
 * Managing a roster is a team mutation, so it follows TeamPolicy's
 * creator-only rule rather than carrying a policy of its own.
 */
class PlayersController extends Controller
{
    public function index(Team $team): Response
    {
        $this->authorize('update', $team);

        return Inertia::render('Teams/Players', [
            'team' => $team->only(['id', 'name', 'acronym', 'primary_colour', 'secondary_colour', 'logo_url']),
            'players' => $this->roster($team),
            'positions' => collect(PlayerPosition::cases())
                ->map(fn (PlayerPosition $position): array => [
                    'value' => $position->value,
                    'label' => $position->label(),
                ])
                ->all(),
        ]);
    }

    public function store(StorePlayerRequest $request, Team $team): RedirectResponse
    {
        $player = $team->players()->create($request->validated());

        return back()->with('status', "{$player->full_name} added to the squad.");
    }

    public function update(UpdatePlayerRequest $request, Team $team, Player $player): RedirectResponse
    {
        $player->update($request->validated());

        return back()->with('status', "{$player->full_name} updated.");
    }

    public function destroy(Team $team, Player $player): RedirectResponse
    {
        $this->authorize('update', $team);

        if ($player->appearsInGameEvents()) {
            return back()->withErrors([
                'delete' => "{$player->full_name} appears in a match timeline and cannot be removed. Clear those events first.",
            ]);
        }

        $name = $player->full_name;
        $player->delete();

        return back()->with('status', "{$name} removed from the squad.");
    }

    /**
     * Squad list for the management page, flagging who can still be removed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function roster(Team $team): array
    {
        $players = $team->players()->get();

        $credited = $this->playerIdsWithHistory($players->pluck('id')->all());

        return $players
            ->map(fn (Player $player): array => [
                'id' => $player->id,
                'first_name' => $player->first_name,
                'last_name' => $player->last_name,
                'full_name' => $player->full_name,
                'shirt_number' => $player->shirt_number,
                'position' => $player->position?->value,
                'position_label' => $player->position?->label(),
                'date_of_birth' => $player->date_of_birth?->toDateString(),
                'locked' => in_array($player->id, $credited, true),
            ])
            ->all();
    }

    /**
     * Which of the given players any game event credits, in one query rather
     * than one per player.
     *
     * @param  array<int, int>  $playerIds
     * @return array<int, int>
     */
    private function playerIdsWithHistory(array $playerIds): array
    {
        if ($playerIds === []) {
            return [];
        }

        return GameEvent::query()
            ->where(fn ($query) => $query
                ->whereIn('player_id', $playerIds)
                ->orWhereIn('assist_player_id', $playerIds)
                ->orWhereIn('secondary_player_id', $playerIds))
            ->get(['player_id', 'assist_player_id', 'secondary_player_id'])
            ->flatMap(fn (GameEvent $event): array => [$event->player_id, $event->assist_player_id, $event->secondary_player_id])
            ->filter(fn (?int $id): bool => $id !== null && in_array($id, $playerIds, true))
            ->unique()
            ->values()
            ->all();
    }
}
