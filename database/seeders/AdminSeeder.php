<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder khusus untuk inisialisasi akun Administrator sistem Edubank.
 */
class AdminSeeder extends Seeder
{
    /**
     * Menjalankan proses seeding akun administrator.
     */
    public function run(): void
    {
        $admins = [
            [
                'name'              => 'Zaqi Alfiansyah',
                'email'             => 'zaqqgravity@gmail.com',
                'password'          => Hash::make('Zaqialfiansyah379#'),
                'role'              => 'admin',
                'status'            => 'active',
                'email_verified_at' => now(),
            ],
            [
                'name'              => 'Administrator Edubank',
                'email'             => 'admin@edubank.web.id',
                'password'          => Hash::make('Zaqialfiansyah379#'),
                'role'              => 'admin',
                'status'            => 'active',
                'email_verified_at' => now(),
            ],
        ];

        foreach ($admins as $adminData) {
            User::updateOrCreate(
                ['email' => $adminData['email']],
                $adminData
            );
        }
    }
}
