<?php

namespace App\Actions\Fortify;

use App\Enums\UserRole;
use App\Models\Office;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user together with their office.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'office_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'country' => ['required', Rule::in(['sa', 'eg', 'other'])],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($validated) {
            $locale = $validated['locale'] ?? 'ar';

            $office = Office::create([
                'name' => $validated['office_name'],
                'country' => $validated['country'],
                'default_locale' => $locale,
                'timezone' => Office::timezoneForCountry($validated['country']),
                'brand_color' => '#0f766e',
                'trial_ends_at' => now()->addDays((int) config('plans.trial_days', 14)),
            ]);

            return User::create([
                'office_id' => $office->id,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => UserRole::Owner,
                'locale' => $locale,
            ]);
        });
    }
}
