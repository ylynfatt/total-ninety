<?php

namespace App\Enums;

/**
 * Broad outfield role, stored as the short code squad lists already use.
 * Deliberately coarse — a roster needs to say what a player does, not model
 * the difference between a left-back and a wing-back.
 */
enum PlayerPosition: string
{
    case Goalkeeper = 'GK';
    case Defender = 'DF';
    case Midfielder = 'MF';
    case Forward = 'FW';

    /**
     * Human-friendly label for UI rendering.
     */
    public function label(): string
    {
        return match ($this) {
            self::Goalkeeper => 'Goalkeeper',
            self::Defender => 'Defender',
            self::Midfielder => 'Midfielder',
            self::Forward => 'Forward',
        };
    }
}
