<?php

namespace App\Services;

use App\Models\AccountingJournal;
use App\Models\Saver;
use App\Models\Transaction;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * ============================================================================
 * SERVICE TRANSAKSI UTAMA (CORE BANKING SERVICE) - EDUBANK
 * ============================================================================
 * Service ini menangani seluruh logika bisnis perbankan:
 * 1. Setor Tunai (Deposit)
 * 2. Tarik Tunai (Withdrawal)
 * 3. Validasi Batas Saldo Mengendap (Holding Balance Rp 10.000)
 * 4. Pembukuan Akuntansi Berpasangan (Double-Entry Bookkeeping: Kas vs Simpanan)
 * 5. Pencegahan Transaksi Ganda (Atomic Lock & Database Concurrency)
 * 6. Validasi Otorisasi PIN (Manual loket maupun Push Mobile)
 */
class TransactionService
{
    /**
     * Batas minimal saldo mengendap yang wajib tersisa di rekening nasabah.
     * Sesuai regulasi Bank Mini, saldo tidak boleh ditarik habis hingga Rp 0.
     */
    public const MINIMUM_HOLDING_BALANCE = 10000;

    /**
     * Batas nominal minimal untuk satu kali transaksi setor atau tarik tunai (Rp 10.000).
     */
    public const MINIMUM_TRANSACTION_AMOUNT = 10000;

    /**
     * Batas maksimal penarikan tunai harian langsung di loket tanpa pengajuan H-1 (Rp 1.000.000).
     * Jika melebihi batas ini, siswa wajib mengajukan permohonan H-1 lewat aplikasi mobile.
     */
    public const MAX_DAILY_UNPLANNED_WITHDRAWAL = 1000000;

    /**
     * ========================================================================
     * METHOD: PROSES SETORAN TUNAI DI LOKET TELLER
     * ========================================================================
     * Alur kerja:
     * 1. Validasi nominal minimal Rp 10.000.
     * 2. Kunci akun nasabah sementara (Atomic Lock 5 detik) untuk mencegah double-click.
     * 3. Masuk ke DB::transaction() dengan Pessimistic Locking (lockForUpdate).
     * 4. Tambahkan saldo nasabah (balance_after = balance_before + amount).
     * 5. Catat riwayat ke tabel 'transactions'.
     * 6. Buat 2 baris jurnal akuntansi otomatis (Debit 101 Kas, Kredit 201 Simpanan).
     *
     * @param Saver $saver Model nasabah yang melakukan setoran
     * @param int $amount Nominal uang tunai yang disetorkan
     * @param int $tellerId ID petugas teller yang melayani di loket
     * @param string|null $description Catatan atau keterangan transaksi
     * @return Transaction Model transaksi yang berhasil dibuat
     * @throws Exception
     */
    public function deposit(
        Saver $saver,
        int $amount,
        int $tellerId,
        ?string $description = null
    ): Transaction {
        // [1] VALIDASI NOMINAL MINIMAL: Memastikan nominal setor minimal Rp 10.000
        if ($amount < self::MINIMUM_TRANSACTION_AMOUNT) {
            throw new Exception('Nominal setoran tunai minimal adalah Rp ' . number_format(self::MINIMUM_TRANSACTION_AMOUNT, 0, ',', '.') . '.');
        }

        // [2] ATOMIC CACHE LOCK: Mengunci akses nasabah selama 5 detik
        // Tujuannya agar jika tombol ditekan 2 kali sangat cepat, request kedua ditolak
        $lock = Cache::lock("transaction:saver:{$saver->id}", 5);
        if (!$lock->get()) {
            throw new Exception('Transaksi untuk nasabah ini sedang diproses. Mohon tunggu beberapa detik untuk menghindari transaksi ganda.');
        }

        try {
            // [3] DATABASE TRANSACTION: Memastikan semua query berhasil atau di-rollback total jika ada kegagalan
            return DB::transaction(function () use ($saver, $amount, $tellerId, $description) {
                
                // [3a] PESSIMISTIC LOCKING: Mengunci baris data nasabah di MySQL (SELECT ... FOR UPDATE)
                // Mencegah perubahan saldo bersamaan (Race Condition)
                $lockedSaver = Saver::where('id', $saver->id)->lockForUpdate()->firstOrFail();

                // Hitung saldo sebelum dan sesudah transaksi
                $balanceBefore = $lockedSaver->balance;
                $balanceAfter  = $balanceBefore + $amount;

                // [3b] UPDATE SALDO NASABAH: Perbarui saldo rekening pada tabel 'savers'
                $lockedSaver->update(['balance' => $balanceAfter]);

                // [3c] UPDATE REKENING SISWA: Sinkronisasi ke tabel 'accounts' jika tersedia
                $account = \App\Models\Account::where('saver_id', $lockedSaver->id)->first();
                if ($account) {
                    $account->update(['balance' => $balanceAfter]);
                }

                // [3d] CATAT RIWAYAT TRANSAKSI: Buat record baru dengan kode unik 'TRX-YYYYMMDD-XXXX'
                $transactionCode = 'TRX-' . date('Ymd') . '-' . str_pad((string) (Transaction::count() + 1), 4, '0', STR_PAD_LEFT);
                $transaction = Transaction::create([
                    'transaction_code' => $transactionCode,
                    'saver_id'         => $lockedSaver->id,
                    'account_id'       => $account?->id,
                    'user_id'          => $tellerId,
                    'transaction_type' => 'deposit',
                    'amount'           => $amount,
                    'balance_before'   => $balanceBefore,
                    'balance_after'    => $balanceAfter,
                    'description'      => $description ?? 'Setoran Tunai di Loket Teller',
                    'transaction_date' => now(),
                ]);

                // [3e] JURNAL AKUNTANSI BERPASANGAN (DOUBLE-ENTRY BOOKKEEPING)
                // JURNAL 1: Posisi DEBIT pada Akun Kas Teller (Kode 101) -> Uang fisik teller bertambah
                AccountingJournal::create([
                    'transaction_id' => $transaction->id,
                    'account_code'   => '101',
                    'account_name'   => 'Cash at Teller',
                    'position'       => 'debit',
                    'amount'         => $amount,
                    'entry_date'     => now(),
                ]);

                // JURNAL 2: Posisi KREDIT pada Akun Simpanan Siswa (Kode 201) -> Kewajiban/utang bank ke siswa bertambah
                AccountingJournal::create([
                    'transaction_id' => $transaction->id,
                    'account_code'   => '201',
                    'account_name'   => 'Student Savings Liability',
                    'position'       => 'credit',
                    'amount'         => $amount,
                    'entry_date'     => now(),
                ]);

                // Mengembalikan objek transaksi yang sudah tuntas
                return $transaction;
            });
        } finally {
            // [4] RELEASE LOCK: Selalu buka kembali kunci cache setelah proses selesai
            $lock->release();
        }
    }

