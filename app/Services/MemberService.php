<?php

namespace App\Services;

use App\Enums\Major;
use App\Models\Member;
use App\Models\Saver;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * Class MemberService
 * 
 * Service ini menangani logika bisnis inti terkait entitas Siswa/Anggota (Member):
 * 1. Penyediaan dan pembuatan template import CSV dan Excel (.xlsx).
 * 2. Parsing dan import data siswa massal dari file Excel/CSV beserta normalisasi kolom.
 * 3. Deduplikasi data siswa berdasarkan NIS dan Email.
 * 4. Kenaikan kelas massal (Mass Grade Promotion) dan penyesuaian status lulusan/alumni.
 */
class MemberService
{
    /**
     * Service pembantu untuk membaca dan menulis format spreadsheet (CSV / XLSX).
     */
    protected SpreadsheetService $spreadsheetService;

    /**
     * Konstruktor: Menginisialisasi dependensi SpreadsheetService.
     * 
     * @param SpreadsheetService|null $spreadsheetService
     */
    public function __construct(?SpreadsheetService $spreadsheetService = null)
    {
        $this->spreadsheetService = $spreadsheetService ?? new SpreadsheetService();
    }

    /**
     * Menyiapkan definisi struktur header kolom dan data sampel untuk template import siswa.
     * 
     * @return array [0 => $headers, 1 => $samples]
     */
    protected function getTemplateData(): array
    {
        // Definisi header kolom baku yang dikenali oleh sistem import
        $headers = [
            'student_id_number', // Nomor Induk Siswa (NIS)
            'full_name',         // Nama lengkap siswa
            'grade_level',       // Tingkat kelas (10, 11, 12)
            'class_name',        // Nama rombel kelas (misal: X RPL 1)
            'major',             // Singkatan program keahlian / jurusan (RPL, AKL, TKJ, dll.)
            'cohort',            // Angkatan masuk sekolah
            'gender',            // Jenis kelamin (male / female)
            'email',             // Email aktif siswa (digunakan untuk aktivasi akun)
            'phone_number',      // Nomor telepon / WhatsApp
            'address',           // Alamat tempat tinggal
        ];

        // Baris sampel sebagai panduan pengisian bagi pihak sekolah / operator
        $samples = [
            [
                '13001',
                'Muhammad Rizqi Pratama',
                '10',
                'X RPL 1',
                'RPL',
                date('Y'),
                'male',
                'm.rizqi@siswa.edubank.test',
                '081234567801',
                'Bantul, DIY',
            ],
            [
                '13002',
                'Anisa Rahmawati',
                '10',
                'X AKL 1',
                'AKL',
                date('Y'),
                'female',
                'anisa.r@siswa.edubank.test',
                '081234567802',
                'Sleman, DIY',
            ],
            [
                '13003',
                'Dimas Bagus Wicaksono',
                '10',
                'X TKJ 1',
                'TKJ',
                date('Y'),
                'male',
                'dimas.b@siswa.edubank.test',
                '081234567803',
                'Yogyakarta',
            ],
        ];

        return [$headers, $samples];
    }

    /**
     * Menghasilkan string template berformat CSV untuk diunduh oleh admin.
     * Dibuat secara in-memory menggunakan stream php://temp agar efisien terhadap memori RAM server.
     * 
     * @return string Konten mentah CSV
     */
    public function generateTemplateCsv(): string
    {
        [$headers, $samples] = $this->getTemplateData();

        // Buka stream sementara di RAM server
        $output = fopen('php://temp', 'r+');
        fputcsv($output, $headers);
        foreach ($samples as $row) {
            fputcsv($output, $row);
        }
        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        return $csvContent;
    }

    /**
     * Menghasilkan string binary berkas template Excel (.xlsx) resmi untuk import siswa.
     * 
     * @return string Konten binary XLSX
     */
    public function generateTemplateXlsx(): string
    {
        [$headers, $samples] = $this->getTemplateData();
        return $this->spreadsheetService->generateXlsx($headers, $samples);
    }

