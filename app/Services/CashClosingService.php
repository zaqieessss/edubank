<?php

namespace App\Services;

use App\Models\DailyClosing;
use App\Models\Transaction;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * SERVICE TUTUP BUKU & REKONSILIASI KAS HARIAN (DAILY CLOSING) - EDUBANK
 * ============================================================================
 * Service ini menangani siklus audit harian bank mini sekolah:
 * 1. Pencatatan Modal Awal Kas Pagi (Opening Balance).
 * 2. Perhitungan Akumulasi Kas Sistem (Expected Cash) secara real-time.
 * 3. Rekonsiliasi Fisik Uang Kasir & Deteksi Selisih (Discrepancy).
 * 4. Pengajuan Laporan Tutup Kas ke Supervisor.
 * 5. Verifikasi & Persetujuan Pemindahan Uang ke Brankas Utama (Vault Transfer).
 * 6. Penolakan Laporan dengan Catatan Investigasi (Rejection Workflow).
 */
class CashClosingService
{
    /**
     * ========================================================================
     * METHOD: GET DAILY SUMMARY (REKAPITULASI KAS SISTEM HARI INI)
     * ========================================================================
     * Menghitung posisi saldo kas sistem untuk seorang teller pada tanggal tertentu.
     * Formula Matematika Keuangan:
     * Kas Sistem = Modal Awal Pagi + Total Setoran Masuk - Total Penarikan Keluar
     *
     * @param int $tellerId ID petugas teller
     * @param string|null $date Tanggal kalkulasi (default: hari ini)
     * @return array Data statistik keuangan harian lengkap
     */
    public function getDailySummary(int $tellerId, ?string $date = null): array
    {
        $targetDate = $date ?? now()->toDateString();

        // [1] MENGAMBIL MODAL AWAL (OPENING BALANCE):
        // Cek apakah teller sudah mencatat modal kas pagi untuk hari ini
        $todayClosing = DailyClosing::where('teller_id', $tellerId)
            ->whereDate('closing_date', $targetDate)
            ->first();

        if ($todayClosing) {
            $openingBalance = (int) $todayClosing->opening_balance;
            $hasSetOpening  = true;
        } else {
            // Jika belum diinput manual, ambil saldo akhir kemarin yang sudah approved oleh admin
            $previousClosing = DailyClosing::where('teller_id', $tellerId)
                ->where('closing_date', '<', $targetDate)
                ->where('status', 'approved')
                ->orderBy('closing_date', 'desc')
                ->first();

            $openingBalance = $previousClosing ? (int) $previousClosing->system_balance : 0;
            $hasSetOpening  = false;
        }

        // [2] TOTAL SETORAN TUNAI MASUK:
        // Menjumlahkan seluruh transaksi setor tunai yang diproses teller hari ini
        $totalDeposits = (int) Transaction::where('user_id', $tellerId)
            ->whereDate('transaction_date', $targetDate)
            ->where('transaction_type', 'deposit')
            ->sum('amount');

        // [3] TOTAL PENARIKAN TUNAI KELUAR:
        // Menjumlahkan seluruh penarikan uang yang diserahkan teller hari ini
        $totalWithdrawals = (int) Transaction::where('user_id', $tellerId)
            ->whereDate('transaction_date', $targetDate)
            ->where('transaction_type', 'withdrawal')
            ->sum('amount');

        // [4] KALKULASI SALDO BUKU KAS SISTEM:
        // Saldo yang seharusnya ada secara fisik di laci teller saat ini
        $systemBalance = $openingBalance + $totalDeposits - $totalWithdrawals;

        // [5] JUMLAH FREKUENSI TRANSAKSI (COUNT):
        $depositCount = Transaction::where('user_id', $tellerId)
            ->whereDate('transaction_date', $targetDate)
            ->where('transaction_type', 'deposit')
            ->count();

        $withdrawalCount = Transaction::where('user_id', $tellerId)
            ->whereDate('transaction_date', $targetDate)
            ->where('transaction_type', 'withdrawal')
            ->count();

        // [6] ANTREAN PENGAJUAN PENARIKAN H-1 HARI INI:
        // Menghitung dana yang perlu dipersiapkan untuk penarikan terjadwal
        $plannedWithdrawalsToday = (int) \App\Models\WithdrawalRequest::whereDate('pickup_date', $targetDate)
            ->where('status', 'approved')
            ->sum('amount');

        $plannedWithdrawalsCount = \App\Models\WithdrawalRequest::whereDate('pickup_date', $targetDate)
            ->where('status', 'approved')
            ->count();

        // Mengembalikan array ringkasan yang siap ditampilkan di form closing teller
        return [
            'date'                      => $targetDate,
            'opening_balance'           => $openingBalance,
            'has_set_opening'           => $hasSetOpening,
            'total_deposits'            => $totalDeposits,
            'total_withdrawals'         => $totalWithdrawals,
            'system_balance'            => $systemBalance,
            'deposit_count'             => $depositCount,
            'withdrawal_count'          => $withdrawalCount,
            'transaction_count'         => $depositCount + $withdrawalCount,
            'closing_cash'              => $systemBalance,
            'planned_withdrawals_today' => $plannedWithdrawalsToday,
            'planned_withdrawals_count' => $plannedWithdrawalsCount,
        ];
    }

