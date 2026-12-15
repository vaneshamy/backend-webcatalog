<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    /**
     * Akun admin demo untuk penilai (dicantumkan di README).
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@kencana.test'],
            ['name' => 'Admin Kencana', 'password' => 'password123'],
        );
    }
}
