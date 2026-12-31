<?php

use App\Enums\GameEventType;
use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\League;
use App\Models\Player;
use App\Models\Result;
use App\Models\Season;
use App\Models\Stage;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

function gamecastChain(array $gameAttributes = []): array
{
    $league = League::factory()->create();
    $season = Season::factory()->for($league)->create();
    $stage = Stage::factory()->for($season)->create();
    $game = Game::factory()->for($season)->for($stage)->create($gameAttributes);

    return [$league, $season, $stage, $game];
}

function gamecastUrl(League $league, Season $season, Stage $stage, Game $game): string
{
    return "/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/games/{$game->id}";
}

describe('GamecastController show', function () {
    it('renders the gamecast for unauthenticated visitors', function () {
        [$league, $season, $stage, $game] = gamecastChain();

        $this->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Gamecast/Show')
                ->where('game.id', $game->id)
                ->has('events', 0)
            );
    });

    it('includes the live score and status', function () {
        [$league, $season, $stage, $game] = gamecastChain([
            'status' => GameStatus::Live,
            'current_minute' => 55,
        ]);

        Result::factory()->for($game)->create([
            'home_team_score' => 3,
            'away_team_score' => 2,
        ]);

        $this->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('game.status', GameStatus::Live->value)
                ->where('game.status_label', 'Live')
                ->where('game.current_minute', 55)
                ->where('game.home_team_score', 3)
                ->where('game.away_team_score', 2)
            );
    });

    it('returns events ordered by minute with resolved names', function () {
        [$league, $season, $stage, $game] = gamecastChain();
        $team = Team::factory()->create(['acronym' => 'HOM']);
        $scorer = Player::factory()->for($team)->create(['first_name' => 'Alex', 'last_name' => 'Striker']);

        GameEvent::factory()->for($game)->create([
            'type' => GameEventType::Commentary,
            'minute' => 40,
            'description' => 'Chance!',
        ]);

        GameEvent::factory()->for($game)->goal()->create([
            'minute' => 12,
            'team_id' => $team->id,
            'player_id' => $scorer->id,
        ]);

        $this->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('events', 2)
                ->where('events.0.minute', 12)
                ->where('events.0.type', GameEventType::Goal->value)
                ->where('events.0.type_label', 'Goal')
                ->where('events.0.is_scoring', true)
                ->where('events.0.team_acronym', 'HOM')
                ->where('events.0.player_name', 'Alex Striker')
                ->where('events.1.minute', 40)
            );
    });

    it('tags each event with the side it belongs to', function () {
        $league = League::factory()->create();
        $season = Season::factory()->for($league)->create();
        $stage = Stage::factory()->for($season)->create();
        $home = Team::factory()->create();
        $away = Team::factory()->create();
        $game = Game::factory()->for($season)->for($stage)->create([
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
        ]);

        GameEvent::factory()->for($game)->goal()->create(['minute' => 10, 'team_id' => $home->id]);
        GameEvent::factory()->for($game)->goal()->create(['minute' => 20, 'team_id' => $away->id]);
        GameEvent::factory()->for($game)->create(['type' => GameEventType::HalfTime, 'minute' => 45, 'team_id' => null]);

        $this->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('events.0.side', 'home')
                ->where('events.1.side', 'away')
                ->where('events.2.side', null)
            );
    });

    it('labels the second-half kick-off distinctly and drops the lifecycle minutes', function () {
        [$league, $season, $stage, $game] = gamecastChain();

        GameEvent::factory()->for($game)->create(['type' => GameEventType::KickOff, 'minute' => null]);
        GameEvent::factory()->for($game)->goal()->create(['minute' => 30]);
        GameEvent::factory()->for($game)->create(['type' => GameEventType::HalfTime, 'minute' => 49]);
        GameEvent::factory()->for($game)->create(['type' => GameEventType::KickOff, 'minute' => 45]);
        GameEvent::factory()->for($game)->create(['type' => GameEventType::FullTime, 'minute' => 90]);

        $this->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('events.0.type_label', 'Kick Off')
                ->where('events.0.is_lifecycle', true)
                ->where('events.2.type_label', 'Half Time')
                ->where('events.3.type', GameEventType::KickOff->value)
                ->where('events.3.type_label', 'Second Half')
                ->where('events.3.is_lifecycle', true)
                ->where('events.4.type_label', 'Full Time')
            );
    });

    it('404s when the game does not belong to the stage chain', function () {
        [$league, $season, $stage] = gamecastChain();
        $otherGame = Game::factory()->create();

        $this->get(gamecastUrl($league, $season, $stage, $otherGame))
            ->assertNotFound();
    });
});

