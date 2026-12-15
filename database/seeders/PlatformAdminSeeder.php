<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use InvalidArgumentException;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $bootstrapEmail = strtolower(trim((string) config('tillsync.bootstrap_admin_email', '')));
        $bootstrapPassword = config('tillsync.bootstrap_admin_password');

        if ($bootstrapEmail !== '' || filled($bootstrapPassword)) {
            if (! filter_var($bootstrapEmail, FILTER_VALIDATE_EMAIL)
                || ! is_string($bootstrapPassword)
                || strlen($bootstrapPassword) < 10
                || ! preg_match('/[A-Za-z]/', $bootstrapPassword)
                || ! preg_match('/[0-9]/', $bootstrapPassword)) {
                throw new InvalidArgumentException('Set a valid TILLSYNC_BOOTSTRAP_ADMIN_EMAIL and a TILLSYNC_BOOTSTRAP_ADMIN_PASSWORD with at least 10 characters, including letters and numbers.');
            }

            $user = User::query()->whereRaw('LOWER(email) = ?', [$bootstrapEmail])->first() ?? new User();
            $user->forceFill([
                'name' => $user->exists ? $user->name : config('tillsync.bootstrap_admin_name'),
                'email' => $user->exists ? $user->email : $bootstrapEmail,
                'password' => $bootstrapPassword,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'is_platform_admin' => true,
            ])->save();
        }

        foreach (config('tillsync.admin_emails', []) as $email) {
            User::query()->whereRaw('LOWER(email) = ?', [strtolower($email)])
                ->update(['is_platform_admin' => true]);
        }
    }
}
