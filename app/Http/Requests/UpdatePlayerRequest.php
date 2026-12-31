<?php

namespace App\Http\Requests;

use App\Enums\PlayerPosition;
use App\Models\Player;
use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * A roster belongs to its team, so managing one is a team mutation — the same
 * creator-only rule TeamPolicy already enforces.
 */
class UpdatePlayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $team = $this->route('team');

        return $team instanceof Team
            && ($this->user()?->can('update', $team) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'shirt_number' => ['nullable', 'integer', 'min:1', 'max:99', $this->uniqueShirtNumber()],
            'position' => ['nullable', Rule::enum(PlayerPosition::class)],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
        ];
    }

    /**
     * Two players in the same squad can't wear the same number. Numbers stay
     * free across teams, and null is always allowed — a squad can have players
     * who haven't been assigned one yet.
     */
    protected function uniqueShirtNumber(): Unique
    {
        $team = $this->route('team');

        $player = $this->route('player');

        return Rule::unique('players', 'shirt_number')
            ->where(fn ($query) => $query->where('team_id', $team instanceof Team ? $team->id : null))
            ->ignore($player instanceof Player ? $player->id : null);
    }

    public function messages(): array
    {
        return [
            'shirt_number.unique' => 'Another player in this squad already wears that number.',
            'date_of_birth.before' => 'The date of birth must be in the past.',
            'position.Illuminate\Validation\Rules\Enum' => 'Choose one of the listed positions.',
        ];
    }
}
