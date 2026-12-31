<?php

namespace Database\Seeders;

use App\Enums\PlayerPosition;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Database\Seeder;

/**
 * Squads and kit colours for a couple of the teams TeamSeeder creates, so a
 * development database has something to pick from in the gamecast's
 * goal-scorer, assist and substitution menus.
 *
 * Re-runnable: a player is matched on their team and shirt number, so running
 * it twice updates rather than duplicates.
 */
class SquadSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->squads() as $acronym => $squad) {
            $team = Team::query()->where('acronym', $acronym)->first();

            if ($team === null) {
                $this->command?->warn("No team with acronym [{$acronym}] — skipping its squad.");

                continue;
            }

            $team->update([
                'primary_colour' => $squad['primary_colour'],
                'secondary_colour' => $squad['secondary_colour'],
            ]);

            foreach ($squad['players'] as [$firstName, $lastName, $number, $position]) {
                Player::updateOrCreate(
                    ['team_id' => $team->id, 'shirt_number' => $number],
                    [
                        'first_name' => $firstName,
                        'last_name' => $lastName,
                        'position' => $position,
                    ],
                );
            }

            $this->command?->info("{$team->name}: {$team->players()->count()} players.");
        }
    }

    /**
     * @return array<string, array{primary_colour: string, secondary_colour: string, players: list<array{0: string, 1: string, 2: int, 3: PlayerPosition}>}>
     */
    private function squads(): array
    {
        $gk = PlayerPosition::Goalkeeper;
        $df = PlayerPosition::Defender;
        $mf = PlayerPosition::Midfielder;
        $fw = PlayerPosition::Forward;

        return [
            'ARS' => [
                'primary_colour' => '#EF0107',
                'secondary_colour' => '#FFFFFF',
                'players' => [
                    ['David', 'Raya', 1, $gk],
                    ['William', 'Saliba', 2, $df],
                    ['Ben', 'White', 4, $df],
                    ['Thomas', 'Partey', 5, $mf],
                    ['Gabriel', 'Magalhaes', 6, $df],
                    ['Bukayo', 'Saka', 7, $fw],
                    ['Martin', 'Odegaard', 8, $mf],
                    ['Gabriel', 'Jesus', 9, $fw],
                    ['Gabriel', 'Martinelli', 11, $fw],
                    ['Jurrien', 'Timber', 12, $df],
                    ['Jakub', 'Kiwior', 15, $df],
                    ['Oleksandr', 'Zinchenko', 17, $df],
                    ['Takehiro', 'Tomiyasu', 18, $df],
                    ['Leandro', 'Trossard', 19, $fw],
                    ['Jorginho', '', 20, $mf],
                    ['Raheem', 'Sterling', 30, $fw],
                    ['Mikel', 'Merino', 23, $mf],
                    ['Kai', 'Havertz', 29, $fw],
                    ['Declan', 'Rice', 41, $mf],
                    ['Myles', 'Lewis-Skelly', 49, $df],
                    ['Ethan', 'Nwaneri', 53, $mf],
                ],
            ],
            'LIV' => [
                'primary_colour' => '#C8102E',
                'secondary_colour' => '#00B2A9',
                'players' => [
                    ['Alisson', 'Becker', 1, $gk],
                    ['Joe', 'Gomez', 2, $df],
                    ['Wataru', 'Endo', 3, $mf],
                    ['Virgil', 'van Dijk', 4, $df],
                    ['Ibrahima', 'Konate', 5, $df],
                    ['Luis', 'Diaz', 7, $fw],
                    ['Dominik', 'Szoboszlai', 8, $mf],
                    ['Darwin', 'Nunez', 9, $fw],
                    ['Alexis', 'Mac Allister', 10, $mf],
                    ['Mohamed', 'Salah', 11, $fw],
                    ['Curtis', 'Jones', 17, $mf],
                    ['Cody', 'Gakpo', 18, $fw],
                    ['Kostas', 'Tsimikas', 21, $df],
                    ['Harvey', 'Elliott', 19, $mf],
                    ['Andrew', 'Robertson', 26, $df],
                    ['Ryan', 'Gravenberch', 38, $mf],
                    ['Caoimhin', 'Kelleher', 62, $gk],
                    ['Trent', 'Alexander-Arnold', 66, $df],
                    ['Jarell', 'Quansah', 78, $df],
                    ['Conor', 'Bradley', 84, $df],
                ],
            ],
        ];
    }
}