    /**
     * ========================================================================
     * METHOD: PROSES PENARIKAN TUNAI DI LOKET TELLER
     * ========================================================================
     * Alur kerja:
     * 1. Validasi nominal minimal Rp 10.000.
     * 2. Verifikasi otorisasi PIN:
     *    - Jalur A: Cek token persetujuan mobile HP nasabah (PinAuthorizationRequest status: approved)
     *    - Jalur B: Verifikasi 6 digit PIN manual nasabah menggunakan Hash::check()
     * 3. Validasi limit penarikan harian (Maksimal Rp 1.000.000 kecuali ada persetujuan H-1).
     * 4. Validasi saldo mengendap (Sisa saldo tidak boleh kurang dari Rp 10.000).
     * 5. Kurangi saldo nasabah (balance_after = balance_before - amount).
     * 6. Catat transaksi dan buat jurnal akuntansi (Debit 201 Simpanan, Kredit 101 Kas).
     *
     * @param Saver $saver Model nasabah
     * @param int $amount Nominal uang yang ditarik
     * @param string|null $pin PIN 6 digit manual loket (jika tanpa mobile push)
     * @param int $tellerId ID petugas teller yang melayani
     * @param string|null $description Keterangan transaksi
     * @param string|null $authorizationToken Token mobile dari HP siswa (jika disetujui lewat app)
     * @return Transaction Model transaksi penarikan
     * @throws Exception
     */
    public function withdraw(
        Saver $saver,
        int $amount,
        ?string $pin,
        int $tellerId,
        ?string $description = null,
        ?string $authorizationToken = null
    ): Transaction {
        // [1] VALIDASI NOMINAL MINIMAL: Penarikan minimal Rp 10.000
        if ($amount < self::MINIMUM_TRANSACTION_AMOUNT) {
            throw new Exception('Nominal penarikan tunai minimal adalah Rp ' . number_format(self::MINIMUM_TRANSACTION_AMOUNT, 0, ',', '.') . '.');
        }

        // [2] VERIFIKASI KEAMANAN OTORISASI PIN NASABAH
        $authRequest = null;
        if (!empty($authorizationToken)) {
            // JALUR 1: OTORISASI REAL-TIME VIA HP NASABAH
            // Cari data permintaan otorisasi yang bertoken sama, milik nasabah ini, dan statusnya sudah 'approved'
            $authRequest = \App\Models\PinAuthorizationRequest::where('token', $authorizationToken)
                ->where('saver_id', $saver->id)
                ->where('status', 'approved')
                ->first();

            if (!$authRequest) {
                throw new Exception('Otorisasi PIN mobile tidak valid atau belum disetujui.');
            }
            // Pastikan nominal yang diserahkan teller sama persis dengan yang disetujui siswa di HP
            if ($authRequest->amount != $amount) {
                throw new Exception('Nominal penarikan berbeda dengan nominal otorisasi mobile.');
            }
        } else {
            // JALUR 2: VERIFIKASI PIN MANUAL 6 DIGIT DI LOKET TELLER
            // PIN dicocokkan dengan hash Bcrypt di database menggunakan Hash::check()
            if (empty($pin) || !Hash::check($pin, $saver->security_pin)) {
                throw new Exception('PIN keamanan nasabah salah! Transaksi penarikan dibatalkan.');
            }
        }

        // [3] ATOMIC CACHE LOCK: Mengunci akun selama 5 detik untuk mencegah klik ganda
        $lock = Cache::lock("transaction:saver:{$saver->id}", 5);
        if (!$lock->get()) {
            throw new Exception('Transaksi untuk nasabah ini sedang diproses. Mohon tunggu beberapa detik untuk menghindari transaksi ganda.');
        }

        try {
            // [4] DATABASE TRANSACTION: Eksekusi perubahan data keuangan secara aman (ACID)
            return DB::transaction(function () use ($saver, $amount, $tellerId, $description, $authRequest) {
                
                // [4a] PESSIMISTIC LOCK: Kunci baris nasabah di MySQL agar saldo tidak diubah proses lain
                $lockedSaver = Saver::where('id', $saver->id)->lockForUpdate()->firstOrFail();
                $balanceBefore = $lockedSaver->balance;

                // [4b] ATURAN LIMIT PENARIKAN HARIAN (Maksimal Rp 1.000.000 per hari)
                // Hitung total akumulasi uang yang sudah ditarik nasabah hari ini
                $todayWithdrawn = (int) Transaction::where('saver_id', $lockedSaver->id)
                    ->whereDate('transaction_date', now()->toDateString())
                    ->where('transaction_type', 'withdrawal')
                    ->sum('amount');

                $approvedWithdrawalRequest = null;
                // Jika total penarikan melebihi Rp 1.000.000, periksa apakah ada permohonan H-1 yang sudah disetujui
                if (($todayWithdrawn + $amount) > self::MAX_DAILY_UNPLANNED_WITHDRAWAL) {
                    $approvedWithdrawalRequest = \App\Models\WithdrawalRequest::where('saver_id', $lockedSaver->id)
                        ->whereDate('pickup_date', now()->toDateString())
                        ->where('status', 'approved')
                        ->where('amount', '>=', $amount)
                        ->first();

                    // Jika tidak ada pengajuan H-1 resmi, tolak transaksi untuk menjaga likuiditas kas sekolah
                    if (!$approvedWithdrawalRequest) {
                        throw new Exception(
                            "Batas penarikan harian tanpa konfirmasi (maksimal Rp " . number_format(self::MAX_DAILY_UNPLANNED_WITHDRAWAL, 0, ',', '.') . ") terlampaui. " .
                            "Total penarikan hari ini: Rp " . number_format($todayWithdrawn, 0, ',', '.') . ". " .
                            "Untuk penarikan tunai di atas batas limit harian, nasabah diwajibkan mengajukan permohonan penarikan H-1 melalui aplikasi Edubank."
                        );
                    }
                }

                // [4c] ATURAN SALDO MENGENDAP (MINIMAL RP 10.000)
                // Rekening tabungan siswa tidak boleh ditarik habis hingga Rp 0
                if (($balanceBefore - $amount) < self::MINIMUM_HOLDING_BALANCE) {
                    $maxWithdrawable = max(0, $balanceBefore - self::MINIMUM_HOLDING_BALANCE);
                    throw new Exception(
                        "Penarikan ditolak! Saldo mengendap minimal adalah Rp " . number_format(self::MINIMUM_HOLDING_BALANCE, 0, ',', '.') .
                        ". Saldo saat ini: Rp " . number_format($balanceBefore, 0, ',', '.') .
                        ". Maksimal yang dapat ditarik: Rp " . number_format($maxWithdrawable, 0, ',', '.') . "."
                    );
                }

                // Hitung saldo akhir setelah penarikan
                $balanceAfter = $balanceBefore - $amount;

                // [4d] UPDATE SALDO PADA TABEL 'savers'
                $lockedSaver->update(['balance' => $balanceAfter]);

                // [4e] UPDATE SALDO PADA TABEL 'accounts'
                $account = \App\Models\Account::where('saver_id', $lockedSaver->id)->first();
                if ($account) {
                    $account->update(['balance' => $balanceAfter]);
                }

                // [4f] CATAT RIWAYAT TRANSAKSI PENARIKAN
                $transactionCode = 'TRX-' . date('Ymd') . '-' . str_pad((string) (Transaction::count() + 1), 4, '0', STR_PAD_LEFT);
                $transaction = Transaction::create([
                    'transaction_code' => $transactionCode,
                    'saver_id'         => $lockedSaver->id,
                    'account_id'       => $account?->id,
                    'user_id'          => $tellerId,
                    'transaction_type' => 'withdrawal',
                    'amount'           => $amount,
                    'balance_before'   => $balanceBefore,
                    'balance_after'    => $balanceAfter,
                    'description'      => $description ?? 'Penarikan Tunai di Loket Teller',
                    'transaction_date' => now(),
                ]);

                // [4g] SELESAIKAN STATUS TOKEN OTORISASI MOBILE (Agar tidak bisa dipakai ulang)
                if ($authRequest) {
                    $authRequest->update(['status' => 'completed']);
                }

                // [4h] SELESAIKAN STATUS PENGAJUAN PENARIKAN H-1
                if ($approvedWithdrawalRequest) {
                    $approvedWithdrawalRequest->update([
                        'status'         => 'completed',
                        'transaction_id' => $transaction->id,
                    ]);
                }

                // [4i] JURNAL AKUNTANSI BERPASANGAN (DOUBLE-ENTRY BOOKKEEPING)
                // JURNAL 1: Posisi DEBIT pada Akun Simpanan Siswa (Kode 201) -> Kewajiban/utang bank ke siswa berkurang
                AccountingJournal::create([
                    'transaction_id' => $transaction->id,
                    'account_code'   => '201',
                    'account_name'   => 'Student Savings Liability',
                    'position'       => 'debit',
                    'amount'         => $amount,
                    'entry_date'     => now(),
                ]);

                // JURNAL 2: Posisi KREDIT pada Akun Kas Teller (Kode 101) -> Uang fisik teller diserahkan ke nasabah
                AccountingJournal::create([
                    'transaction_id' => $transaction->id,
                    'account_code'   => '101',
                    'account_name'   => 'Cash at Teller',
                    'position'       => 'credit',
                    'amount'         => $amount,
                    'entry_date'     => now(),
                ]);

                // Mengembalikan objek transaksi penarikan
                return $transaction;
            });
        } finally {
            // [5] RELEASE LOCK: Buka kunci cache nasabah
            $lock->release();
        }
    }

