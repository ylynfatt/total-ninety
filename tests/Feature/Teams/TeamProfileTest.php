<?php

use App\Models\Team;
use App\Models\User;

/** @return array<string, mixed> Valid team input, so each test varies only the field it is about. */
function teamPayload(array $overrides = []): array
{
    return [...[
        'name' => 'Manchester United',
        'acronym' => 'MUN',
        'year_founded' => 1878,
        'home_ground' => 'Old Trafford',
        'city' => 'Manchester',
        'country' => 'England',
        'manager' => 'Erik ten Hag',
        'website' => 'https://manutd.com',
        'primary_colour' => '#DA291C',
        'secondary_colour' => '#FBE122',
    ], ...$overrides];
}

describe('storing a profile', function () {
    it('saves every profile field', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $team = Team::sole();
        expect($team->city)->toBe('Manchester');
        expect($team->country)->toBe('England');
        expect($team->manager)->toBe('Erik ten Hag');
        expect($team->website)->toBe('https://manutd.com');
        expect($team->primary_colour)->toBe('#DA291C');
        expect($team->secondary_colour)->toBe('#FBE122');
    });

    it('keeps a team with no profile at all valid', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', [
                'name' => 'Sunday League FC',
                'acronym' => 'SLF',
                'year_founded' => 2019,
            ])
            ->assertSessionHasNoErrors();

        $team = Team::sole();
        expect($team->city)->toBeNull();
        expect($team->manager)->toBeNull();
        expect($team->primary_colour)->toBeNull();
    });

    it('treats a cleared field as empty rather than invalid', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload(['city' => '', 'manager' => '', 'website' => '', 'primary_colour' => '']))
            ->assertSessionHasNoErrors();

        expect(Team::sole()->primary_colour)->toBeNull();
    });
});

describe('profile validation', function () {
    it('rejects a colour that is not a six-digit hex code', function (string $colour) {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload(['primary_colour' => $colour]))
            ->assertSessionHasErrors(['primary_colour' => 'The kit colour must be a hex code, like #DA291C.']);
        expect(Team::count())->toBe(0);
    })->with([
        'no hash' => 'DA291C',
        'shorthand' => '#F00',
        'not hex' => '#GGGGGG',
        'too long' => '#DA291CC',
        'a colour name' => 'red',
    ]);

    it('stores a lowercase hex code in one casing', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload(['primary_colour' => '#da291c']))
            ->assertSessionHasNoErrors();

        expect(Team::sole()->primary_colour)->toBe('#DA291C');
    });

    it('adds the scheme to a bare domain', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload(['website' => 'manutd.com']))
            ->assertSessionHasNoErrors();

        expect(Team::sole()->website)->toBe('https://manutd.com');
    });

    it('rejects a website that is not an address', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload(['website' => 'not a website']))
            ->assertSessionHasErrors('website');
    });

    it('rejects profile text beyond the column length', function (string $field) {
        $this->actingAs(User::factory()->create())
            ->post('/teams', teamPayload([$field => str_repeat('a', 256)]))
            ->assertSessionHasErrors($field);
    })->with(['city', 'country', 'manager']);
});

describe('editing a profile', function () {
    it('lets the creator change the profile', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->withProfile()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->put("/teams/{$team->id}", teamPayload(['city' => 'Salford', 'primary_colour' => '#000000']))
            ->assertSessionHasNoErrors();

        expect($team->fresh()->city)->toBe('Salford');
        expect($team->fresh()->primary_colour)->toBe('#000000');
    });

    it('lets the creator clear a profile field', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->withProfile()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->put("/teams/{$team->id}", teamPayload(['manager' => '', 'secondary_colour' => '']))
            ->assertSessionHasNoErrors();

        expect($team->fresh()->manager)->toBeNull();
        expect($team->fresh()->secondary_colour)->toBeNull();
    });

    it('still refuses a user who did not create the team', function () {
        $team = Team::factory()->withProfile()->create(['user_id' => User::factory()->create()->id]);
        $before = $team->city;

        $this->actingAs(User::factory()->create())
            ->put("/teams/{$team->id}", teamPayload(['city' => 'Hijacked']))
            ->assertForbidden();

        expect($team->fresh()->city)->toBe($before);
    });
});

describe('profile on the pages', function () {
    it('carries the profile to the team page', function () {
        $team = Team::factory()->create([
            'city' => 'Manchester',
            'country' => 'England',
            'manager' => 'Erik ten Hag',
            'website' => 'https://manutd.com',
            'primary_colour' => '#DA291C',
        ]);

        $this->get("/teams/{$team->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('team.city', 'Manchester')
                ->where('team.country', 'England')
                ->where('team.manager', 'Erik ten Hag')
                ->where('team.website', 'https://manutd.com')
                ->where('team.primary_colour', '#DA291C')
                ->etc()
            );
    });

    it('carries the kit colours to the index so badges can use them', function () {
        Team::factory()->create(['primary_colour' => '#DA291C', 'secondary_colour' => '#FBE122', 'city' => 'Manchester']);

        $this->get('/teams')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('teams.0.primary_colour', '#DA291C')
                ->where('teams.0.secondary_colour', '#FBE122')
                ->where('teams.0.city', 'Manchester')
                ->etc()
            );
    });

    it('carries the kit colours to the squad page', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'primary_colour' => '#DA291C']);

        $this->actingAs($owner)
            ->get("/teams/{$team->id}/players")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('team.primary_colour', '#DA291C')->etc());
    });

    it('prefills the edit form with the stored profile', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id, 'city' => 'Manchester', 'primary_colour' => '#DA291C']);

        $this->actingAs($owner)
            ->get("/teams/{$team->id}/edit")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teams/Edit')
                ->where('team.city', 'Manchester')
                ->where('team.primary_colour', '#DA291C')
                ->etc()
            );
    });
});
