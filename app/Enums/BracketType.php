<?php

namespace App\Enums;

/**
 * Which half of a multi-bracket knockout a game belongs to.
 *
 * Single-elimination stages leave games' bracket null — they have exactly one
 * bracket, so the (round, bracket_position) pair alone identifies a slot.
 * Double elimination needs the extra axis because its winners and losers
 * brackets both number their rounds and positions from the start, so
 * (winners, 1, 0) and (losers, 1, 0) are different games.
 */
enum BracketType: string
{
    case Winners = 'winners';
    case Losers = 'losers';
    case GrandFinal = 'grand_final';

    /**
     * Human-friendly label for UI rendering.
     */
    public function label(): string
    {
        return match ($this) {
            self::Winners => 'Winners Bracket',
            self::Losers => 'Losers Bracket',
            self::GrandFinal => 'Grand Final',
        };
    }
}
