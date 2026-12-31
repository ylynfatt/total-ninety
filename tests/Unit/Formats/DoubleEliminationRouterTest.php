<?php

use App\Domain\Formats\DoubleEliminationRouter;
use App\Enums\BracketType;

/**
 * Every slot in a bracket of the given size, as [bracket, round, position].
 *
 * @return array<int, array{0: BracketType, 1: int, 2: int}>
 */
function everySlot(int $capacity): array
{
    $slots = [];

    for ($round = 1; $round <= DoubleEliminationRouter::winnersRounds($capacity); $round++) {
        for ($position = 0; $position < DoubleEliminationRouter::winnersRoundSize($capacity, $round); $position++) {
            $slots[] = [BracketType::Winners, $round, $position];
        }
    }

    for ($round = 1; $round <= DoubleEliminationRouter::losersRounds($capacity); $round++) {
        for ($position = 0; $position < DoubleEliminationRouter::losersRoundSize($capacity, $round); $position++) {
            $slots[] = [BracketType::Losers, $round, $position];
        }
    }

    $slots[] = [BracketType::GrandFinal, 1, 0];

    return $slots;
}

describe('DoubleEliminationRouter', function () {
    it('names a feed that routes straight back to the slot it feeds', function (int $capacity) {
        $router = new DoubleEliminationRouter;
        $checked = 0;

        foreach (everySlot($capacity) as [$bracket, $round, $position]) {
            foreach ($router->sourcesFor($capacity, $bracket, $round, $position) as $side => $source) {
                if ($source === null) {
                    continue; // Winners round 1 is filled by entrants, not a game.
                }

                $forward = $source['outcome'] === 'winner'
                    ? $router->winnerSlot($capacity, $source['bracket'], $source['round'], $source['position'])
                    : $router->loserSlot($capacity, $source['bracket'], $source['round'], $source['position']);

                expect($forward)->toBe([
                    'bracket' => $bracket,
                    'round' => $round,
                    'position' => $position,
                    'slot' => "{$side}_team_id",
                ]);

                $checked++;
            }
        }

        // Guard the loop itself, so a silently-empty sweep can't pass: 2n-2
        // games hold 4n-4 slots, of which the n entrant slots have no source.
        expect($checked)->toBe(3 * $capacity - 4);
    })->with([
        '4 teams' => 4,
        '8 teams' => 8,
        '16 teams' => 16,
        '32 teams' => 32,
    ]);

    it('leaves the opening winners round unsourced, since entrants fill it', function () {
        expect((new DoubleEliminationRouter)->sourcesFor(8, BracketType::Winners, 1, 0))
            ->toBe(['home' => null, 'away' => null]);
    });

    it('pairs the opening losers round from the two games that fed its slot', function () {
        $sources = (new DoubleEliminationRouter)->sourcesFor(8, BracketType::Losers, 1, 1);

        expect($sources['home'])->toBe(['bracket' => BracketType::Winners, 'round' => 1, 'position' => 2, 'outcome' => 'loser']);
        expect($sources['away'])->toBe(['bracket' => BracketType::Winners, 'round' => 1, 'position' => 3, 'outcome' => 'loser']);
    });

    it('reads a dropper back out of the reversed position order', function () {
        $sources = (new DoubleEliminationRouter)->sourcesFor(8, BracketType::Losers, 2, 0);

        // Losers round 2 game 1 holds the survivor of losers game 1 — the team
        // beaten in winners game 2 — so its opponent must come from the far
        // side of the winners bracket, game 2, not game 1.
        expect($sources['home'])->toBe(['bracket' => BracketType::Losers, 'round' => 1, 'position' => 0, 'outcome' => 'winner']);
        expect($sources['away'])->toBe(['bracket' => BracketType::Winners, 'round' => 2, 'position' => 1, 'outcome' => 'loser']);
    });

    it('feeds the grand final from the top of each bracket', function () {
        $sources = (new DoubleEliminationRouter)->sourcesFor(8, BracketType::GrandFinal, 1, 0);

        expect($sources['home'])->toBe(['bracket' => BracketType::Winners, 'round' => 3, 'position' => 0, 'outcome' => 'winner']);
        expect($sources['away'])->toBe(['bracket' => BracketType::Losers, 'round' => 4, 'position' => 0, 'outcome' => 'winner']);
    });
});
