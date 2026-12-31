<?php

use App\Models\Team;
use App\Models\User;

describe('who may take a team over', function () {
    it('redirects a guest', function () {
        $team = Team::factory()->create(['user_id' => null]);

        $this->post("/teams/{$team->id}/claim")->assertRedirect('/login');
        expect($team->fresh()->user_id)->toBeNull();
    });

    it('refuses an ordinary user, even for a team nobody owns', function () {
        $team = Team::factory()->create(['user_id' => null]);

        $this->actingAs(User::factory()->create())
            ->post("/teams/{$team->id}/claim")
            ->assertForbidden();

        expect($team->fresh()->user_id)->toBeNull();
    });

    it('refuses an ordinary user for a team someone else owns', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->create())
            ->post("/teams/{$team->id}/claim")
            ->assertForbidden();

        expect($team->fresh()->user_id)->toBe($owner->id);
    });

    it('refuses an administrator who already owns the team', function () {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create(['user_id' => $admin->id]);

        $this->actingAs($admin)->post("/teams/{$team->id}/claim")->assertForbidden();
    });
});

describe('an administrator taking a team over', function () {
    it('claims a team nobody owns', function () {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create(['user_id' => null]);

        $this->actingAs($admin)
            ->post("/teams/{$team->id}/claim")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        expect($team->fresh()->user_id)->toBe($admin->id);
    });

    it('takes over a team another user owns', function () {
        $admin = User::factory()->admin()->create();
        $previous = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $previous->id]);

        $this->actingAs($admin)->post("/teams/{$team->id}/claim")->assertRedirect();

        expect($team->fresh()->user_id)->toBe($admin->id);
    });

    it('leaves the previous owner unable to edit', function () {
        $admin = User::factory()->admin()->create();
        $previous = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $previous->id]);

        $this->actingAs($admin)->post("/teams/{$team->id}/claim");

        $this->actingAs($previous)
            ->put("/teams/{$team->id}", ['name' => 'Renamed', 'acronym' => 'REN', 'year_founded' => 1900])
            ->assertForbidden();
    });
});

describe('claiming is the only way in', function () {
    /**
     * The whole point of this shape: administrators get ownership, not a
     * standing bypass. An unclaimed team is as closed to them as to anyone.
     */
    it('does not let an administrator edit a team they have not claimed', function () {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create(['user_id' => User::factory()->create()->id, 'name' => 'Untouched FC']);

        $this->actingAs($admin)
            ->put("/teams/{$team->id}", ['name' => 'Renamed', 'acronym' => 'REN', 'year_founded' => 1900])
            ->assertForbidden();

        expect($team->fresh()->name)->toBe('Untouched FC');
    });

    it('does not let an administrator delete or manage a squad without claiming', function () {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create(['user_id' => null]);

        $this->actingAs($admin)->delete("/teams/{$team->id}")->assertForbidden();
        $this->actingAs($admin)->get("/teams/{$team->id}/players")->assertForbidden();
    });

    it('opens editing once the team is claimed', function () {
        $admin = User::factory()->admin()->create();
        $team = Team::factory()->create(['user_id' => null]);

        $this->actingAs($admin)->post("/teams/{$team->id}/claim");

        $this->actingAs($admin)->get("/teams/{$team->id}/players")->assertOk();
        $this->actingAs($admin)
            ->put("/teams/{$team->id}", ['name' => 'Claimed FC', 'acronym' => 'CFC', 'year_founded' => 1900])
            ->assertSessionHasNoErrors();

        expect($team->fresh()->name)->toBe('Claimed FC');
    });
});

describe('what the team page reveals', function () {
    it('offers the button to an administrator and names who holds the team', function () {
        $owner = User::factory()->create(['name' => 'Priscilla Orn']);
        $team = Team::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->admin()->create())
            ->get("/teams/{$team->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can.claim', true)
                ->where('owner_name', 'Priscilla Orn')
                ->etc()
            );
    });

    it('hides the owner from someone who cannot act on it', function () {
        $owner = User::factory()->create(['name' => 'Priscilla Orn']);
        $team = Team::factory()->create(['user_id' => $owner->id]);

        $this->actingAs(User::factory()->create())
            ->get("/teams/{$team->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('can.claim', false)
                ->where('owner_name', null)
                ->etc()
            );

        $this->get("/teams/{$team->id}")
            ->assertInertia(fn ($page) => $page->where('owner_name', null)->etc());
    });
});

it('cannot be granted through a request', function () {
    $user = User::factory()->create()->refresh();
    expect($user->is_admin)->toBeFalse();

    // Registration and profile updates both mass-assign; is_admin must not ride along.
    $user->fill(['is_admin' => true]);
    expect($user->is_admin)->toBeFalse();

    $user->update(['name' => 'Renamed', 'is_admin' => true]);
    expect($user->fresh()->is_admin)->toBeFalse();
    expect($user->fresh()->name)->toBe('Renamed');
});
