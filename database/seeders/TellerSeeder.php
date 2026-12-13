<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder khusus untuk inisialisasi akun Petugas Loket / Teller sistem Edubank.
 */
class TellerSeeder extends Seeder
{
    /**
     * Menjalankan proses seeding akun teller/kasir.
     */
    public function run(): void
    {
        $tellers = [
            [
                'name'              => 'Piket Teller 1',
                'email'             => 'teller@edubank.test',
                'password'          => Hash::make('Zaqialfiansyah379#'),
                'role'              => 'teller',
                'status'            => 'active',
                'email_verified_at' => now(),
            ],
            [
                'name'              => 'Teller Loket Utama',
                'email'             => 'teller@edubank.web.id',
                'password'          => Hash::make('Zaqialfiansyah379#'),
                'role'              => 'teller',
                'status'            => 'active',
                'email_verified_at' => now(),
            ],
        ];

        foreach ($tellers as $tellerData) {
            User::updateOrCreate(
                ['email' => $tellerData['email']],
                $tellerData
            );
        }
    }
}
