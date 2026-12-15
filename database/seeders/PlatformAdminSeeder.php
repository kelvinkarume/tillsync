<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('tillsync.admin_emails', []) as $email) {
            User::query()->whereRaw('LOWER(email) = ?', [strtolower($email)])
                ->update(['is_platform_admin' => true]);
        }
    }
}
