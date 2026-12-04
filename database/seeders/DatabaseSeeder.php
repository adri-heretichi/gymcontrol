<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Instalación inicial: operadores originales y catálogo, sin socios precargados.
        if (User::query()->doesntExist()) {
            $this->call(UserSeeder::class);
        }

        $this->call(DisciplinaSeeder::class);
    }
}
