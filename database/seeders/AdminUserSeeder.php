<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'rachmanj'],
            [
                'name' => 'Rachman Yulikiswanto',
                'email' => null,
                'role' => 'admin',
                'password' => env('GS_ADMIN_PASSWORD', 'gs-admin-2026'),
            ]
        );
    }
}
