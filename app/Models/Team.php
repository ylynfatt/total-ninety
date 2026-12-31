<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'acronym',
        'home_ground',
        'year_founded',
        'city',
        'country',
        'manager',
        'website',
        'primary_colour',
        'secondary_colour',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function homeGames(): HasMany
    {
        return $this->hasMany(Game::class, 'home_team_id');
    }

    public function awayGames(): HasMany
    {
        return $this->hasMany(Game::class, 'away_team_id');
    }

    /**
     * The squad, in the order a teamsheet reads: numbered players by shirt,
     * then anyone still unnumbered, alphabetically.
     */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class)
            ->orderByRaw('shirt_number is null')
            ->orderBy('shirt_number')
            ->orderBy('last_name');
    }

    public function seasons(): BelongsToMany
    {
        return $this->belongsToMany(Season::class, 'season_team')
            ->withTimestamps()
            ->withPivot('joined_at');
    }
}
