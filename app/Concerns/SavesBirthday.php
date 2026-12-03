<?php

namespace App\Concerns;

use App\Loyalty\EmberClub;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** The optional birthday (month and day, no year) on sign-up and the profile. */
trait SavesBirthday
{
    /**
     * @param  array<string, mixed>  $input  birth_month and birth_day
     *
     * @throws ValidationException when only half is filled in, or there's no such day
     */
    protected function birthdayFrom(array $input): ?string
    {
        $month = (int) ($input['birth_month'] ?? 0);
        $day = (int) ($input['birth_day'] ?? 0);

        if ($month === 0 && $day === 0) {
            return null;
        }

        // 2000 was a leap year, so 29 February is fine.
        if (! checkdate($month, $day, 2000)) {
            throw ValidationException::withMessages(['birthday' => 'Choose both a month and a day that exists.']);
        }

        return sprintf('%02d-%02d', $month, $day);
    }

    /** @throws ValidationException when it was changed less than a year ago */
    protected function setBirthday(User $user, ?string $birthday): void
    {
        if ($birthday === $user->birthday) {
            return;
        }

        if ($birthday !== null) {
            if ($user->birthday_saved_at?->gt(now()->subDays(EmberClub::YEARLY_DAYS))) {
                throw ValidationException::withMessages(['birthday' => 'You can change your birthday once a year.']);
            }

            $user->birthday_saved_at = now();
        }

        $user->birthday = $birthday;
    }
}
