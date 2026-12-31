<?php

namespace App\Domain\Formats;

use App\Enums\BracketType;

/**
 * Where the two teams in a finished double-elimination game go next.
 *
 * Pure coordinate arithmetic over a bracket of `capacity` teams — it reads no
 * models and touches no database. AdvanceBracketWinner owns the persistence
 * and the "don't disturb a match that has started" guard; this class only
 * answers *which slot*.
 *
 * Winners bracket, round r of k:
 *   - the winner takes the usual single-elimination step: round r+1, position
 *     p/2, home when p is even. The winner of round k takes the grand final's
 *     home slot.
 *   - the loser drops into the losers bracket. Round 1's losers pair off into
 *     losers round 1 exactly as winners would; from round 2 on, each loser
 *     lands in the away slot of losers round 2(r-1), which is sized to receive
 *     precisely that round's casualties.
 *
 * Losers bracket, round L of 2(k-1): rounds alternate minor (pair up the
 * survivors) and major (meet a team just dropped from the winners bracket), so
 * an odd round's winner keeps its position and takes the next round's home
 * slot, while an even round's winner halves its position like a normal
 * bracket step. The final losers round's winner takes the grand final's away
 * slot. Losing anywhere in this bracket is a second loss and eliminates.
 *
 * Rematch avoidance: winners-bracket droppers from round 2 onward enter the
 * losers bracket in *reversed* position order. Without that, the loser of
 * winners round r position p would drop onto the very opponent it just beat in
 * round r-1 — losers round 1 position 0 holds the casualties of winners round 1
 * positions 0 and 1, which are exactly the teams winners round 2 position 0 is
 * played between. Reversing sends each dropper to the far side of the losers
 * bracket, where it cannot meet anyone it has already played until the halves
 * converge.
 */
class DoubleEliminationRouter
{
    /**
     * The slot the winner advances into, or null when winning this game ends
     * the tournament.
     *
     * @return null|array{bracket: BracketType, round: int, position: int, slot: string}
     */
    public function winnerSlot(int $capacity, BracketType $bracket, int $round, int $position): ?array
    {
        return match ($bracket) {
            BracketType::Winners => $round < self::winnersRounds($capacity)
                ? self::slot(BracketType::Winners, $round + 1, intdiv($position, 2), self::sideFor($position))
                : self::slot(BracketType::GrandFinal, 1, 0, 'home_team_id'),

            BracketType::Losers => match (true) {
                $round === self::losersRounds($capacity) => self::slot(BracketType::GrandFinal, 1, 0, 'away_team_id'),
                $round % 2 === 1 => self::slot(BracketType::Losers, $round + 1, $position, 'home_team_id'),
                default => self::slot(BracketType::Losers, $round + 1, intdiv($position, 2), self::sideFor($position)),
            },

            // A grand final crowns the champion. The reset decider, when the
            // stage plays one, is filled by AdvanceBracketWinner rather than
            // routed here: whether it happens at all depends on who won.
            BracketType::GrandFinal => null,
        };
    }

    /**
     * The losers-bracket slot the loser drops into, or null when the loss
     * eliminates them.
     *
     * @return null|array{bracket: BracketType, round: int, position: int, slot: string}
     */
    public function loserSlot(int $capacity, BracketType $bracket, int $round, int $position): ?array
    {
        if ($bracket !== BracketType::Winners) {
            return null;
        }

        if ($round === 1) {
            return self::slot(BracketType::Losers, 1, intdiv($position, 2), self::sideFor($position));
        }

        $target = 2 * ($round - 1);
        $mirrored = self::losersRoundSize($capacity, $target) - 1 - $position;

        return self::slot(BracketType::Losers, $target, $mirrored, 'away_team_id');
    }

