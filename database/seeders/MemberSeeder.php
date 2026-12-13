<?php

namespace Database\Seeders;

use App\Models\Member;
use App\Services\MemberService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Seeder khusus untuk inisialisasi master data Siswa (Members) Edubank.
 * Mendukung data sampel standar serta auto-import dari berkas data siswa riil (CSV) jika tersedia.
 */
class MemberSeeder extends Seeder
{
    /**
     * Menjalankan proses seeding data siswa.
     */
    public function run(): void
    {
        // 1. Data Siswa Sampel Inti (Sebagai fallback / data demonstrasi dasar)
        $sampleMembers = [
            [
                'student_id_number'   => '12001',
                'full_name'           => 'Ahmad Fajar Prasetyo',
                'grade_level'         => '10',
                'class_name'          => 'X RPL 1',
                'major'               => 'RPL',
                'cohort'              => '2026',
                'gender'              => 'male',
                'email'               => 'ahmad.fajar@siswa.edubank.test',
                'phone_number'        => '081234567891',
                'address'             => 'Bantul, D.I. Yogyakarta',
                'registration_status' => 'unregistered',
            ],
            [
                'student_id_number'   => '12002',
                'full_name'           => 'Siti Nur Aisyah',
                'grade_level'         => '10',
                'class_name'          => 'X AKL 1',
                'major'               => 'AKL',
                'cohort'              => '2026',
                'gender'              => 'female',
                'email'               => 'siti.aisyah@siswa.edubank.test',
                'phone_number'        => '081234567892',
                'address'             => 'Bantul, D.I. Yogyakarta',
                'registration_status' => 'unregistered',
            ],
            [
                'student_id_number'   => '12003',
                'full_name'           => 'Budi Santoso',
                'grade_level'         => '10',
                'class_name'          => 'X TKJ 2',
                'major'               => 'TKJ',
                'cohort'              => '2026',
                'gender'              => 'male',
                'email'               => 'budi.santoso@siswa.edubank.test',
                'phone_number'        => '081234567893',
                'address'             => 'Sleman, D.I. Yogyakarta',
                'registration_status' => 'unregistered',
            ],
            [
                'student_id_number'   => '12004',
                'full_name'           => 'Dewi Lestari',
                'grade_level'         => '10',
                'class_name'          => 'X MPLB 1',
                'major'               => 'MPLB',
                'cohort'              => '2026',
                'gender'              => 'female',
                'email'               => 'dewi.lestari@siswa.edubank.test',
                'phone_number'        => '081234567894',
                'address'             => 'Yogyakarta',
                'registration_status' => 'unregistered',
            ],
            [
                'student_id_number'   => '12005',
                'full_name'           => 'Rizky Pratama',
                'grade_level'         => '10',
                'class_name'          => 'X DKV 1',
                'major'               => 'DKV',
                'cohort'              => '2026',
                'gender'              => 'male',
                'email'               => 'rizky.pratama@siswa.edubank.test',
                'phone_number'        => '081234567895',
                'address'             => 'Bantul, D.I. Yogyakarta',
                'registration_status' => 'unregistered',
            ],
        ];

        foreach ($sampleMembers as $memberData) {
            Member::firstOrCreate(
                ['student_id_number' => $memberData['student_id_number']],
                $memberData
            );
        }

        // 2. Jika file data siswa riil (data_siswa_real.csv) ada dan data master masih sedikit (< 100 siswa),
        // otomatis lakukan import massal seluruh data siswa (1.700+ siswa).
        $realCsvPath = public_path('data_siswa_real.csv');
        if (file_exists($realCsvPath) && Member::count() < 100) {
            try {
                $memberService = app(MemberService::class);
                $result = $memberService->importFile($realCsvPath);
                Log::info("MemberSeeder: Berhasil mengimpor {$result['imported']} siswa riil dari CSV.");
            } catch (\Throwable $e) {
                Log::warning("MemberSeeder: Gagal mengimpor file CSV riil: " . $e->getMessage());
            }
        }
    }
}
