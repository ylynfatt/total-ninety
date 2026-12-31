<?php

use App\Actions\GenerateFixtures;
use App\Enums\BracketType;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Result;
use App\Models\Season;
use App\Models\Stage;
use App\Models\Team;
use Illuminate\Support\Collection;

function doubleEliminationStage(int $teamCount = 8, array $config = []): Stage
{
    $season = Season::factory()->create();
    $season->teams()->attach(Team::factory()->count($teamCount)->create());

    $stage = Stage::factory()->doubleElimination()->create([
        'season_id' => $season->id,
        'config' => $config,
    ]);

    app(GenerateFixtures::class)->execute($stage);

    return $stage->fresh();
}

/** @return Collection<int, Game> Games of one bracket round, ordered by position. */
function bracketRound(Stage $stage, BracketType $bracket, int $round): Collection
{
    return $stage->games()
        ->where('bracket', $bracket->value)
        ->where('round', $round)
        ->orderBy('bracket_position')
        ->get();
}

function decide(Game $game, string $winningSide = 'home'): void
{
    Result::factory()->create([
        'game_id' => $game->id,
        'home_team_score' => $winningSide === 'home' ? 2 : 0,
        'away_team_score' => $winningSide === 'home' ? 0 : 2,
    ]);

    $game->update(['status' => GameStatus::FullTime]);
}

function decideRound(Stage $stage, BracketType $bracket, int $round, string $winningSide = 'home'): void
{
    bracketRound($stage, $bracket, $round)->each(fn (Game $game) => decide($game, $winningSide));
}

it('drops every winners-bracket loser into the opening losers round', function () {
    $stage = doubleEliminationStage();
    $openingRound = bracketRound($stage, BracketType::Winners, 1);

    decideRound($stage, BracketType::Winners, 1);

    $losersRound = bracketRound($stage, BracketType::Losers, 1);

    // The four beaten teams pair off in the same order they were knocked out:
    // winners games 1 & 2 feed losers game 1, games 3 & 4 feed losers game 2.
    expect($losersRound[0]->home_team_id)->toBe($openingRound[0]->away_team_id);
    expect($losersRound[0]->away_team_id)->toBe($openingRound[1]->away_team_id);
    expect($losersRound[1]->home_team_id)->toBe($openingRound[2]->away_team_id);
    expect($losersRound[1]->away_team_id)->toBe($openingRound[3]->away_team_id);
});

it('sends a winners-bracket dropper away from the opponent it just beat', function () {
    $stage = doubleEliminationStage();
    $openingRound = bracketRound($stage, BracketType::Winners, 1);

    decideRound($stage, BracketType::Winners, 1);
    // The away side wins in the losers bracket, so the survivor of losers game
    // 1 is the team beaten in winners game 2 — the one a naive drop would sit
    // straight back in front of the team that just knocked it out.
    decideRound($stage, BracketType::Losers, 1, 'away');
    decideRound($stage, BracketType::Winners, 2);

    $tie = bracketRound($stage, BracketType::Losers, 2)[0];

    expect($tie->home_team_id)->toBe($openingRound[1]->away_team_id);
    expect($tie->away_team_id)->toBe($openingRound[3]->home_team_id);
    expect($tie->away_team_id)->not->toBe($openingRound[1]->home_team_id);
});

it('fills the grand final with the survivor of each bracket', function () {
    $stage = doubleEliminationStage();

    decideRound($stage, BracketType::Winners, 1);
    decideRound($stage, BracketType::Winners, 2);
    decideRound($stage, BracketType::Winners, 3);
    decideRound($stage, BracketType::Losers, 1);
    decideRound($stage, BracketType::Losers, 2);
    decideRound($stage, BracketType::Losers, 3);
    decideRound($stage, BracketType::Losers, 4);

    $winnersFinal = bracketRound($stage, BracketType::Winners, 3)[0];
    $losersFinal = bracketRound($stage, BracketType::Losers, 4)[0];
    $grandFinal = bracketRound($stage, BracketType::GrandFinal, 1)[0];

    expect($grandFinal->home_team_id)->toBe($winnersFinal->home_team_id);
    expect($grandFinal->away_team_id)->toBe($losersFinal->home_team_id);
});

it('gives a team beaten in the winners bracket a route back to the grand final', function () {
    $stage = doubleEliminationStage();
    $beatenInRoundOne = bracketRound($stage, BracketType::Winners, 1)[0]->away_team_id;

    decideRound($stage, BracketType::Winners, 1);
    decideRound($stage, BracketType::Winners, 2);
    decideRound($stage, BracketType::Winners, 3);
    // That team carries its one loss all the way through the losers bracket.
    decideRound($stage, BracketType::Losers, 1);
    decideRound($stage, BracketType::Losers, 2);
    decideRound($stage, BracketType::Losers, 3);
    decideRound($stage, BracketType::Losers, 4);

    expect(bracketRound($stage, BracketType::GrandFinal, 1)[0]->away_team_id)->toBe($beatenInRoundOne);
});

it('plays no reset decider by default', function () {
    $stage = doubleEliminationStage();

    expect(bracketRound($stage, BracketType::GrandFinal, 2))->toBeEmpty();
});