    /**
     * Memproses import data siswa massal dari berkas CSV atau Excel ke dalam tabel members.
     * Fitur ini mencakup:
     * 1. Parsing otomatis format CSV maupun Excel (.xlsx).
     * 2. Alias mapping untuk header kolom dalam bahasa Indonesia (misal: 'nis' -> 'student_id_number').
     * 3. Normalisasi data (jurusan, gender, tingkat kelas, angkatan).
     * 4. Validasi keberadaan data duplikat (NIS dan Email) agar tidak terjadi bentrok akun.
     * 5. Eksekusi database transaction untuk menjamin integritas data (ACID).
     *
     * @param string $filePath Path file fisik di server lokal
     * @return array Ringkasan hasil ['imported' => int, 'skipped' => int, 'errors' => array]
     * @throws Exception Jika berkas kosong atau struktur tidak sesuai
     */
    public function importFile(string $filePath): array
    {
        // 1. Ekstraksi baris data menggunakan SpreadsheetService
        $rows = $this->spreadsheetService->parse($filePath);

        if (empty($rows)) {
            throw new Exception('Berkas Excel / CSV kosong atau tidak ada data yang ditemukan.');
        }

        // Ambil baris pertama sebagai nama header kolom
        $rawHeader = array_shift($rows);
        if (empty($rawHeader)) {
            throw new Exception('Baris pertama (header kolom) kosong.');
        }

        // 2. Kamus Alias Kolom: Mendukung berbagai variasi penamaan kolom bahasa Indonesia & Inggris
        $aliasMap = [
            'student_id_number' => 'student_id_number',
            'nis'               => 'student_id_number',
            'nisn'              => 'student_id_number',
            'no_induk'          => 'student_id_number',
            'nomor_induk'       => 'student_id_number',

            'full_name'         => 'full_name',
            'nama'              => 'full_name',
            'nama_lengkap'      => 'full_name',
            'nama_siswa'        => 'full_name',
            'name'              => 'full_name',

            'grade_level'       => 'grade_level',
            'tingkat'           => 'grade_level',
            'tingkat_kelas'     => 'grade_level',
            'kelas_tingkat'     => 'grade_level',

            'class_name'        => 'class_name',
            'kelas'             => 'class_name',
            'rombel'            => 'class_name',
            'nama_kelas'        => 'class_name',

            'major'             => 'major',
            'jurusan'           => 'major',
            'program_keahlian'  => 'major',
            'kompetensi_keahlian'=> 'major',

            'cohort'            => 'cohort',
            'angkatan'          => 'cohort',
            'tahun_masuk'       => 'cohort',
            'tahun_ajaran'      => 'cohort',

            'gender'            => 'gender',
            'jenis_kelamin'     => 'gender',
            'jk'                => 'gender',

            'email'             => 'email',
            'surel'             => 'email',
            'e-mail'            => 'email',

            'phone_number'      => 'phone_number',
            'telepon'           => 'phone_number',
            'no_hp'             => 'phone_number',
            'no_telp'           => 'phone_number',
            'hp'                => 'phone_number',

            'address'           => 'address',
            'alamat'            => 'address',
        ];

        // Normalisasi nama header baris pertama
        $headerMap = [];
        foreach ($rawHeader as $idx => $colName) {
            $cleaned = strtolower(trim((string) preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $colName)));
            $cleaned = str_replace([' ', '-', '.'], '_', $cleaned);
            $canonical = $aliasMap[$cleaned] ?? $cleaned;
            $headerMap[$idx] = $canonical;
        }

        $imported = 0;
        $skipped  = 0;
        $errors   = [];
        $rowNumber = 1;

        // Ambil daftar jurusan yang valid dari Enum Major sekolah
        $validMajors = Major::values();

        // 3. Eksekusi database transaction untuk menjaga keutuhan data
        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                $rowNumber++;

                // Lewati baris yang benar-benar kosong
                if (empty(array_filter($row, fn($v) => trim((string)$v) !== ''))) {
                    continue;
                }

                // Petakan nilai kolom sesuai header yang telah dinormalisasi
                $data = [];
                foreach ($headerMap as $idx => $key) {
                    $data[$key] = isset($row[$idx]) ? trim((string)$row[$idx]) : null;
                }

                $nis = $data['student_id_number'] ?? null;
                $email = $data['email'] ?? null;
                $fullName = $data['full_name'] ?? null;

