<?php

namespace App\Http\Controllers\Teller;

use App\Http\Controllers\Controller;
use App\Models\DailyClosing;
use App\Services\CashClosingService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ============================================================================
 * CONTROLLER TUTUP BUKU HARIAN TELLER (DAILY REPORT) - EDUBANK
 * ============================================================================
 * Menangani rekonsiliasi kas harian loket oleh petugas teller:
 * 1. index()             : Menampilkan riwayat laporan kas yang sudah resmi ditutup.
 * 2. create()            : Form hitung uang fisik kasir, pecahan lembar uang, & rekapitulasi.
 * 3. setOpeningBalance() : Input modal awal kas pagi yang diterima dari supervisor.
 * 4. store()             : Menyimpan hasil closing fisik dan mengajukannya ke brankas admin.
 */
class DailyClosingController extends Controller
{
    public function __construct(
        protected CashClosingService $cashClosingService
    ) {}

    /**
     * ========================================================================
     * METHOD: INDEX (RIWAYAT TUTUP KAS TELLER)
     * ========================================================================
     * Menampilkan riwayat penutupan kas teller.
     * Hanya menampilkan data yang berstatus resmi:
     * - 'submitted'   : Menunggu verifikasi admin (seimbang)
     * - 'discrepancy' : Menunggu verifikasi admin (ada selisih lebih/kurang)
     * - 'approved'    : Sudah disetujui & uang fisik masuk brankas utama
     * - 'rejected'    : Ditolak admin dan perlu revisi
     * (Status 'draft' otomatis disembunyikan agar hari ini yang belum ditutup tidak muncul).
     */
    public function index()
    {
        $tellerId = Auth::id();
        $closings = DailyClosing::where('teller_id', $tellerId)
            ->whereIn('status', ['submitted', 'approved', 'discrepancy', 'rejected'])
            ->orderBy('id', 'desc')
            ->paginate(10);

        return view('teller.daily-closings.index', compact('closings'));
    }

    /**
     * ========================================================================
     * METHOD: PRINT (CETAK BERITA ACARA REKAPITULASI KAS HARIAN TELLER)
     * ========================================================================
     * Menampilkan dokumen cetak PDF / print-friendly rekonsiliasi kas harian
     * lengkap dengan tanda tangan teller dan rincian transaksi mutasi loket.
     */
    public function print(DailyClosing $dailyClosing)
    {
        // Pastikan teller hanya mencetak laporannya sendiri
        if ($dailyClosing->teller_id !== Auth::id()) {
            abort(403, 'Akses ditolak: Anda hanya dapat mencetak laporan kas milik Anda sendiri.');
        }

        $dailyClosing->load(['teller', 'admin']);

        // Ambil transaksi teller pada tanggal tersebut (terbaru di atas)
        $transactions = \App\Models\Transaction::with('saver')
            ->where('user_id', $dailyClosing->teller_id)
            ->whereDate('transaction_date', $dailyClosing->closing_date)
            ->orderBy('id', 'desc')
            ->get();

        return view('admin.daily-closings.print', compact('dailyClosing', 'transactions'));
    }

    /**
     * ========================================================================
     * METHOD: CREATE (FORMULIR REKONSILIASI KAS LOKET)
     * ========================================================================
     * Menampilkan formulir input uang fisik kasir:
     * - Mengambil ringkasan kalkulasi otomatis dari CashClosingService (Modal + Setor - Tarik)
     * - Memuat kalkulator rincian pecahan uang kertas (100rb, 50rb, 20rb, dst)
     * - Menampilkan status apakah kas hari ini sudah diajukan atau belum
     */
    public function create()
    {
        $tellerId = Auth::id();
        $summary  = $this->cashClosingService->getDailySummary($tellerId);

        // Periksa apakah teller sudah pernah mengajukan closing untuk tanggal hari ini
        $todayClosing = DailyClosing::where('teller_id', $tellerId)
            ->whereDate('closing_date', $summary['date'])
            ->first();

        return view('teller.daily-closings.create', compact('summary', 'todayClosing'));
    }

    /**
     * ========================================================================
     * METHOD: SET OPENING BALANCE (CATAT MODAL AWAL KAS PAGI)
     * ========================================================================
     * Teller mencatat modal uang tunai pertama yang diserahkan supervisor di pagi hari.
     */
    public function setOpeningBalance(Request $request)
    {
        $validated = $request->validate([
            'opening_balance' => ['required', 'integer', 'min:0'],
        ], [
            'opening_balance.required' => 'Nominal modal awal kas wajib diisi.',
            'opening_balance.min'      => 'Modal awal tidak boleh minus.',
        ]);

        try {
            $tellerId = Auth::id();
            $this->cashClosingService->setOpeningBalance($tellerId, (int) $validated['opening_balance']);

            return back()->with('success', 'Modal awal kas pagi sebesar Rp ' . number_format($validated['opening_balance'], 0, ',', '.') . ' berhasil dicatat.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * ========================================================================
     * METHOD: STORE (SIMPAN & AJUKAN TUTUP BUKU KAS)
     * ========================================================================
     * Teller menginput total fisik uang di laci:
     * - Sistem membandingkan fisik dengan sistem (mencatat selisih jika ada).
     * - Loket dikunci (middleware check.daily.closing aktif).
     * - Laporan diajukan ke antrean supervisor untuk verifikasi serah terima brankas.
     */
    public function store(Request $request)
    {
        // Validasi input fisik kas tidak boleh kosong atau negatif
        $validated = $request->validate([
            'opening_balance' => ['nullable', 'integer', 'min:0'],
            'physical_cash'   => ['required', 'integer', 'min:0'],
            'notes'           => ['nullable', 'string', 'max:500'],
        ], [
            'physical_cash.required' => 'Nominal uang fisik di laci kas wajib diisi.',
            'physical_cash.min'      => 'Nominal uang fisik tidak boleh minus.',
            'opening_balance.min'    => 'Modal awal tidak boleh minus.',
        ]);

        try {
            $tellerId       = Auth::id();
            $openingBalance = isset($validated['opening_balance']) ? (int) $validated['opening_balance'] : null;

            // Submit rekonsiliasi kas melalui CashClosingService
            $closing = $this->cashClosingService->submitClosing(
                tellerId: $tellerId,
                physicalCash: (int) $validated['physical_cash'],
                openingBalance: $openingBalance,
                notes: $validated['notes'] ?? null
            );

            // Jika hasil rekonsiliasi seimbang (tidak ada selisih uang sepeser pun)
            if ($closing->difference === 0) {
                return redirect()->route('teller.daily-closings.index')
                    ->with('success', 'Rekonsiliasi kas harian seimbang! Laporan telah diajukan ke Supervisor untuk verifikasi brankas.');
            } else {
                // Jika terdeteksi selisih lebih atau kurang uang fisik
                $diffText = number_format(abs($closing->difference), 0, ',', '.');
                $type     = $closing->difference > 0 ? 'LEBIH' : 'KURANG';
                return redirect()->route('teller.daily-closings.index')
                    ->with('warning', "Perhatian: Terdeteksi selisih uang fisik {$type} sebesar Rp {$diffText}! Laporan ditandai selisih dan menunggu investigasi supervisor.");
            }
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }
}