    /**
     * The two slots that feed a game, as coordinates plus which side of the
     * source game arrives ('winner' or 'loser'). The inverse of winnerSlot and
     * loserSlot, used to name a slot before it has a team in it.
     *
     * A side is null when nothing upstream feeds it: the winners bracket's
     * opening round is filled by the stage's entrants, not by another game.
     *
     * @return array{home: null|array{bracket: BracketType, round: int, position: int, outcome: string}, away: null|array{bracket: BracketType, round: int, position: int, outcome: string}}
     */
    public function sourcesFor(int $capacity, BracketType $bracket, int $round, int $position): array
    {
        return match ($bracket) {
            BracketType::Winners => $round === 1
                ? ['home' => null, 'away' => null]
                : [
                    'home' => self::source(BracketType::Winners, $round - 1, 2 * $position, 'winner'),
                    'away' => self::source(BracketType::Winners, $round - 1, 2 * $position + 1, 'winner'),
                ],

            BracketType::Losers => $this->losersSources($capacity, $round, $position),

            BracketType::GrandFinal => [
                'home' => self::source(BracketType::Winners, self::winnersRounds($capacity), 0, 'winner'),
                'away' => self::source(BracketType::Losers, self::losersRounds($capacity), 0, 'winner'),
            ],
        };
    }

    /**
     * Mirrors losersSources' three cases back onto the rounds that feed them:
     * the opening round takes two winners-bracket casualties, a major (even)
     * round takes the previous round's survivor plus one dropper, and a minor
     * (odd) round pairs two survivors.
     *
     * @return array{home: null|array{bracket: BracketType, round: int, position: int, outcome: string}, away: null|array{bracket: BracketType, round: int, position: int, outcome: string}}
     */
    private function losersSources(int $capacity, int $round, int $position): array
    {
        if ($round === 1) {
            return [
                'home' => self::source(BracketType::Winners, 1, 2 * $position, 'loser'),
                'away' => self::source(BracketType::Winners, 1, 2 * $position + 1, 'loser'),
            ];
        }

        if ($round % 2 === 1) {
            return [
                'home' => self::source(BracketType::Losers, $round - 1, 2 * $position, 'winner'),
                'away' => self::source(BracketType::Losers, $round - 1, 2 * $position + 1, 'winner'),
            ];
        }

        // Undo the drop-in reversal to find which winners-bracket game the
        // away side falls out of.
        return [
            'home' => self::source(BracketType::Losers, $round - 1, $position, 'winner'),
            'away' => self::source(
                BracketType::Winners,
                intdiv($round, 2) + 1,
                self::losersRoundSize($capacity, $round) - 1 - $position,
                'loser',
            ),
        ];
    }

    /**
     * How many games a winners round holds: the bracket halves every round.
     */
    public static function winnersRoundSize(int $capacity, int $round): int
    {
        return intdiv($capacity, 2 ** $round);
    }

    /**
     * Number of rounds in the winners bracket: k, where capacity is 2^k.
     */
    public static function winnersRounds(int $capacity): int
    {
        return (int) log($capacity, 2);
    }

    /**
     * Number of rounds in the losers bracket: a minor and a major round for
     * every winners round after the first.
     */
    public static function losersRounds(int $capacity): int
    {
        return 2 * (self::winnersRounds($capacity) - 1);
    }

    /**
     * How many games a losers round holds. Rounds come in same-sized
     * (minor, major) pairs, halving with each pair.
     */
    public static function losersRoundSize(int $capacity, int $round): int
    {
        return intdiv($capacity, 2 ** (intdiv($round + 1, 2) + 1));
    }

    /**
     * Even positions feed the home side of the next slot, odd ones the away
     * side — the same parity rule single elimination uses.
     */
    private static function sideFor(int $position): string
    {
        return $position % 2 === 0 ? 'home_team_id' : 'away_team_id';
    }

    /**
     * @return array{bracket: BracketType, round: int, position: int, slot: string}
     */
    private static function slot(BracketType $bracket, int $round, int $position, string $slot): array
    {
        return ['bracket' => $bracket, 'round' => $round, 'position' => $position, 'slot' => $slot];
    }

    /**
     * @return array{bracket: BracketType, round: int, position: int, outcome: string}
     */
    private static function source(BracketType $bracket, int $round, int $position, string $outcome): array
    {
        return ['bracket' => $bracket, 'round' => $round, 'position' => $position, 'outcome' => $outcome];
    }
}