                // Normalisasi singkatan jurusan lama/alternatif ke standar sekolah
                $major = strtoupper($data['major'] ?? '');
                if ($major === 'AK') {
                    $major = 'AKL';
                }
                if ($major === 'MPLB') {
                    $major = 'MP';
                }
                if ($major === 'BDP') {
                    $major = 'BR';
                }

                // Normalisasi tingkat kelas (hanya menerima 10, 11, 12, atau alumni)
                $gradeLevel = (string) ($data['grade_level'] ?? '10');
                $gradeLevel = str_replace(['kelas', 'tingkat', ' '], '', strtolower($gradeLevel));
                if (!in_array($gradeLevel, ['10', '11', '12', 'alumni'], true)) {
                    $gradeLevel = '10';
                }

                $className = $data['class_name'] ?? ('X ' . $major . ' 1');

                // Normalisasi angkatan (cohort) sekolah
                $cohort = trim((string)($data['cohort'] ?? ''));
                if (empty($cohort) || in_array($cohort, ['2026', '2025', '2024'], true)) {
                    $cohort = match ($gradeLevel) {
                        '12' => '27',
                        '11' => '28',
                        default => '29',
                    };
                }
                
                // Normalisasi jenis kelamin
                $rawGender = strtolower($data['gender'] ?? 'male');
                $gender = (in_array($rawGender, ['female', 'perempuan', 'p', 'f'], true)) ? 'female' : 'male';
                
                $phone = $data['phone_number'] ?? null;
                $address = $data['address'] ?? null;

                // Validasi data wajib (mandatory fields)
                if (!$nis || !$fullName || !$email) {
                    $errors[] = "Baris #{$rowNumber}: NIS, Nama Lengkap, dan Email wajib diisi.";
                    $skipped++;
                    continue;
                }

                // Validasi kesesuaian jurusan dengan daftar resmi SMK
                if (!in_array($major, $validMajors)) {
                    $errors[] = "Baris #{$rowNumber}: Jurusan '{$major}' tidak valid. Pilihan resmi: " . implode(', ', $validMajors);
                    $skipped++;
                    continue;
                }

                // Deduplikasi: Cek apakah NIS atau Email sudah terdaftar sebelumnya di database
                $exists = Member::where('student_id_number', $nis)->orWhere('email', $email)->exists();
                if ($exists) {
                    $skipped++; // Abaikan jika sudah pernah diimport untuk mencegah duplikasi
                    continue;
                }

                // Buat record siswa baru dengan status belum terdaftar akun tabungan (unregistered)
                Member::create([
                    'student_id_number'   => $nis,
                    'full_name'           => $fullName,
                    'grade_level'         => $gradeLevel,
                    'class_name'          => $className,
                    'major'               => $major,
                    'cohort'              => $cohort,
                    'gender'              => $gender,
                    'email'               => $email,
                    'phone_number'        => $phone,
                    'address'             => $address,
                    'registration_status' => 'unregistered',
                ]);

