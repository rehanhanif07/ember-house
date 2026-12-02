<?php

namespace App\Actions\Fortify;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use ProfileValidationRules;

    /**
     * Validate and create a newly registered customer.
     *
     * The form asks for first and last name separately; the account keeps one full name.
     * There's a single password box with a Show button, so no "confirm password" field.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => $this->emailRules(),
            'phone' => ['required', 'string', 'regex:/^[0-9+()\-.\s]{7,30}$/'],
            'password' => ['required', 'string', Password::default()],
            'terms' => ['accepted'],
        ], [
            'first_name.required' => 'Enter your first name.',
            'last_name.required' => 'Enter your last name.',
            'phone.required' => 'Enter a mobile number for order updates.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + or brackets.',
            'terms.accepted' => 'Please accept the terms to continue.',
        ])->validate();

        return User::create([
            'name' => trim($input['first_name']).' '.trim($input['last_name']),
            'email' => $input['email'],
            'phone' => $input['phone'],
            'password' => $input['password'],
        ]);
    }
}
