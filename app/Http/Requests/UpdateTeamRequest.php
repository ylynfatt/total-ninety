<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('team') instanceof Team
            && ($this->user()?->can('update', $this->route('team')) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $team = $this->route('team');
        $teamId = $team instanceof Team ? $team->id : null;

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('teams', 'name')->ignore($teamId)],
            'acronym' => ['required', 'string', 'size:3', 'alpha', 'uppercase', Rule::unique('teams', 'acronym')->ignore($teamId)],
            'year_founded' => ['required', 'integer', 'min:1800', 'max:'.(int) date('Y')],
            'home_ground' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'manager' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url', 'max:255'],
            'primary_colour' => ['nullable', 'string', 'regex:/^#[0-9A-F]{6}$/'],
            'secondary_colour' => ['nullable', 'string', 'regex:/^#[0-9A-F]{6}$/'],
            // SVG is deliberately excluded: it can carry script, and these are
            // served from the app's own origin.
            'remove_logo' => ['sometimes', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=1024,max_height=1024'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('acronym') && is_string($this->input('acronym'))) {
            $this->merge(['acronym' => strtoupper(trim($this->input('acronym')))]);
        }

        // Kit colours arrive from <input type="color"> as lowercase hex; store one
        // casing so two spellings of the same colour never both end up in the DB.
        foreach (['primary_colour', 'secondary_colour'] as $colour) {
            if (is_string($this->input($colour)) && $this->input($colour) !== '') {
                $this->merge([$colour => strtoupper(trim($this->input($colour)))]);
            }
        }

        // People type "example.com"; only a scheme makes that a valid URL, and
        // rejecting it would be pedantry rather than validation.
        $website = $this->input('website');
        if (is_string($website) && trim($website) !== '' && ! preg_match('#^https?://#i', trim($website))) {
            $this->merge(['website' => 'https://'.trim($website)]);
        }
    }

    public function messages(): array
    {
        return [
            'logo.image' => 'The logo must be an image.',
            'logo.mimes' => 'The logo must be a PNG, JPEG or WebP file.',
            'logo.max' => 'The logo must be 1 MB or smaller.',
            'logo.dimensions' => 'The logo must be no larger than 1024×1024 pixels.',
            'website.url' => 'The website must be a valid address, like https://example.com.',
            'primary_colour.regex' => 'The kit colour must be a hex code, like #DA291C.',
            'secondary_colour.regex' => 'The kit colour must be a hex code, like #DA291C.',
            'acronym.size' => 'The acronym must be exactly 3 letters.',
            'acronym.alpha' => 'The acronym can only contain letters.',
            'name.unique' => 'A team with that name already exists.',
            'acronym.unique' => 'A team with that acronym already exists.',
            'year_founded.min' => 'The founding year must be 1800 or later.',
            'year_founded.max' => 'The founding year cannot be in the future.',
        ];
    }
}
