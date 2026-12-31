<?php

namespace App\Actions;

use App\Domain\Formats\DoubleEliminationGenerator;
use App\Domain\Formats\DoubleEliminationRouter;
use App\Enums\BracketType;
use App\Enums\GameStatus;
use App\Models\Game;
use Illuminate\Validation\ValidationException;

/**
 * Keep the unplayed slots downstream of a game synchronized with its result.
 * Removing a result or reopening a match clears whatever it had advanced.
 * Once a downstream match has recorded data, changing its participants is
 * blocked.
 *
 * Single-bracket knockouts (games with a null bracket) move one team: the
 * winner, into the next round. Double elimination moves both — the winner
 * onward and the loser down into the losers bracket — so a finished game can
 * write to two different slots. DoubleEliminationRouter works out where; this
 * action decides what to write and enforces the guard.
 */
class AdvanceBracketWinner
{
    public function __construct(private readonly DoubleEliminationRouter $router)
    {
        //
    }

    public function execute(Game $game): void
    {
        if ($game->round === null || $game->bracket_position === null) {
            return;
        }

        foreach ($this->destinations($game) as $destination) {
            $this->fill($game, $destination);
        }
    }

    /**
     * Every slot this game feeds, paired with the team that belongs there —
     * null while the game is undecided, which clears a stale advancement.
     *
     * @return list<array{bracket: BracketType|null, round: int, position: int, slot: string, team_id: int|null}>
     */
    private function destinations(Game $game): array
    {
        $decided = $game->status === GameStatus::FullTime;
        $winnerId = $decided ? $this->winnerTeamId($game) : null;

        if ($game->bracket === null) {
            return [[
                'bracket' => null,
                'round' => $game->round + 1,
                'position' => intdiv($game->bracket_position, 2),
                'slot' => $game->bracket_position % 2 === 0 ? 'home_team_id' : 'away_team_id',
                'team_id' => $winnerId,
            ]];
        }

        if ($game->bracket === BracketType::GrandFinal) {
            return $this->grandFinalDestinations($game, $winnerId);
        }

        $capacity = $this->capacityFor($game);
        $loserId = $winnerId === null ? null : $this->opponentOf($game, $winnerId);

        return collect([
            [$this->router->winnerSlot($capacity, $game->bracket, $game->round, $game->bracket_position), $winnerId],
            [$this->router->loserSlot($capacity, $game->bracket, $game->round, $game->bracket_position), $loserId],
        ])
            ->filter(fn (array $pair): bool => $pair[0] !== null)
            ->map(fn (array $pair): array => [...$pair[0], 'team_id' => $pair[1]])
            ->values()
            ->all();
    }

    /**
     * The grand final feeds nothing unless the stage plays a reset decider.
     * That decider only happens when the losers-bracket side (always the away
     * slot) wins the first grand final, levelling both teams at one loss; if
     * the winners-bracket side holds on, the title is settled and the decider
     * stays empty.
     *
     * @return list<array{bracket: BracketType|null, round: int, position: int, slot: string, team_id: int|null}>
     */
    private function grandFinalDestinations(Game $game, ?int $winnerId): array
    {
        if ($game->round !== 1 || ! DoubleEliminationGenerator::wantsGrandFinalReset($game->stage)) {
            return [];
        }

        $reset = $winnerId !== null && $winnerId === $game->away_team_id;

        return [
            ['bracket' => BracketType::GrandFinal, 'round' => 2, 'position' => 0, 'slot' => 'home_team_id', 'team_id' => $reset ? $game->home_team_id : null],
            ['bracket' => BracketType::GrandFinal, 'round' => 2, 'position' => 0, 'slot' => 'away_team_id', 'team_id' => $reset ? $game->away_team_id : null],
        ];
    }

    /**
     * Write one slot, refusing to disturb a match that has already started.
     *
     * @param  array{bracket: BracketType|null, round: int, position: int, slot: string, team_id: int|null}  $destination
     */
    private function fill(Game $game, array $destination): void
    {
        $nextGame = Game::query()
            ->where('stage_id', $game->stage_id)
            ->where('round', $destination['round'])
            ->where('bracket_position', $destination['position'])
            ->when(
                $destination['bracket'] === null,
                fn ($query) => $query->whereNull('bracket'),
                fn ($query) => $query->where('bracket', $destination['bracket']->value),
            )
            ->first();

        if ($nextGame === null) {
            return; // Nothing downstream — this game ended its bracket.
        }

        if ($nextGame->{$destination['slot']} === $destination['team_id']) {
            return;
        }

        if ($nextGame->status !== GameStatus::Scheduled || $nextGame->result()->exists() || $nextGame->events()->exists()) {
            throw ValidationException::withMessages(['result' => 'The next-round match has already started or has recorded data. Resolve it before changing the advancing team.']);
        }

        $nextGame->update([$destination['slot'] => $destination['team_id']]);
    }

    /**
     * How many teams the bracket was built for, read back off its shape: the
     * winners bracket's opening round holds exactly half of them.
     */
    private function capacityFor(Game $game): int
    {
        return 2 * Game::query()
            ->where('stage_id', $game->stage_id)
            ->where('bracket', BracketType::Winners->value)
            ->where('round', 1)
            ->count();
    }

    /**
     * The winning team's id, or null when there's no decisive result yet
     * (missing result or a draw nobody has resolved).
     */
    private function winnerTeamId(Game $game): ?int
    {
        $result = $game->result;

        if ($result === null) {
            return null;
        }

        return match ($result->winnerSide()) {
            'home' => $game->home_team_id,
            'away' => $game->away_team_id,
            default => null,
        };
    }

    /**
     * The side that didn't win — the team dropping into the losers bracket.
     */
    private function opponentOf(Game $game, int $winnerId): ?int
    {
        return $game->home_team_id === $winnerId ? $game->away_team_id : $game->home_team_id;
    }
}
