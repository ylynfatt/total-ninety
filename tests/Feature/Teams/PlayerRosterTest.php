<?php

use App\Enums\GameEventType;
use App\Enums\PlayerPosition;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;

/** @return array{0: Team, 1: User} A team and the user who created it. */
function ownedTeam(): array
{
    $owner = User::factory()->create();

    return [Team::factory()->create(['user_id' => $owner->id]), $owner];
}

/** @return array<string, mixed> */
function playerPayload(array $overrides = []): array
{
    return [...[
        'first_name' => 'Marcus',
        'last_name' => 'Rashford',
        'shirt_number' => 10,
        'position' => PlayerPosition::Forward->value,
        'date_of_birth' => '1997-10-31',
    ], ...$overrides];
}

describe('squad access', function () {
    it('redirects a guest away from squad management', function () {
        [$team] = ownedTeam();

        $this->get("/teams/{$team->id}/players")->assertRedirect('/login');
        $this->post("/teams/{$team->id}/players", playerPayload())->assertRedirect('/login');
        expect(Player::count())->toBe(0);
    });

    it('forbids a signed-in user who did not create the team', function () {
        [$team] = ownedTeam();

        $this->actingAs(User::factory()->create());

        $this->get("/teams/{$team->id}/players")->assertForbidden();
        $this->post("/teams/{$team->id}/players", playerPayload())->assertForbidden();
        expect(Player::count())->toBe(0);
    });

    it('lets the creator open the squad page', function () {
        [$team, $owner] = ownedTeam();
        Player::factory()->create(['team_id' => $team->id, 'first_name' => 'Ada', 'last_name' => 'Hegerberg', 'shirt_number' => 14]);

        $this->actingAs($owner)->get("/teams/{$team->id}/players")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teams/Players')
                ->where('team.id', $team->id)
                ->has('players', 1)
                ->where('players.0.full_name', 'Ada Hegerberg')
                ->where('players.0.shirt_number', 14)
                ->has('positions', 4)
            );
    });

    it('404s when the player in the URL belongs to another team', function () {
        [$team, $owner] = ownedTeam();
        $otherPlayer = Player::factory()->create();

        $this->actingAs($owner)
            ->put("/teams/{$team->id}/players/{$otherPlayer->id}", playerPayload())
            ->assertNotFound();
    });
});

describe('adding a player', function () {
    it('adds the player to the squad', function () {
        [$team, $owner] = ownedTeam();

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", playerPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $player = Player::sole();
        expect($player->team_id)->toBe($team->id);
        expect($player->full_name)->toBe('Marcus Rashford');
        expect($player->position)->toBe(PlayerPosition::Forward);
        expect($player->shirt_number)->toBe(10);
    });

    it('requires a first and last name', function () {
        [$team, $owner] = ownedTeam();

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", playerPayload(['first_name' => '', 'last_name' => '']))
            ->assertSessionHasErrors(['first_name', 'last_name']);
        expect(Player::count())->toBe(0);
    });

    it('accepts a player with nothing but a name', function () {
        [$team, $owner] = ownedTeam();

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", ['first_name' => 'Trialist', 'last_name' => 'Unknown'])
            ->assertSessionHasNoErrors();

        expect(Player::sole()->shirt_number)->toBeNull();
    });

    it('rejects a shirt number already worn in this squad', function () {
        [$team, $owner] = ownedTeam();
        Player::factory()->create(['team_id' => $team->id, 'shirt_number' => 10]);

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", playerPayload(['shirt_number' => 10]))
            ->assertSessionHasErrors(['shirt_number' => 'Another player in this squad already wears that number.']);
        expect(Player::count())->toBe(1);
    });

    it('allows the same shirt number in a different squad', function () {
        [$team, $owner] = ownedTeam();
        Player::factory()->create(['shirt_number' => 10]); // another team's number 10

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", playerPayload(['shirt_number' => 10]))
            ->assertSessionHasNoErrors();
        expect($team->players()->count())->toBe(1);
    });

    it('allows more than one unnumbered player in a squad', function () {
        [$team, $owner] = ownedTeam();
        Player::factory()->create(['team_id' => $team->id, 'shirt_number' => null]);

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", playerPayload(['shirt_number' => null]))
            ->assertSessionHasNoErrors();
        expect($team->players()->count())->toBe(2);
    });

    it('rejects an unknown position and a future date of birth', function () {
        [$team, $owner] = ownedTeam();

        $this->actingAs($owner)
            ->post("/teams/{$team->id}/players", playerPayload(['position' => 'SWEEPER']))
            ->assertSessionHasErrors('position');

        $this->post("/teams/{$team->id}/players", playerPayload(['date_of_birth' => now()->addYear()->toDateString()]))
            ->assertSessionHasErrors('date_of_birth');
    });
});

