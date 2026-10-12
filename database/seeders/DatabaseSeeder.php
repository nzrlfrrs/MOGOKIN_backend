<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Akun Pengendara (User)
        User::updateOrCreate(
            ['email' => 'user@mogokin.id'],
            [
                'name' => 'Jizdan Fahrezi',
                'password' => Hash::make('password123'),
                'role' => 'user',
                'phone' => '081234567890',
                'is_active' => true,
                'is_online' => false,
            ]
        );

        // 2. Akun Mitra (Bengkel / Montir)
        User::updateOrCreate(
            ['email' => 'mitra@mogokin.id'],
            [
                'name' => 'Budi Santoso',
                'password' => Hash::make('password123'),
                'role' => 'mitra',
                'phone' => '081298765432',
                'workshop_name' => 'Bengkel Sinar Jaya',
                'workshop_address' => 'Jl. Pandanaran No. 58, Semarang',
                'latitude' => -6.98970000,
                'longitude' => 110.42290000,
                'is_active' => true,
                'is_online' => true,
            ]
        );

        // 3. Akun Admin
        User::updateOrCreate(
            ['email' => 'admin@mogokin.id'],
            [
                'name' => 'Admin MOGOKIN',
                'password' => Hash::make('password123'),
                'role' => 'admin',
                'phone' => '081211112222',
                'is_active' => true,
                'is_online' => false,
            ]
        );
    }
}