    /**
     * ========================================================================
     * METHOD: SET OPENING BALANCE (INPUT MODAL AWAL KAS PAGI)
     * ========================================================================
     * Teller mencatat modal uang tunai pertama yang diserahkan supervisor di pagi hari.
     * Status baris data disimpan sebagai 'draft'.
     *
     * @param int $tellerId ID teller
     * @param int $openingBalance Nominal uang modal awal
     * @param string|null $date Tanggal operasional
     * @return DailyClosing
     * @throws Exception
     */
    public function setOpeningBalance(int $tellerId, int $openingBalance, ?string $date = null): DailyClosing
    {
        $targetDate = $date ?? now()->toDateString();

        // Cari atau inisialisasi record closing untuk hari ini
        $closing = DailyClosing::firstOrNew([
            'teller_id'    => $tellerId,
            'closing_date' => $targetDate,
        ]);

        // Jika buku kas hari ini sudah resmi ditutup/dikirim ke admin, modal awal terkunci
        if (in_array($closing->status, ['submitted', 'approved'], true)) {
            throw new Exception('Buku kas hari ini sudah diajukan/ditutup dan tidak dapat mengubah modal awal.');
        }

        // Hitung ulang akumulasi setoran dan penarikan yang sudah terjadi
        $totalDeposits = (int) Transaction::where('user_id', $tellerId)
            ->whereDate('transaction_date', $targetDate)
            ->where('transaction_type', 'deposit')
            ->sum('amount');

        $totalWithdrawals = (int) Transaction::where('user_id', $tellerId)
            ->whereDate('transaction_date', $targetDate)
            ->where('transaction_type', 'withdrawal')
            ->sum('amount');

        $systemBalance = $openingBalance + $totalDeposits - $totalWithdrawals;

        // Simpan nilai modal awal dan status awal 'draft' (belum ditutup)
        $closing->opening_balance   = $openingBalance;
        $closing->total_deposits    = $totalDeposits;
        $closing->total_withdrawals = $totalWithdrawals;
        $closing->system_balance    = $systemBalance;
        if (!$closing->exists) {
            $closing->status       = 'draft';
            $closing->vault_status = 'with_teller';
        }
        $closing->save();

        return $closing;
    }