    /**
     * ========================================================================
     * METHOD OPSIONAL: SETORAN TUNAI VIA MYSQL STORED PROCEDURE
     * ========================================================================
     * Menjalankan prosedur tersimpan 'sp_process_deposit' langsung pada database MySQL.
     */
    public function depositViaStoredProcedure(
        int $saverId,
        int $tellerId,
        int $amount,
        ?string $description = null
    ): int {
        DB::statement('CALL sp_process_deposit(?, ?, ?, ?, @out_trx_id)', [
            $saverId,
            $tellerId,
            $amount,
            $description ?? 'Setoran Tunai via Stored Procedure',
        ]);

        $result = DB::select('SELECT @out_trx_id as transaction_id');
        return (int) $result[0]->transaction_id;
    }

    /**
     * ========================================================================
     * METHOD OPSIONAL: PENARIKAN TUNAI VIA MYSQL STORED PROCEDURE
     * ========================================================================
     * Menjalankan prosedur tersimpan 'sp_process_withdrawal' langsung pada database MySQL.
     */
    public function withdrawViaStoredProcedure(
        int $saverId,
        int $tellerId,
        int $amount,
        string $pin,
        ?string $description = null
    ): int {
        $saver = Saver::findOrFail($saverId);

        if (!Hash::check($pin, $saver->security_pin)) {
            throw new Exception('PIN keamanan nasabah salah! Transaksi penarikan dibatalkan.');
        }

        DB::statement('CALL sp_process_withdrawal(?, ?, ?, ?, @out_trx_id)', [
            $saverId,
            $tellerId,
            $amount,
            $description ?? 'Penarikan Tunai via Stored Procedure',
        ]);

        $result = DB::select('SELECT @out_trx_id as transaction_id');
        return (int) $result[0]->transaction_id;
    }
}
