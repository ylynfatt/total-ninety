<?php

namespace App\Domain\Formats;

use App\Enums\BracketType;
use App\Models\Stage;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Double-elimination bracket: you're out on your second loss.
 *
 * Three brackets, each numbering its own rounds from 1, distinguished by the
 * games' `bracket` coordinate (see BracketType):
 *
 *   - Winners (WB): the single-elimination bracket, delegated wholesale to
 *     SingleEliminationGenerator so seeding and shape stay in one place.
 *     k = log2(n) rounds, n/2^r games in round r.
 *   - Losers (LB): 2(k-1) rounds that alternate between *minor* rounds, which
 *     pair up LB survivors, and *major* rounds, where each survivor meets a
 *     team just knocked out of the WB. Rounds come in (minor, major) pairs, so
 *     LB rounds 2j-1 and 2j both hold n/2^(j+1) games.
 *   - Grand final (GF): the WB winner against the LB winner.
 *
 * Totals: n-1 WB games + n-2 LB games + 1 GF = 2n-2, the number of matches
 * needed to eliminate n-1 teams twice over, minus the WB winner's missing
 * second loss.
 *
 * Grand final reset: strictly, the WB winner arrives undefeated and the LB
 * winner carries one loss, so the LB winner taking the first grand final only
 * levels them at one loss each and a decider is required. Many tournaments
 * drop that and treat the first grand final as decisive. Stages opt in with
 * config['grand_final_reset'], which appends a second GF game (round 2); the
 * default is a single decisive match.
 *
 * Bracket sizing: n must be a power of two of at least 4. Byes are rejected
 * rather than approximated — a team that skips WB round 1 produces no loser to
 * drop into LB round 1, which unbalances every LB round after it. Refusing is
 * better than silently emitting a bracket whose later rounds cannot be filled.
 *
 * Like the single-elimination generator, this one emits the entire structure
 * up front, with later rounds as TBD placeholders that advancement fills in.
 */
class DoubleEliminationGenerator implements FixtureGenerator
{
    public function __construct(private readonly SingleEliminationGenerator $winnersBracket)
    {
        //
    }

    /**
     * @return Collection<int, array{home_team_id: int|null, away_team_id: int|null, group_id: null, round: int, bracket_position: int, bracket: BracketType}>
     */
    public function generate(Stage $stage): Collection
    {
        $capacity = $this->capacityFor($stage);

        return $this->winners($stage)
            ->concat($this->losers($capacity))
            ->concat($this->grandFinal($stage));
    }

    /**
     * The winners bracket is a plain single-elimination bracket, tagged so its
     * slots can't collide with the losers bracket's identical coordinates.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function winners(Stage $stage): Collection
    {
        return $this->winnersBracket->generate($stage)
            ->map(fn (array $game): array => [...$game, 'bracket' => BracketType::Winners]);
    }

    /**
     * All-TBD losers bracket. Round 2j-1 (minor) pairs up the survivors of the
     * previous major round; round 2j (major) sits each of those winners against
     * a team dropping out of winners-bracket round j+1. Both hold the same
     * number of games, which halves with every pair of rounds.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function losers(int $capacity): Collection
    {
        $pairs = (int) log($capacity, 2) - 1;
        $games = collect();

        for ($round = 1; $round <= 2 * $pairs; $round++) {
            $slots = intdiv($capacity, 2 ** (intdiv($round + 1, 2) + 1));

            for ($position = 0; $position < $slots; $position++) {
                $games->push([
                    'home_team_id' => null,
                    'away_team_id' => null,
                    'group_id' => null,
                    'round' => $round,
                    'bracket_position' => $position,
                    'bracket' => BracketType::Losers,
                ]);
            }
        }

        return $games;
    }

    /**
     * The grand final, plus the reset decider when the stage asks for one.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function grandFinal(Stage $stage): Collection
    {
        $rounds = self::wantsGrandFinalReset($stage) ? 2 : 1;

        return collect(range(1, $rounds))->map(fn (int $round): array => [
            'home_team_id' => null,
            'away_team_id' => null,
            'group_id' => null,
            'round' => $round,
            'bracket_position' => 0,
            'bracket' => BracketType::GrandFinal,
        ]);
    }

    /**
     * Whether the stage plays a second grand final when the losers-bracket
     * team wins the first, levelling both sides at one loss.
     */
    public static function wantsGrandFinalReset(Stage $stage): bool
    {
        return (bool) (($stage->config['grand_final_reset'] ?? false));
    }

    /**
     * How many teams the bracket is built for: the entrant slot list when the
     * stage declares one, otherwise the season's teams.
     */
    private function capacityFor(Stage $stage): int
    {
        $entrants = count(EntrantSlot::listForStage($stage));
        $capacity = $entrants !== 0 ? $entrants : $stage->season->teams->count();

        if ($capacity < 4 || ($capacity & ($capacity - 1)) !== 0) {
            throw new DomainException(
                "Stage [{$stage->id}] has {$capacity} teams; a double-elimination bracket needs a power of two of at least 4 (4, 8, 16, …) so that no team draws a bye."
            );
        }

        return $capacity;
    }
}