    /**
     * ========================================================================
     * METHOD: SUBMIT CLOSING (PENGAJUAN TUTUP KAS OLEH TELLER)
     * ========================================================================
     * Dipanggil saat jam loket berakhir:
     * - Teller menginput total fisik uang tunai di laci (physicalCash).
     * - Sistem membandingkan: Selisih = Kas Fisik - Kas Sistem.
     * - Jika Selisih = 0, status menjadi 'submitted' (Seimbang).
     * - Jika Selisih != 0, status menjadi 'discrepancy' (Selisih lebih/kurang).
     * - Status 'draft' dihapus dan laporan dikirimkan ke antrean verifikasi Admin.
     *
     * @param int $tellerId
     * @param int $physicalCash
     * @param int|null $openingBalance
     * @param string|null $notes
     * @return DailyClosing
     */
    public function submitClosing(int $tellerId, int $physicalCash, ?int $openingBalance = null, ?string $notes = null): DailyClosing
    {
        $targetDate = now()->toDateString();

        // Perbarui modal awal jika ada input penyesuaian saat submit
        if ($openingBalance !== null) {
            $this->setOpeningBalance($tellerId, $openingBalance, $targetDate);
        }

        // Ambil kalkulasi rekapitulasi terkini
        $summary = $this->getDailySummary($tellerId, $targetDate);

        // [DETEKSI SELISIH KAS]: Bandingkan fisik laci dengan saldo buku komputer
        $difference = $physicalCash - $summary['system_balance'];
        $status     = ($difference === 0) ? 'submitted' : 'discrepancy';

        // Eksekusi pembaruan status dalam transaksi database
        return DB::transaction(function () use ($tellerId, $summary, $physicalCash, $difference, $status, $notes) {
            $closing = DailyClosing::where('teller_id', $tellerId)
                ->whereDate('closing_date', $summary['date'])
                ->first();

            $data = [
                'opening_balance'   => $summary['opening_balance'],
                'total_deposits'    => $summary['total_deposits'],
                'total_withdrawals' => $summary['total_withdrawals'],
                'system_balance'    => $summary['system_balance'],
                'physical_cash'     => $physicalCash,
                'difference'        => $difference,
                'status'            => $status, // 'submitted' (seimbang) atau 'discrepancy' (ada selisih)
                'vault_status'      => 'with_teller', // Uang masih di tangan teller, menunggu serah terima ke brankas
                'notes'             => $notes,
                'rejection_reason'  => null,
            ];

            if ($closing) {
                $closing->update($data);
            } else {
                $closing = DailyClosing::create(array_merge([
                    'teller_id'    => $tellerId,
                    'closing_date' => $summary['date'],
                ], $data));
            }

            return $closing;
        });
    }

    /**
     * ========================================================================
     * METHOD: APPROVE CLOSING (VERIFIKASI & TRANSFER KE BRANKAS OLEH ADMIN)
     * ========================================================================
     * Supervisor/Admin menerima fisik uang dari teller, memeriksa kesesuaian,
     * lalu menyetujui laporan:
     * - Status berubah menjadi 'approved'.
     * - Vault status berubah menjadi 'transferred_to_vault' (masuk ke brankas utama).
     *
     * @param DailyClosing $closing Laporan closing yang diverifikasi
     * @param int $adminId ID supervisor yang mengesahkan
     * @return DailyClosing
     * @throws Exception
     */
    public function approveClosing(DailyClosing $closing, int $adminId): DailyClosing
    {
        return DB::transaction(function () use ($closing, $adminId) {
            $physicalCash = $closing->physical_cash ?? $closing->system_balance;
            $difference   = $physicalCash - (int) $closing->system_balance;

            // Update status pengesahan serah terima brankas
            $closing->update([
                'admin_id'      => $adminId,
                'status'        => 'approved',
                'vault_status'  => 'transferred_to_vault', // Uang resmi diamankan di brankas
                'physical_cash' => $physicalCash,
                'difference'    => $difference,
            ]);

            return $closing;
        });
    }

    /**
     * ========================================================================
     * METHOD: REJECT CLOSING (PENOLAKAN LAPORAN CLOSING OLEH ADMIN)
     * ========================================================================
     * Jika terjadi selisih yang mencurigakan atau perhitungan fisik tidak cocok,
     * Admin menolak laporan dan menyertakan catatan penolakan (rejection_reason).
     * Teller diwajibkan menghitung ulang dan mengajukan closing revisi.
     *
     * @param DailyClosing $closing
     * @param int $adminId
     * @param string $reason Alasan penolakan dari admin
     * @return DailyClosing
     */
    public function rejectClosing(DailyClosing $closing, int $adminId, string $reason): DailyClosing
    {
        return DB::transaction(function () use ($closing, $adminId, $reason) {
            $closing->update([
                'admin_id'         => $adminId,
                'status'           => 'rejected',
                'rejection_reason' => $reason,
                'vault_status'     => 'with_teller', // Uang dikembalikan ke teller untuk rekonsiliasi ulang
            ]);

            return $closing;
        });
    }
}
