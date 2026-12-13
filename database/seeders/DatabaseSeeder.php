<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Class DatabaseSeeder
 * 
 * Seeder orkestrator utama sistem Edubank.
 * Memanggil seluruh seeder modular yang telah dipisahkan per modul:
 * 1. SettingSeeder : Konfigurasi baku sekolah dan operasional perbankan.
 * 2. AdminSeeder   : Akun administrator sistem.
 * 3. TellerSeeder  : Akun petugas loket kasir / teller.
 * 4. MemberSeeder  : Master data siswa (mendukung data sampel dan auto-import 1.700+ siswa).
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Menjalankan seluruh seeder aplikasi.
     */
    public function run(): void
    {
        $this->call([
            SettingSeeder::class,
            AdminSeeder::class,
            TellerSeeder::class,
            MemberSeeder::class,
        ]);
    }
}
