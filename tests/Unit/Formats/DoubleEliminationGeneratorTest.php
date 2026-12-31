<?php

use App\Domain\Formats\DoubleEliminationGenerator;
use App\Enums\BracketType;
use App\Models\Season;
use App\Models\Stage;
use App\Models\Team;
use Illuminate\Support\Collection;

function stageForDoubleElimination(int $teamCount, array $config = []): Stage
{
    $season = Season::factory()->create();
    $season->teams()->attach(Team::factory()->count($teamCount)->create());

    return Stage::factory()->doubleElimination()->create([
        'season_id' => $season->id,
        'config' => $config,
    ]);
}

function doubleEliminationPairs(int $teamCount, array $config = []): Collection
{
    return app(DoubleEliminationGenerator::class)->generate(stageForDoubleElimination($teamCount, $config));
}

/** @return array<int, int> Game counts per round, indexed from round 1. */
function roundSizes(Collection $pairs, BracketType $bracket): array
{
    return $pairs->where('bracket', $bracket)
        ->groupBy('round')
        ->sortKeys()
        ->map->count()
        ->values()
        ->all();
}

describe('DoubleEliminationGenerator', function () {
    it('generates 2n - 2 games in total', function (int $n, int $expected) {
        expect(doubleEliminationPairs($n))->toHaveCount($expected);
    })->with([
        '4 teams' => [4, 6],
        '8 teams' => [8, 14],
        '16 teams' => [16, 30],
        '32 teams' => [32, 62],
    ]);

    it('shapes the winners bracket like a single-elimination bracket', function (int $n, array $expected) {
        expect(roundSizes(doubleEliminationPairs($n), BracketType::Winners))->toBe($expected);
    })->with([
        '4 teams' => [4, [2, 1]],
        '8 teams' => [8, [4, 2, 1]],
        '16 teams' => [16, [8, 4, 2, 1]],
    ]);

    it('pairs each losers round with a drop-in round of the same size', function (int $n, array $expected) {
        expect(roundSizes(doubleEliminationPairs($n), BracketType::Losers))->toBe($expected);
    })->with([
        '4 teams' => [4, [1, 1]],
        '8 teams' => [8, [2, 2, 1, 1]],
        '16 teams' => [16, [4, 4, 2, 2, 1, 1]],
        '32 teams' => [32, [8, 8, 4, 4, 2, 2, 1, 1]],
    ]);

    it('ends with a single decisive grand final by default', function () {
        expect(roundSizes(doubleEliminationPairs(8), BracketType::GrandFinal))->toBe([1]);
    });

    it('adds a reset decider when the stage opts into one', function () {
        $pairs = doubleEliminationPairs(8, ['grand_final_reset' => true]);

        expect(roundSizes($pairs, BracketType::GrandFinal))->toBe([1, 1]);
        expect($pairs)->toHaveCount(15);
    });

    it('seeds the winners bracket with real teams and leaves every other game TBD', function () {
        $pairs = doubleEliminationPairs(8);

        $openingRound = $pairs->where('bracket', BracketType::Winners)->where('round', 1);
        expect($openingRound->whereNull('home_team_id'))->toBeEmpty();
        expect($openingRound->whereNull('away_team_id'))->toBeEmpty();

        $downstream = $pairs->reject(fn (array $pair): bool => $pair['bracket'] === BracketType::Winners && $pair['round'] === 1);
        expect($downstream->whereNotNull('home_team_id'))->toBeEmpty();
        expect($downstream->whereNotNull('away_team_id'))->toBeEmpty();
    });

    it('gives every game a bracket so winners and losers slots cannot collide', function () {
        $pairs = doubleEliminationPairs(8);

        expect($pairs->whereNull('bracket'))->toBeEmpty();
        expect($pairs->map(fn (array $pair): string => "{$pair['bracket']->value}-{$pair['round']}-{$pair['bracket_position']}")->duplicates())->toBeEmpty();
    });

    it('rejects a team count that is not a power of two', function (int $n) {
        expect(fn () => doubleEliminationPairs($n))
            ->toThrow(DomainException::class, 'needs a power of two of at least 4');
    })->with([
        '5 teams' => 5,
        '6 teams' => 6,
        '12 teams' => 12,
    ]);

    it('rejects a bracket too small to need a losers bracket', function (int $n) {
        expect(fn () => doubleEliminationPairs($n))->toThrow(DomainException::class);
    })->with([
        '0 teams' => 0,
        '2 teams' => 2,
    ]);

    it('sizes the bracket from entrant slots when the stage declares them', function () {
        $pairs = doubleEliminationPairs(0, ['entrants' => array_map(
            fn (string $group): array => ['type' => 'group', 'group' => "Group {$group}", 'position' => 1],
            ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'],
        )]);

        expect($pairs)->toHaveCount(14);
        expect($pairs->whereNotNull('home_team_id'))->toBeEmpty();
        expect($pairs->whereNotNull('away_team_id'))->toBeEmpty();
    });
});
