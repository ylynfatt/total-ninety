<?php

namespace App\Http\Controllers;

use App\Domain\Teams\TeamLogoStorage;
use App\Http\Requests\StoreTeamRequest;
use App\Http\Requests\UpdateTeamRequest;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teams remain discoverable across leagues; only their creator may mutate
 * them. Existing unowned shared teams remain read-only until assigned.
 */
class TeamsController extends Controller
{
    public function __construct(private TeamLogoStorage $logos) {}

    public function index(): Response
    {
        $teams = Team::query()
            ->orderBy('name')
            ->withCount(['seasons' => fn ($query) => $query->whereHas('league', fn ($league) => $league
                ->where('is_public', true)->orWhere('user_id', request()->user()?->id))])
            ->get(['id', 'name', 'acronym', 'home_ground', 'year_founded', 'city', 'country', 'primary_colour', 'secondary_colour', 'logo']);

        return Inertia::render('Teams/Index', [
            'teams' => $teams,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Team::class);

        return Inertia::render('Teams/Create');
    }

    public function store(StoreTeamRequest $request): RedirectResponse
    {
        $attributes = $request->safe()->except(['logo']);

        if ($request->hasFile('logo')) {
            $attributes['logo'] = $this->logos->put($request->file('logo'));
        }

        $team = Team::create([...$attributes, 'user_id' => $request->user()->id]);

        return redirect()
            ->route('teams.show', $team)
            ->with('status', "Team \"{$team->name}\" added.");
    }

    public function show(Team $team): Response
    {
        $team->load([
            'seasons' => fn ($query) => $query->whereHas('league', fn ($league) => $league
                ->where('is_public', true)->orWhere('user_id', request()->user()?->id))->select(['seasons.id', 'league_id', 'seasons.name']),
            'seasons.league:id,name,slug',
            'owner:id,name',
        ]);

        // Only an administrator who could act on it is told who holds a team.
        $canClaim = request()->user()?->can('claim', $team) ?? false;

        return Inertia::render('Teams/Show', [
            'team' => $team,
            'players' => $team->players()->get()->map(fn (Player $player): array => [
                'id' => $player->id,
                'full_name' => $player->full_name,
                'shirt_number' => $player->shirt_number,
                'position_label' => $player->position?->label(),
            ])->all(),
            'owner_name' => $canClaim ? $team->owner?->name : null,
            'can' => [
                'claim' => $canClaim,
                'update' => request()->user()?->can('update', $team) ?? false,
                'delete' => (request()->user()?->can('delete', $team) ?? false)
                    && ! $team->seasons()->exists() && ! $team->homeGames()->exists() && ! $team->awayGames()->exists(),
            ],
        ]);
    }

    public function edit(Team $team): Response
    {
        $this->authorize('update', $team);

        return Inertia::render('Teams/Edit', [
            'team' => $team,
        ]);
    }

    public function update(UpdateTeamRequest $request, Team $team): RedirectResponse
    {
        $attributes = $request->safe()->except(['logo', 'remove_logo']);

        // A replaced or cleared badge is deleted only once the new value is
        // known, so a failed upload can't leave the team with neither.
        if ($request->boolean('remove_logo')) {
            $attributes['logo'] = null;
        } elseif ($request->hasFile('logo')) {
            $attributes['logo'] = $this->logos->put($request->file('logo'));
        }

        $replaced = array_key_exists('logo', $attributes) ? $team->logo : null;

        $team->update($attributes);

        if ($replaced !== null && $replaced !== $team->logo) {
            $this->logos->discard($replaced);
        }

        return redirect()
            ->route('teams.show', $team)
            ->with('status', "Team \"{$team->name}\" updated.");
    }

    /**
     * Hand an unowned or abandoned team to the administrator asking for it,
     * so there is someone who can edit it and a record of who took it.
     */
    public function claim(Team $team): RedirectResponse
    {
        $this->authorize('claim', $team);

        $previousOwner = $team->owner?->name;
        $team->update(['user_id' => request()->user()->id]);

        return back()->with('status', $previousOwner === null
            ? "You now own \"{$team->name}\"."
            : "You took \"{$team->name}\" over from {$previousOwner}.");
    }

    public function destroy(Team $team): RedirectResponse
    {
        $this->authorize('delete', $team);

        if ($team->seasons()->exists() || $team->homeGames()->exists() || $team->awayGames()->exists()) {
            return back()->withErrors([
                'delete' => "\"{$team->name}\" is used by a season or fixture and cannot be deleted.",
            ]);
        }

        $name = $team->name;
        $team->delete();

        return redirect()
            ->route('teams.index')
            ->with('status', "Team \"{$name}\" deleted.");
    }
}
