<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolSeeder::class);
        $this->call(CargoSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->call(UsuarioDemoSeeder::class);
        }
    }
}
