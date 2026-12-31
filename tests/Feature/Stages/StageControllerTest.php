<?php

use App\Actions\GenerateFixtures;
use App\Enums\GameStatus;
use App\Enums\StageFormat;
use App\Models\Game;
use App\Models\Group;
use App\Models\League;
use App\Models\Result;
use App\Models\Season;
use App\Models\Stage;
use App\Models\Team;
use App\Models\User;

/**
 * Helper: build a league + season with N teams attached, return [league, season].
 *
 * @return array{0: League, 1: Season}
 */
function leagueSeasonWithTeams(int $teamCount, bool $publicLeague = true): array
{
    $league = League::factory()->create(['is_public' => $publicLeague]);
    $season = Season::factory()->create(['league_id' => $league->id]);

    if ($teamCount > 0) {
        $season->teams()->attach(Team::factory()->count($teamCount)->create());
    }

    return [$league, $season];
}

describe('StagesController create / store', function () {
    it('requires authentication for the create form', function () {
        [$league, $season] = leagueSeasonWithTeams(4);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/create")
            ->assertRedirect('/login');
    });

    it('forbids non-owners from creating a stage', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages", [
                'name' => 'Regular Season',
                'format' => StageFormat::RoundRobinSingle->value,
                'order' => 10,
            ])
            ->assertForbidden();
    });

    it('lets the league owner create a stage', function () {
        [$league, $season] = leagueSeasonWithTeams(4);

        $this->actingAs($league->owner)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages", [
                'name' => 'Regular Season',
                'format' => StageFormat::RoundRobinSingle->value,
                'order' => 10,
            ])
            ->assertRedirect();

        $stage = Stage::where('name', 'Regular Season')->firstOrFail();
        expect($stage->season_id)->toBe($season->id);
        expect($stage->format)->toBe(StageFormat::RoundRobinSingle);
    });

    it('rejects an invalid format', function () {
        [$league, $season] = leagueSeasonWithTeams(4);

        $this->actingAs($league->owner)
            ->from("/leagues/{$league->slug}/seasons/{$season->id}/stages/create")
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages", [
                'name' => 'Stage',
                'format' => 'made_up_format',
            ])
            ->assertSessionHasErrors('format');
    });

    it('rejects a duplicate stage name within the same season', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        Stage::factory()->create(['season_id' => $season->id, 'name' => 'Taken']);

        $this->actingAs($league->owner)
            ->from("/leagues/{$league->slug}/seasons/{$season->id}/stages/create")
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages", [
                'name' => 'Taken',
                'format' => StageFormat::RoundRobinSingle->value,
            ])
            ->assertSessionHasErrors('name');
    });
});

describe('StagesController show / update / destroy', function () {
    it('renders a stage on a public league for anyone', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->create(['season_id' => $season->id]);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Stages/Show')
                ->where('stage.id', $stage->id)
            );
    });

    it('404s on a cross-season URL', function () {
        [$league, $seasonA] = leagueSeasonWithTeams(4);
        $seasonB = Season::factory()->create(['league_id' => $league->id]);
        $stageInB = Stage::factory()->create(['season_id' => $seasonB->id]);

        $this->get("/leagues/{$league->slug}/seasons/{$seasonA->id}/stages/{$stageInB->id}")
            ->assertNotFound();
    });

    it('does not allow format to be changed on update', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);

        $this->actingAs($league->owner)
            ->put("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}", [
                'name' => $stage->name,
                'format' => StageFormat::RoundRobinDouble->value,
                'order' => $stage->order,
            ])
            ->assertRedirect();

        expect($stage->fresh()->format)->toBe(StageFormat::RoundRobinSingle);
    });

    it('lets the owner delete a stage', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->create(['season_id' => $season->id]);

        $this->actingAs($league->owner)
            ->delete("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertRedirect("/leagues/{$league->slug}/seasons/{$season->id}");

        expect(Stage::find($stage->id))->toBeNull();
    });
});

describe('StagesController show — standings prop', function () {
    it('attaches an overall standings table for ungrouped table formats', function () {
        [$league, $season] = leagueSeasonWithTeams(2);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);

        // One 2-1 game so the table actually has numbers to assert against.
        $home = $season->teams->first();
        $away = $season->teams->last();
        $game = Game::factory()->create([
            'stage_id' => $stage->id,
            'season_id' => $season->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
        ]);
        Result::factory()->create([
            'game_id' => $game->id,
            'home_team_score' => 2,
            'away_team_score' => 1,
        ]);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Stages/Show')
                ->has('standings.overall', 2)
                ->where('standings.overall.0.team_id', $home->id)
                ->where('standings.overall.0.points', 3)
                ->where('standings.overall.1.team_id', $away->id)
                ->where('standings.overall.1.points', 0)
            );
    });

    it('attaches per-group standings keyed by group id for GroupStage', function () {
        $league = League::factory()->create();
        $season = Season::factory()->create(['league_id' => $league->id]);
        $stage = Stage::factory()->groupStage()->create(['season_id' => $season->id]);

        $groupA = Group::factory()->create(['stage_id' => $stage->id]);
        $teamsA = Team::factory()->count(2)->create();
        $season->teams()->attach($teamsA);
        $groupA->teams()->attach($teamsA);

        $groupB = Group::factory()->create(['stage_id' => $stage->id]);
        $teamsB = Team::factory()->count(2)->create();
        $season->teams()->attach($teamsB);
        $groupB->teams()->attach($teamsB);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Stages/Show')
                ->has("standings.{$groupA->id}.rows", 2)
                ->has("standings.{$groupB->id}.rows", 2)
                ->where("standings.{$groupA->id}.group.name", $groupA->name)
            );
    });

    it('passes null standings for bracket formats', function () {
        [$league, $season] = leagueSeasonWithTeams(8);
        $stage = Stage::factory()->singleElimination()->create(['season_id' => $season->id]);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Stages/Show')
                ->where('standings', null)
            );
    });
});

