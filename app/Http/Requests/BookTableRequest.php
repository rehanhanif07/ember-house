<?php

namespace App\Http\Requests;

use App\Enums\Occasion;
use App\Enums\Seating;
use App\Reservations\BookingRules;
use App\Reservations\CardHold;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needsCard = CardHold::requiredFor((int) $this->input('party_size'));

        return [
            'party_size' => ['required', 'integer', 'min:1', 'max:'.app(BookingRules::class)->get('max_party')],
            'date' => ['required', 'date_format:Y-m-d'],
            'minutes' => ['required', 'integer', 'min:0', 'max:1439'],
            'seating' => ['required', Rule::enum(Seating::class)],
            'occasion' => ['nullable', Rule::enum(Occasion::class)],
            'high_chair' => ['boolean'],
            'accessible' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:300'],
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_phone' => ['required', 'string', 'regex:/^[0-9+()\-.\s]{7,30}$/'],
            'contact_email' => ['required', 'email', 'max:190'],
            'agree_hold' => [Rule::requiredIf($needsCard), Rule::when($needsCard, 'accepted')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'party_size.max' => 'For groups of '.(app(BookingRules::class)->get('max_party') + 1).' or more, please call us and we’ll plan it with you.',
            'minutes.required' => 'Pick a time to continue.',
            'contact_name.required' => 'Enter your name.',
            'contact_phone.required' => 'Enter a phone number so we can reach you.',
            'contact_phone.regex' => 'Enter a phone number using digits, spaces, + or brackets.',
            'contact_email.required' => 'Enter your email.',
            'contact_email.email' => 'Enter a valid email.',
            'agree_hold.required' => 'Please agree to the no-show policy to hold your table.',
            'agree_hold.accepted' => 'Please agree to the no-show policy to hold your table.',
        ];
    }
}
