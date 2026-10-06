<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // Local development account only (never seed this in production).
        User::factory()->create([
            'name' => 'Dev Admin',
            'email' => 'admin@shopflow.test',
            'password' => 'password',
        ]);
    }
}
