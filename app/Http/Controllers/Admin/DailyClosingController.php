<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DailyClosing;
use App\Services\CashClosingService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Class DailyClosingController (Admin)
 * 
 * Controller ini menangani tugas Admin / Kepala Operasional Bank Mini dalam proses Daily Closing (Penutupan Kas Harian):
 * 1. Menampilkan daftar laporan closing yang diajukan oleh teller (status submitted, approved, discrepancy, rejected).
 * 2. Menginspeksi rincian rekapitulasi setoran, penarikan, saldo sistem vs fisik, serta pecahan uang tunai (denominasi).
 * 3. Menyetujui (Approve) closing sehingga saldo fisik resmi masuk ke akun brankas utama sekolah (Kas Bank / Brankas).
 * 4. Menolak (Reject) closing jika terdapat selisih fisik tanpa keterangan yang jelas, dengan menyertakan alasan koreksi.
 * 5. Mencetak Berita Acara Rekapitulasi Kas Harian berformat PDF/cetak fisik untuk arsip dokumen audit.
 */
class DailyClosingController extends Controller
{
    /**
     * Injeksi CashClosingService untuk menangani logika audit dan pergeseran jurnal brankas.
     */
    public function __construct(
        protected CashClosingService $cashClosingService
    ) {}

    /**
     * Menampilkan daftar seluruh pengajuan penutupan kas dari semua teller loket.
     * Catatan: Data berstatus 'draft' (yang masih berjalan dan belum disubmit oleh teller) sengaja difilter keluar.
     * 
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        // Query hanya closing yang sudah diajukan teller (submitted/approved/discrepancy/rejected)
        $query = DailyClosing::with(['teller', 'admin'])
            ->whereIn('status', ['submitted', 'approved', 'discrepancy', 'rejected']);

        // Filter opsional berdasarkan status dari dropdown UI
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Tampilkan 15 data per halaman secara terurut dari yang terbaru
        $closings = $query->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('admin.daily-closings.index', compact('closings'));
    }

    /**
     * Menampilkan detail lengkap lembar penutupan kas seorang teller pada tanggal tertentu.
     * Menampilkan perbandingan saldo awal, mutasi kredit (setoran), mutasi debit (penarikan),
     * total saldo akhir sistem, jumlah fisik hitungan teller, serta rincian seluruh mutasi transaksinya.
     * 
     * @param DailyClosing $dailyClosing
     * @return \Illuminate\View\View
     */
    public function show(DailyClosing $dailyClosing)
    {
        // Eager load data relasi teller loket dan admin verifikator
        $dailyClosing->load(['teller', 'admin']);

        // Ambil seluruh rincian transaksi mutasi yang diproses oleh teller tersebut pada hari terkait (data terbaru paling atas)
        $transactions = \App\Models\Transaction::with('saver')
            ->where('user_id', $dailyClosing->teller_id)
            ->whereDate('transaction_date', $dailyClosing->closing_date)
            ->orderBy('id', 'desc')
            ->get();

        return view('admin.daily-closings.show', compact('dailyClosing', 'transactions'));
    }

    /**
     * Tampilan cetak Berita Acara Rekapitulasi Kas Harian (Daily Closing Report).
     * Didesain ramah cetak browser (print-friendly) lengkap dengan tanda tangan Teller dan Admin verifikator.
     * 
     * @param DailyClosing $dailyClosing
     * @return \Illuminate\View\View
     */
    public function print(DailyClosing $dailyClosing)
    {
        $dailyClosing->load(['teller', 'admin']);

        // Ambil transaksi dengan urutan data terbaru berada di baris teratas (desc)
        $transactions = \App\Models\Transaction::with('saver')
            ->where('user_id', $dailyClosing->teller_id)
            ->whereDate('transaction_date', $dailyClosing->closing_date)
            ->orderBy('id', 'desc')
            ->get();

        return view('admin.daily-closings.print', compact('dailyClosing', 'transactions'));
    }

    /**
     * Menyetujui (Approve) laporan closing yang diajukan oleh teller.
     * Memanggil CashClosingService::approveClosing() untuk mengunci data,
     * mengubah status menjadi 'approved', dan mencatat admin verifikator.
     * 
     * @param DailyClosing $dailyClosing
     * @return \Illuminate\Http\RedirectResponse
     */
    public function approve(DailyClosing $dailyClosing)
    {
        try {
            $this->cashClosingService->approveClosing($dailyClosing, Auth::id());

            return back()->with('success', 'Laporan penutupan kas berhasil diverifikasi dan disetujui! Dana kas fisik telah dialihkan ke Brankas Utama Bank Mini.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Menolak (Reject) laporan closing teller apabila fisik uang tidak cocok dan belum ada penjelasan.
     * Memerlukan alasan penolakan agar teller yang bersangkutan dapat melakukan pengecekan ulang fisik uang.
     * 
     * @param Request $request
     * @param DailyClosing $dailyClosing
     * @return \Illuminate\Http\RedirectResponse
     */
    public function reject(Request $request, DailyClosing $dailyClosing)
    {
        // Validasi alasan penolakan
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan laporan closing wajib diisi agar teller mengetahui koreksi yang diperlukan.',
        ]);

        try {
            $this->cashClosingService->rejectClosing($dailyClosing, Auth::id(), $validated['rejection_reason']);

            return back()->with('success', 'Laporan penutupan kas berhasil ditolak. Catatan alasan penolakan telah diteruskan ke petugas teller.');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
