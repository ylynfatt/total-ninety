<?php

namespace App\Http\Controllers;

use App\Enums\GameEventType;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\League;
use App\Models\Player;
use App\Models\Season;
use App\Models\Stage;
use App\Models\Team;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public gamecast for a single fixture: the live score plus a chronological
 * timeline of events (goals, cards, subs, commentary).
 *
 * The page subscribes to the `game.{id}` channel — ScoreUpdated patches the
 * scoreline in place, while GameEventRecorded triggers a scoped reload of the
 * `events` prop (the broadcast payload carries only IDs, so we re-resolve the
 * names server-side rather than duplicating a lookup table on the client).
 */
class GamecastController extends Controller
{
    public function show(League $league, Season $season, Stage $stage, Game $game): Response
    {
        $this->ensureChain($league, $season, $stage, $game);
        $this->authorize('view', $game);

        $canUpdate = request()->user()?->can('update', $game) ?? false;

        $game->load([
            'homeTeam:id,name,acronym',
            'awayTeam:id,name,acronym',
            // Squads for the event pickers, eager-loaded with everything else
            // so building the rosters costs no extra queries.
            'homeTeam.players:id,team_id,first_name,last_name,shirt_number',
            'awayTeam.players:id,team_id,first_name,last_name,shirt_number',
            'result',
            'events.team:id,acronym',
            'events.player:id,first_name,last_name',
            'events.assistPlayer:id,first_name,last_name',
            'events.secondaryPlayer:id,first_name,last_name',
        ]);

        return Inertia::render('Gamecast/Show', [
            'league' => $league->only(['id', 'name', 'slug']),
            'season' => $season->only(['id', 'name']),
            'stage' => $stage->only(['id', 'name']),
            'game' => [
                'id' => $game->id,
                'status' => $game->status->value,
                'status_label' => $game->status->label(),
                'current_minute' => $game->current_minute,
                'clock_started_at' => $game->clock_started_at?->toISOString(),
                'match_date' => $game->match_date,
                'location' => $game->location,
                'home_team' => $game->homeTeam?->only(['id', 'name', 'acronym']),
                'away_team' => $game->awayTeam?->only(['id', 'name', 'acronym']),
                'home_team_score' => $game->result?->home_team_score,
                'away_team_score' => $game->result?->away_team_score,
            ],
            // Walk the ordered timeline counting kick-offs so the second-half
            // restart can be labelled distinctly from the opening kick-off.
            'events' => (function () use ($game): array {
                $kickOffOrdinal = 0;

                return $game->timelineEvents()->map(function (GameEvent $event) use ($game, &$kickOffOrdinal): array {
                    if ($event->type === GameEventType::KickOff) {
                        $kickOffOrdinal++;
                    }

                    return $this->transformEvent($event, $game, $kickOffOrdinal);
                })->all();
            })(),
            'can' => ['update' => $canUpdate],
            'broadcastChannel' => $league->is_public ? "game.{$game->id}" : "game.{$game->id}.owner.{$league->user_id}",
            'privateBroadcast' => ! $league->is_public,
            // Rosters power the editor's player pickers; only the owner needs
            // them, so public viewers don't pay for the extra query/payload.
            'rosters' => $canUpdate ? $this->rosters($game) : null,
        ]);
    }

    /**
     * Home/away squads for the event editor's player dropdowns.
     *
     * @return array<string, mixed>
     */
    private function rosters(Game $game): array
    {
        // Team::players() already reads in teamsheet order, so the pickers
        // match the squad page instead of sorting by surname of their own.
        $shape = fn (?Team $team): array => [
            'team_id' => $team?->id,
            'players' => $team === null ? [] : $team->players
                ->map(fn (Player $player): array => [
                    'id' => $player->id,
                    'name' => $player->full_name,
                    'shirt_number' => $player->shirt_number,
                ])
                ->all(),
        ];

        return [
            'home' => $shape($game->homeTeam),
            'away' => $shape($game->awayTeam),
        ];
    }

    /**
     * Flatten an event with its resolved team/player names for the timeline.
     *
     * `$kickOffOrdinal` is the running count of kick-offs up to and including
     * this event, used to distinguish the second-half restart from the opener.
     *
     * @return array<string, mixed>
     */
    private function transformEvent(GameEvent $event, Game $game, int $kickOffOrdinal = 1): array
    {
        return [
            'id' => $event->id,
            'minute' => $event->minute,
            'stoppage' => $event->stoppage,
            'type' => $event->type->value,
            'type_label' => $this->eventLabel($event, $kickOffOrdinal),
            'is_scoring' => $event->type->isScoringEvent(),
            // Phase markers (kick off, half/full time) read cleaner as a bare
            // label — the timeline hides their minute.
            'is_lifecycle' => $event->type->isLifecycleEvent(),
            'team_acronym' => $event->team?->acronym,
            // Raw foreign keys so the owner's editor can repopulate its form
            // when correcting an event. Public viewers simply ignore them.
            'team_id' => $event->team_id,
            'player_id' => $event->player_id,
            'assist_player_id' => $event->assist_player_id,
            'secondary_player_id' => $event->secondary_player_id,
            // Which side of the timeline the event belongs to. Null = neutral
            // (kick-off, half/full time, unattributed commentary) and renders
            // centered.
            'side' => $this->eventSide($event, $game),
            'player_name' => $this->playerName($event->player),
            'assist_player_name' => $this->playerName($event->assistPlayer),
            'secondary_player_name' => $this->playerName($event->secondaryPlayer),
            'description' => $event->description,
        ];
    }

    /**
     * The timeline label for an event. Kick-offs read "Kick Off" for the
     * opener and "Second Half" for the restart; everything else uses its
     * enum label.
     */
    private function eventLabel(GameEvent $event, int $kickOffOrdinal): string
    {
        if ($event->type === GameEventType::KickOff && $kickOffOrdinal >= 2) {
            return 'Second Half';
        }

        return $event->type->label();
    }

    private function eventSide(GameEvent $event, Game $game): ?string
    {
        if ($event->team_id === null) {
            return null;
        }

        return match ($event->team_id) {
            $game->home_team_id => 'home',
            $game->away_team_id => 'away',
            default => null,
        };
    }

    private function playerName(?Player $player): ?string
    {
        return $player?->full_name;
    }

    /**
     * Walk the parent chain so a mistargeted URL 404s rather than leaking data.
     */
    private function ensureChain(League $league, Season $season, Stage $stage, Game $game): void
    {
        abort_if($season->league_id !== $league->id, 404);
        abort_if($stage->season_id !== $season->id, 404);
        abort_if($game->stage_id !== $stage->id, 404);
        abort_if($game->season_id !== $season->id, 404);
    }
}
