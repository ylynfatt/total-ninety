<?php

use App\Models\User;

it('promotes a user to administrator', function () {
    $user = User::factory()->create(['email' => 'coach@example.test']);

    $this->artisan('user:admin coach@example.test')
        ->expectsOutputToContain('is now an administrator')
        ->assertExitCode(0);

    expect($user->fresh()->is_admin)->toBeTrue();
});

it('revokes administrator access', function () {
    $user = User::factory()->admin()->create(['email' => 'coach@example.test']);

    $this->artisan('user:admin coach@example.test --revoke')
        ->expectsOutputToContain('is now a regular user')
        ->assertExitCode(0);

    expect($user->fresh()->is_admin)->toBeFalse();
});

it('says so rather than failing when nothing changes', function () {
    $user = User::factory()->admin()->create(['email' => 'coach@example.test']);

    $this->artisan('user:admin coach@example.test')
        ->expectsOutputToContain('already an administrator')
        ->assertExitCode(0);

    expect($user->fresh()->is_admin)->toBeTrue();
});

it('fails on an unknown email without promoting anyone', function () {
    User::factory()->create(['email' => 'coach@example.test']);

    $this->artisan('user:admin nobody@example.test')
        ->expectsOutputToContain('No user with email')
        ->assertExitCode(1);

    expect(User::where('is_admin', true)->count())->toBe(0);
});