describe('editing and removing', function () {
    it('updates a player and lets them keep their own number', function () {
        [$team, $owner] = ownedTeam();
        $player = Player::factory()->create(['team_id' => $team->id, 'shirt_number' => 7, 'last_name' => 'Old']);

        $this->actingAs($owner)
            ->put("/teams/{$team->id}/players/{$player->id}", playerPayload(['last_name' => 'New', 'shirt_number' => 7]))
            ->assertSessionHasNoErrors();

        expect($player->fresh()->last_name)->toBe('New');
        expect($player->fresh()->shirt_number)->toBe(7);
    });

    it('still blocks taking a number a squadmate wears', function () {
        [$team, $owner] = ownedTeam();
        Player::factory()->create(['team_id' => $team->id, 'shirt_number' => 9]);
        $player = Player::factory()->create(['team_id' => $team->id, 'shirt_number' => 7]);

        $this->actingAs($owner)
            ->put("/teams/{$team->id}/players/{$player->id}", playerPayload(['shirt_number' => 9]))
            ->assertSessionHasErrors('shirt_number');
        expect($player->fresh()->shirt_number)->toBe(7);
    });

    it('removes a player with no match history', function () {
        [$team, $owner] = ownedTeam();
        $player = Player::factory()->create(['team_id' => $team->id]);

        $this->actingAs($owner)
            ->delete("/teams/{$team->id}/players/{$player->id}")
            ->assertSessionHasNoErrors();
        expect(Player::count())->toBe(0);
    });

    it('refuses to remove a player credited in a match timeline', function (string $column) {
        [$team, $owner] = ownedTeam();
        $player = Player::factory()->create(['team_id' => $team->id]);
        GameEvent::factory()->create([
            'game_id' => Game::factory()->create()->id,
            'type' => GameEventType::Goal,
            $column => $player->id,
        ]);

        $this->actingAs($owner)
            ->delete("/teams/{$team->id}/players/{$player->id}")
            ->assertSessionHasErrors('delete');
        expect(Player::count())->toBe(1);
    })->with([
        'scorer' => 'player_id',
        'assist' => 'assist_player_id',
        'substitute' => 'secondary_player_id',
    ]);
});

it('lists the squad on the public team page in teamsheet order', function () {
    $team = Team::factory()->create();
    Player::factory()->create(['team_id' => $team->id, 'first_name' => 'Unnumbered', 'last_name' => 'Zz', 'shirt_number' => null]);
    Player::factory()->create(['team_id' => $team->id, 'first_name' => 'Nine', 'last_name' => 'Striker', 'shirt_number' => 9]);
    Player::factory()->create(['team_id' => $team->id, 'first_name' => 'One', 'last_name' => 'Keeper', 'shirt_number' => 1]);

    $this->get("/teams/{$team->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('players', 3)
            ->where('players.0.shirt_number', 1)
            ->where('players.1.shirt_number', 9)
            ->where('players.2.shirt_number', null)
            ->etc()
        );
});