describe('StagesController show — bracket prop', function () {
    it('is null for table formats', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('bracket', null));
    });

    it('groups knockout games into labelled rounds', function () {
        [$league, $season] = leagueSeasonWithTeams(8);
        $stage = Stage::factory()->singleElimination()->create(['season_id' => $season->id]);

        app(GenerateFixtures::class)->execute($stage);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('bracket', 1) // one unlabelled section
                ->where('bracket.0.label', null)
                ->has('bracket.0.rounds', 3) // QF, SF, F
                ->where('bracket.0.rounds.0.label', 'Quarterfinals')
                ->has('bracket.0.rounds.0.games', 4)
                ->where('bracket.0.rounds.1.label', 'Semifinals')
                ->has('bracket.0.rounds.1.games', 2)
                ->where('bracket.0.rounds.2.label', 'Final')
                ->has('bracket.0.rounds.2.games', 1)
            );
    });

    it('marks the winning side once a tie is decided', function () {
        [$league, $season] = leagueSeasonWithTeams(2);
        $stage = Stage::factory()->singleElimination()->create(['season_id' => $season->id]);

        app(GenerateFixtures::class)->execute($stage);
        $final = Game::where('stage_id', $stage->id)->where('round', 1)->first();
        $final->update(['status' => GameStatus::FullTime]);

        Result::factory()->create(['game_id' => $final->id, 'home_team_score' => 2, 'away_team_score' => 0]);

        $this->get("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('bracket.0.rounds.0.games.0.winner', 'home')
            );
    });
});

describe('StagesController generateFixtures', function () {
    it('persists n(n-1)/2 games for a RoundRobinSingle stage', function () {
        [$league, $season] = leagueSeasonWithTeams(6);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);

        $this->actingAs($league->owner)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertRedirect();

        expect(Game::where('stage_id', $stage->id)->count())->toBe(15);
    });

    it('persists n(n-1) games for a RoundRobinDouble stage', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->roundRobinDouble()->create(['season_id' => $season->id]);

        $this->actingAs($league->owner)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertRedirect();

        expect(Game::where('stage_id', $stage->id)->count())->toBe(12);
    });

    it('persists the full bracket for SingleElimination', function () {
        [$league, $season] = leagueSeasonWithTeams(8);
        $stage = Stage::factory()->singleElimination()->create(['season_id' => $season->id]);

        $this->actingAs($league->owner)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertRedirect();

        // 8 teams → n-1 = 7 games across QF/SF/F.
        expect(Game::where('stage_id', $stage->id)->count())->toBe(7);
    });

    it('surfaces "already has fixtures" as a session error on re-run', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);
        Game::factory()->create(['stage_id' => $stage->id, 'season_id' => $season->id]);

        $this->actingAs($league->owner)
            ->from("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertRedirect()
            ->assertSessionHasErrors('fixtures');
    });

    it('surfaces "no teams" as a session error', function () {
        [$league, $season] = leagueSeasonWithTeams(0);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);

        $this->actingAs($league->owner)
            ->from("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertSessionHasErrors('fixtures');
    });

    it('surfaces "no groups defined" for an empty GroupStage', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->groupStage()->create(['season_id' => $season->id]);

        $this->actingAs($league->owner)
            ->from("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}")
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertSessionHasErrors('fixtures');
    });

    it('persists per-group fixtures when GroupStage has groups with teams', function () {
        [$league, $season] = leagueSeasonWithTeams(0);
        $stage = Stage::factory()->groupStage()->create(['season_id' => $season->id]);

        // Two groups of 3 teams each.
        Group::factory()->create(['stage_id' => $stage->id])
            ->teams()->attach(Team::factory()->count(3)->create());
        Group::factory()->create(['stage_id' => $stage->id])
            ->teams()->attach(Team::factory()->count(3)->create());

        $this->actingAs($league->owner)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertRedirect();

        // 3 games per group × 2 groups = 6
        expect(Game::where('stage_id', $stage->id)->count())->toBe(6);
    });

    it('forbids strangers from generating fixtures', function () {
        [$league, $season] = leagueSeasonWithTeams(4);
        $stage = Stage::factory()->create([
            'season_id' => $season->id,
            'format' => StageFormat::RoundRobinSingle,
        ]);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->post("/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/generate-fixtures")
            ->assertForbidden();

        expect(Game::where('stage_id', $stage->id)->count())->toBe(0);
    });
});
