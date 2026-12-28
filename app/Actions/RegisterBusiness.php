<?php

namespace App\Actions;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The phone must already be verified. */
class RegisterBusiness
{
    public function handle(string $phone, string $firstName, string $lastName, ?string $businessName): User
    {
        return DB::transaction(function () use ($phone, $firstName, $lastName, $businessName) {
            $user = User::updateOrCreate(['phone' => $phone], ['first_name' => $firstName, 'last_name' => $lastName]);

            // Serializes simultaneous registrations, so only one of them creates the business.
            User::lockForUpdate()->findOrFail($user->id);

            // An existing owner keeps their business and is simply signed in.
            if (! $user->business()->exists()) {
                $business = new Business(['name' => $businessName]);
                $business->owner()->associate($user)->save();
            }

            return $user;
        });
    }
}
