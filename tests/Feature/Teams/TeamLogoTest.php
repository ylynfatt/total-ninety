<?php

use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

/** @return array<string, mixed> Valid team input, so each test varies only the logo. */
function logoPayload(array $overrides = []): array
{
    return [...[
        'name' => 'Manchester United',
        'acronym' => 'MUN',
        'year_founded' => 1878,
    ], ...$overrides];
}

function crest(string $name = 'crest.png', int $width = 256, int $height = 256): UploadedFile
{
    return UploadedFile::fake()->image($name, $width, $height);
}

describe('uploading a logo', function () {
    it('stores the file and records its path', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => crest()]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $team = Team::sole();
        expect($team->logo)->not->toBeNull();
        Storage::disk('public')->assertExists($team->logo);
    });

    it('exposes a public URL for the stored file', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => crest()]));

        $team = Team::sole();
        expect($team->logo_url)->toContain($team->logo);
    });

    it('serves a host-relative URL so the crest loads on any hostname', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => crest()]));

        // Storage::url() builds an absolute URL from APP_URL, which breaks the
        // image whenever the app is reached on another host or port.
        $url = Team::sole()->logo_url;
        expect($url)->toStartWith('/storage/');
        expect(parse_url($url, PHP_URL_HOST))->toBeNull();
    });

    it('leaves a team with no logo alone', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload())
            ->assertSessionHasNoErrors();

        expect(Team::sole()->logo)->toBeNull();
        expect(Team::sole()->logo_url)->toBeNull();
    });
});

describe('logo validation', function () {
    it('rejects a file that is not an image', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => UploadedFile::fake()->create('badge.pdf', 10, 'application/pdf')]))
            ->assertSessionHasErrors('logo');

        expect(Team::count())->toBe(0);
    });

    it('rejects SVG, which can carry script', function () {
        $svg = UploadedFile::fake()->createWithContent(
            'badge.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        );

        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => $svg]))
            ->assertSessionHasErrors('logo');

        expect(Team::count())->toBe(0);
    });

    it('rejects a file over 1 MB', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => crest()->size(1025)]))
            ->assertSessionHasErrors(['logo' => 'The logo must be 1 MB or smaller.']);
    });

    it('rejects an image larger than 1024 pixels', function () {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['logo' => crest('huge.png', 2000, 2000)]))
            ->assertSessionHasErrors('logo');
    });

    it('accepts every allowed format', function (string $acronym, string $file) {
        $this->actingAs(User::factory()->create())
            ->post('/teams', logoPayload(['name' => "Club {$acronym}", 'acronym' => $acronym, 'logo' => crest($file)]))
            ->assertSessionHasNoErrors();

        expect(Team::sole()->logo)->not->toBeNull();
    })->with([
        'png' => ['PNG', 'crest.png'],
        'jpeg' => ['JPG', 'crest.jpg'],
        'webp' => ['WEB', 'crest.webp'],
    ]);
});

describe('replacing and removing', function () {
    it('deletes the old file when a new one is uploaded', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['logo' => crest('first.png')]));
        $first = $team->fresh()->logo;

        $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['logo' => crest('second.png')]));
        $second = $team->fresh()->logo;

        expect($second)->not->toBe($first);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);
    });

    it('removes the logo and its file when asked', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['logo' => crest()]));
        $stored = $team->fresh()->logo;

        $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['remove_logo' => true]));

        expect($team->fresh()->logo)->toBeNull();
        Storage::disk('public')->assertMissing($stored);
    });

    it('keeps the logo when an edit does not mention it', function () {
        $owner = User::factory()->create();
        $team = Team::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['logo' => crest()]));
        $stored = $team->fresh()->logo;

        $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['name' => 'Renamed United']));

        expect($team->fresh()->logo)->toBe($stored);
        Storage::disk('public')->assertExists($stored);
    });

    it('refuses an upload from a user who did not create the team', function () {
        $team = Team::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs(User::factory()->create())
            ->put("/teams/{$team->id}", logoPayload(['logo' => crest()]))
            ->assertForbidden();

        expect($team->fresh()->logo)->toBeNull();
    });
});

it('deletes the file when the team is deleted', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['logo' => crest()]));
    $stored = $team->fresh()->logo;

    $this->actingAs($owner)->delete("/teams/{$team->id}")->assertRedirect();

    expect(Team::count())->toBe(0);
    Storage::disk('public')->assertMissing($stored);
});

it('carries the logo URL to the pages that show a badge', function () {
    $owner = User::factory()->create();
    $team = Team::factory()->create(['user_id' => $owner->id]);
    $this->actingAs($owner)->put("/teams/{$team->id}", logoPayload(['logo' => crest()]));

    $this->get("/teams/{$team->id}")
        ->assertInertia(fn ($page) => $page->whereNot('team.logo_url', null)->etc());

    $this->get('/teams')
        ->assertInertia(fn ($page) => $page->whereNot('teams.0.logo_url', null)->etc());

    $this->actingAs($owner)->get("/teams/{$team->id}/players")
        ->assertInertia(fn ($page) => $page->whereNot('team.logo_url', null)->etc());
});