describe('squad pickers', function () {
    it('fills the event editor rosters from each team squad', function () {
        $home = Team::factory()->create();
        $away = Team::factory()->create();
        Player::factory()->create(['team_id' => $home->id, 'first_name' => 'Ada', 'last_name' => 'Hegerberg', 'shirt_number' => 14]);
        Player::factory()->create(['team_id' => $away->id, 'first_name' => 'Sam', 'last_name' => 'Kerr', 'shirt_number' => 20]);

        [$league, $season, $stage, $game] = gamecastChain(['home_team_id' => $home->id, 'away_team_id' => $away->id]);

        $this->actingAs($league->owner)
            ->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('rosters.home.team_id', $home->id)
                ->has('rosters.home.players', 1)
                ->where('rosters.home.players.0.name', 'Ada Hegerberg')
                ->where('rosters.home.players.0.shirt_number', 14)
                ->where('rosters.away.players.0.name', 'Sam Kerr')
                ->etc()
            );
    });

    it('leaves the pickers empty for a team with no squad', function () {
        $home = Team::factory()->create();
        [$league, $season, $stage, $game] = gamecastChain(['home_team_id' => $home->id]);

        $this->actingAs($league->owner)
            ->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('rosters.home.players', 0)->etc());
    });

    it('credits a squad player on the match timeline', function () {
        $home = Team::factory()->create();
        $scorer = Player::factory()->create(['team_id' => $home->id, 'first_name' => 'Ada', 'last_name' => 'Hegerberg']);
        $assister = Player::factory()->create(['team_id' => $home->id, 'first_name' => 'Caroline', 'last_name' => 'Graham Hansen']);

        [$league, $season, $stage, $game] = gamecastChain([
            'home_team_id' => $home->id,
            'status' => GameStatus::Live,
        ]);

        $this->actingAs($league->owner)->post(
            "/leagues/{$league->slug}/seasons/{$season->id}/stages/{$stage->id}/games/{$game->id}/events",
            [
                'type' => GameEventType::Goal->value,
                'minute' => 23,
                'team_id' => $home->id,
                'player_id' => $scorer->id,
                'assist_player_id' => $assister->id,
            ],
        )->assertRedirect()->assertSessionHasNoErrors();

        $event = GameEvent::sole();
        expect($event->player_id)->toBe($scorer->id);
        expect($event->assist_player_id)->toBe($assister->id);

        $this->get(gamecastUrl($league, $season, $stage, $game))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('events.0.player_name', 'Ada Hegerberg')
                ->where('events.0.assist_player_name', 'Caroline Graham Hansen')
                ->etc()
            );
    });
});

it('offers the pickers a squad in teamsheet order, matching the squad page', function () {
    $home = Team::factory()->create();
    // Created out of order on purpose: surname order would put Abbott first.
    Player::factory()->create(['team_id' => $home->id, 'first_name' => 'Nine', 'last_name' => 'Zulu', 'shirt_number' => 9]);
    Player::factory()->create(['team_id' => $home->id, 'first_name' => 'Spare', 'last_name' => 'Abbott', 'shirt_number' => null]);
    Player::factory()->create(['team_id' => $home->id, 'first_name' => 'One', 'last_name' => 'Keeper', 'shirt_number' => 1]);

    [$league, $season, $stage, $game] = gamecastChain(['home_team_id' => $home->id]);

    $this->actingAs($league->owner)
        ->get(gamecastUrl($league, $season, $stage, $game))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('rosters.home.players.0.shirt_number', 1)
            ->where('rosters.home.players.1.shirt_number', 9)
            ->where('rosters.home.players.2.shirt_number', null)
            ->where('rosters.home.players.2.name', 'Spare Abbott')
            ->etc()
        );
});

it('builds both squads without a query per player', function () {
    $home = Team::factory()->create();
    $away = Team::factory()->create();
    Player::factory()->count(11)->create(['team_id' => $home->id]);
    Player::factory()->count(11)->create(['team_id' => $away->id]);

    [$league, $season, $stage, $game] = gamecastChain(['home_team_id' => $home->id, 'away_team_id' => $away->id]);

    DB::enableQueryLog();
    $this->actingAs($league->owner)->get(gamecastUrl($league, $season, $stage, $game))->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Eager loading keeps this flat; a lazy relation would add one per team
    // and the count would climb with squad size.
    expect($queries)->toBeLessThan(25);
});
