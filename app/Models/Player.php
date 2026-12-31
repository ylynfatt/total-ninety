<?php

namespace App\Models;

use App\Enums\PlayerPosition;
use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory;

    protected $fillable = [
        'team_id',
        'first_name',
        'last_name',
        'shirt_number',
        'position',
        'date_of_birth',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'shirt_number' => 'integer',
            'position' => PlayerPosition::class,
        ];
    }

    /**
     * The player's name as a squad list or commentary line would print it.
     *
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Whether any game event credits this player — as thescorer, the
     * assister, or the other side of a substitution.
     */
    public function appearsInGameEvents(): bool
    {
        return GameEvent::query()
            ->where('player_id', $this->id)
            ->orWhere('assist_player_id', $this->id)
            ->orWhere('secondary_player_id', $this->id)
            ->exists();
    }
}