describe('grand final reset', function () {
    function stageAtGrandFinal(): Stage
    {
        $stage = doubleEliminationStage(8, ['grand_final_reset' => true]);

        decideRound($stage, BracketType::Winners, 1);
        decideRound($stage, BracketType::Winners, 2);
        decideRound($stage, BracketType::Winners, 3);
        decideRound($stage, BracketType::Losers, 1);
        decideRound($stage, BracketType::Losers, 2);
        decideRound($stage, BracketType::Losers, 3);
        decideRound($stage, BracketType::Losers, 4);

        return $stage;
    }

    it('sets up the decider when the losers-bracket side wins the first meeting', function () {
        $stage = stageAtGrandFinal();
        $grandFinal = bracketRound($stage, BracketType::GrandFinal, 1)[0];

        decide($grandFinal, 'away');

        $decider = bracketRound($stage, BracketType::GrandFinal, 2)[0];

        expect($decider->home_team_id)->toBe($grandFinal->home_team_id);
        expect($decider->away_team_id)->toBe($grandFinal->away_team_id);
    });

    it('leaves the decider empty when the winners-bracket side holds on', function () {
        $stage = stageAtGrandFinal();

        decide(bracketRound($stage, BracketType::GrandFinal, 1)[0], 'home');

        $decider = bracketRound($stage, BracketType::GrandFinal, 2)[0];

        expect($decider->home_team_id)->toBeNull();
        expect($decider->away_team_id)->toBeNull();
    });

    it('clears a set-up decider when the first meeting is corrected', function () {
        $stage = stageAtGrandFinal();
        $grandFinal = bracketRound($stage, BracketType::GrandFinal, 1)[0];
        decide($grandFinal, 'away');

        $grandFinal->result->update(['home_team_score' => 3, 'away_team_score' => 1]);

        $decider = bracketRound($stage, BracketType::GrandFinal, 2)[0];

        expect($decider->home_team_id)->toBeNull();
        expect($decider->away_team_id)->toBeNull();
    });
});

it('renders the stage as three labelled bracket sections', function () {
    $stage = doubleEliminationStage();
    $season = $stage->season;
    $league = $season->league;

    $this->actingAs($league->owner)
        ->get(route('stages.show', [$league, $season, $stage]))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('bracket', 3)
            ->where('bracket.0.bracket', 'winners')
            ->where('bracket.0.label', 'Winners Bracket')
            ->has('bracket.0.rounds', 3)
            ->where('bracket.0.rounds.0.label', 'Winners Round 1')
            ->where('bracket.0.rounds.2.label', 'Winners Final')
            ->where('bracket.1.bracket', 'losers')
            ->where('bracket.1.label', 'Losers Bracket')
            ->has('bracket.1.rounds', 4)
            ->where('bracket.1.rounds.0.label', 'Losers Round 1')
            ->where('bracket.1.rounds.3.label', 'Losers Final')
            ->where('bracket.2.bracket', 'grand_final')
            ->where('bracket.2.rounds.0.label', 'Grand Final')
            ->etc()
        );
});

it('labels the reset decider in the grand final section', function () {
    $stage = doubleEliminationStage(8, ['grand_final_reset' => true]);
    $season = $stage->season;
    $league = $season->league;

    $this->actingAs($league->owner)
        ->get(route('stages.show', [$league, $season, $stage]))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->has('bracket.2.rounds', 2)
            ->where('bracket.2.rounds.0.label', 'Grand Final')
            ->where('bracket.2.rounds.1.label', 'Grand Final (Reset)')
            ->etc()
        );
});

it('names every unfilled slot after the game that feeds it', function () {
    $stage = doubleEliminationStage();
    $season = $stage->season;
    $league = $season->league;

    $this->actingAs($league->owner)
        ->get(route('stages.show', [$league, $season, $stage]))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            // Winners round 1 holds real teams, so it needs no label.
            ->where('bracket.0.rounds.0.games.0.home_placeholder', null)
            ->where('bracket.0.rounds.1.games.0.home_placeholder', 'Winner of Winners Round 1 Match 1')
            ->where('bracket.0.rounds.2.games.0.away_placeholder', 'Winner of Winners Round 2 Match 2')
            // The losers bracket is the reason this exists: its feeds come
            // from another section and can't be read off the layout.
            ->where('bracket.1.rounds.0.games.0.home_placeholder', 'Loser of Winners Round 1 Match 1')
            ->where('bracket.1.rounds.0.games.1.away_placeholder', 'Loser of Winners Round 1 Match 4')
            ->where('bracket.1.rounds.3.games.0.away_placeholder', 'Loser of Winners Final')
            ->where('bracket.2.rounds.0.games.0.home_placeholder', 'Winner of Winners Final')
            ->where('bracket.2.rounds.0.games.0.away_placeholder', 'Winner of Losers Final')
            ->etc()
        );
});

it('shows the reversed drop-in order in the losers round labels', function () {
    $stage = doubleEliminationStage();
    $season = $stage->season;
    $league = $season->league;

    // Losers game 1 is fed by winners games 1 and 2, so the dropper it meets
    // must come from winners game 2 of the next round, never game 1 — the
    // label is where that reversal becomes visible to an organiser.
    $this->actingAs($league->owner)
        ->get(route('stages.show', [$league, $season, $stage]))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('bracket.1.rounds.1.games.0.away_placeholder', 'Loser of Winners Round 2 Match 2')
            ->where('bracket.1.rounds.1.games.1.away_placeholder', 'Loser of Winners Round 2 Match 1')
            ->etc()
        );
});

it('drops the placeholder once a real team lands in the slot', function () {
    $stage = doubleEliminationStage();
    $season = $stage->season;
    $league = $season->league;

    decideRound($stage, BracketType::Winners, 1);

    $this->actingAs($league->owner)
        ->get(route('stages.show', [$league, $season, $stage]))
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('bracket.1.rounds.0.games.0.home_placeholder', null)
            ->where('bracket.1.rounds.0.games.0.away_placeholder', null)
            // Still unreachable, so still labelled.
            ->where('bracket.1.rounds.2.games.0.home_placeholder', 'Winner of Losers Round 2 Match 1')
            ->etc()
        );
});