                $imported++;
            }

            // Commit perubahan jika seluruh iterasi baris berhasil
            DB::commit();

            return [
                'imported' => $imported,
                'skipped'  => $skipped,
                'errors'   => $errors,
            ];
        } catch (Exception $e) {
            // Batalkan semua insert data jika terjadi fatal error
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Alias backward-compatible untuk fungsi importFile (mendukung pemanggilan lama importCsv).
     * 
     * @param string $filePath
     * @return array
     */
    public function importCsv(string $filePath): array
    {
        return $this->importFile($filePath);
    }

    /**
     * Fitur Kenaikan Kelas Massal (Mass Grade Promotion) SMKN 1 Bantul.
     * Mekanisme otomatisasi pada akhir tahun ajaran:
     * 1. Siswa Tingkat 12 -> Menjadi 'alumni' (Akun nasabah & login dinonaktifkan, data historis tetap aman).
     * 2. Siswa Tingkat 11 -> Naik ke Tingkat 12 (Nama rombel disesuaikan otomatis: XI -> XII).
     * 3. Siswa Tingkat 10 -> Naik ke Tingkat 11 (Nama rombel disesuaikan otomatis: X -> XI).
     * 4. Mendukung pengecualian (exclusion) untuk siswa yang tinggal kelas.
     *
     * @param array $excludedMemberIds Daftar ID siswa yang tidak naik kelas (tetap di tingkat saat ini)
     * @return array Ringkasan jumlah siswa yang naik kelas dan status alumni
     */
    public function promoteGrades(array $excludedMemberIds = []): array
    {
        return DB::transaction(function () use ($excludedMemberIds) {
            // Pastikan ID siswa yang dikecualikan bertipe integer
            $excludedMemberIds = array_filter(array_map('intval', $excludedMemberIds));

            // =========================================================================
            // 1. TINGKAT 12 -> ALUMNI
            // Siswa kelas 12 dinyatakan lulus dan dialihkan ke status alumni.
            // Akun nasabah (Saver) dan login user dinonaktifkan agar tidak bisa transaksi lagi di loket.
            // =========================================================================
            $twelfthQuery = Member::where('grade_level', '12');
            if (!empty($excludedMemberIds)) {
                $twelfthQuery->whereNotIn('id', $excludedMemberIds);
            }
            $twelfthMembers = $twelfthQuery->get();
            $twelfthCount = $twelfthMembers->count();
            $twelfthMemberIds = $twelfthMembers->pluck('id');

            // Update tingkat kelas di tabel members menjadi alumni
            Member::whereIn('id', $twelfthMemberIds)->update([
                'grade_level' => 'alumni',
            ]);

            // Ubah status saver nasabah menjadi inactive
            $savers = Saver::whereIn('member_id', $twelfthMemberIds)->get();
            foreach ($savers as $saver) {
                $saver->update([
                    'grade_level' => 'alumni',
                    'status'      => 'inactive',
                ]);

                // Nonaktifkan akses login user mobile/web alumni
                if ($saver->user) {
                    $saver->user->update(['status' => 'inactive']);
                }
            }

            // =========================================================================
            // 2. TINGKAT 11 -> TINGKAT 12
            // Siswa kelas 11 naik ke kelas 12. Rombel diubah contohnya: 'XI RPL 1' -> 'XII RPL 1'.
            // =========================================================================
            $eleventhQuery = Member::where('grade_level', '11');
            if (!empty($excludedMemberIds)) {
                $eleventhQuery->whereNotIn('id', $excludedMemberIds);
            }
            $eleventhMembers = $eleventhQuery->get();
            $eleventhCount = $eleventhMembers->count();
            foreach ($eleventhMembers as $m) {
                $newClassName = preg_replace('/^XI\b/i', 'XII', $m->class_name);
                $m->update([
                    'grade_level' => '12',
                    'class_name'  => $newClassName,
                ]);

                // Sinkronisasi data di profil nasabah (saver) jika sudah terdaftar
                if ($m->saver) {
                    $m->saver->update([
                        'grade_level' => '12',
                        'class_name'  => $newClassName,
                    ]);
                }
            }

            // =========================================================================
            // 3. TINGKAT 10 -> TINGKAT 11
            // Siswa kelas 10 naik ke kelas 11. Rombel diubah contohnya: 'X RPL 1' -> 'XI RPL 1'.
            // =========================================================================
            $tenthQuery = Member::where('grade_level', '10');
            if (!empty($excludedMemberIds)) {
                $tenthQuery->whereNotIn('id', $excludedMemberIds);
            }
            $tenthMembers = $tenthQuery->get();
            $tenthCount = $tenthMembers->count();
            foreach ($tenthMembers as $m) {
                $newClassName = preg_replace('/^X\b/i', 'XI', $m->class_name);
                $m->update([
                    'grade_level' => '11',
                    'class_name'  => $newClassName,
                ]);

                // Sinkronisasi data di profil nasabah (saver) jika sudah terdaftar
                if ($m->saver) {
                    $m->saver->update([
                        'grade_level' => '11',
                        'class_name'  => $newClassName,
                    ]);
                }
            }

            // Kembalikan ringkasan statistik kenaikan kelas untuk pesan flash notifikasi
            return [
                'promoted_to_alumni' => $twelfthCount,
                'promoted_to_12'     => $eleventhCount,
                'promoted_to_11'     => $tenthCount,
                'total_affected'     => $twelfthCount + $eleventhCount + $tenthCount,
                'excluded_count'     => count($excludedMemberIds),
            ];
        });
    }
}
