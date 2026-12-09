<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CompPlanSeeder::class);

        if (app()->environment('local', 'testing')) {
            User::factory()->create([
                'name' => 'Demo Admin',
                'email' => 'admin@cng.test',
            ]);
        }
    }
}
