<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Class TransactionReportController (Admin)
 * 
 * Controller ini bertanggung jawab atas pelaporan dan audit transaksi perbankan di sisi Admin:
 * 1. Menampilkan rekapitulasi mutasi transaksi perbankan bulanan (Setoran, Penarikan, dan Arus Kas Bersih / Net Cashflow).
 * 2. Menyediakan filter multi-parameter (Bulan, Tahun, Jenis Transaksi, serta Pencarian Kata Kunci Nama/NIS/Nomor Rekening/Kode Transaksi).
 * 3. Menghitung ringkasan statistik keuangan (Total Transaksi, Total Nominal Masuk, Total Nominal Keluar, Net Arus Kas).
 * 4. Menampilkan rincian audit jurnal akuntansi pembukuan berpasangan (Double-Entry Bookkeeping) per transaksi.
 * 5. Mencetak Laporan Transaksi Bulanan resmi untuk arsip fisik tata usaha sekolah.
 */
class TransactionReportController extends Controller
{
    /**
     * Menampilkan halaman daftar rekapitulasi transaksi perbankan pada periode bulan dan tahun yang dipilih.
     * Dilengkapi kartu statistik ringkasan dan pagination data.
     * 
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        // Tetapkan default periode ke bulan dan tahun berjalan saat ini jika tidak ada filter
        $selectedMonth = $request->input('month', Carbon::now()->format('m'));
        $selectedYear = $request->input('year', Carbon::now()->format('Y'));
        $type = $request->input('type');
        $search = trim($request->input('search', ''));

        // 1. Query dasar mutasi transaksi pada periode tahun dan bulan yang dipilih
        // Eager load relasi saver, member, account, user (teller pemroses), dan journals (jurnal akuntansi)
        $query = Transaction::with(['saver.member', 'account', 'user', 'journals'])
            ->whereYear('transaction_date', $selectedYear)
            ->whereMonth('transaction_date', $selectedMonth);

        // Filter opsional berdasarkan jenis transaksi (deposit / withdrawal)
        if ($type && in_array($type, ['deposit', 'withdrawal'])) {
            $query->where('transaction_type', $type);
        }

        // Filter pencarian kata kunci (Kode Transaksi, Keterangan, atau Identitas Nasabah)
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_code', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('saver', function ($s) use ($search) {
                      $s->where('full_name', 'like', "%{$search}%")
                        ->orWhere('account_number', 'like', "%{$search}%")
                        ->orWhere('student_id_number', 'like', "%{$search}%");
                  });
            });
        }

        // 2. Clone query dasar untuk mengkalkulasi kartu statistik bulanan tanpa terpengaruh pagination
        $monthlyBaseQuery = Transaction::whereYear('transaction_date', $selectedYear)
            ->whereMonth('transaction_date', $selectedMonth);

        $totalTransactions = (clone $monthlyBaseQuery)->count();
        $totalDepositAmount = (int) (clone $monthlyBaseQuery)->where('transaction_type', 'deposit')->sum('amount');
        $totalWithdrawalAmount = (int) (clone $monthlyBaseQuery)->where('transaction_type', 'withdrawal')->sum('amount');
        
        // Net Cash Flow = Total Dana Masuk (Setoran) - Total Dana Keluar (Penarikan)
        $netCashFlow = $totalDepositAmount - $totalWithdrawalAmount;

        $depositCount = (clone $monthlyBaseQuery)->where('transaction_type', 'deposit')->count();
        $withdrawalCount = (clone $monthlyBaseQuery)->where('transaction_type', 'withdrawal')->count();

        // 3. Paginated list: 15 transaksi per halaman, diurutkan dari transaksi terbaru
        $transactions = $query->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        // Instance tanggal Carbon untuk label judul bulan bahasa Indonesia di view
        $periodDate = Carbon::createFromDate((int)$selectedYear, (int)$selectedMonth, 1);

        // Ambil daftar tahun unik yang memiliki transaksi (kompatibel lintas DB SQLite & MySQL)
        $availableYears = Transaction::select('transaction_date')
            ->whereNotNull('transaction_date')
            ->pluck('transaction_date')
            ->map(fn($date) => $date ? Carbon::parse($date)->year : null)
            ->filter()
            ->unique()
            ->values()
            ->sortDesc()
            ->toArray();

        if (empty($availableYears)) {
            $availableYears = [Carbon::now()->year];
        }

        return view('admin.transactions.index', compact(
            'transactions',
            'selectedMonth',
            'selectedYear',
            'periodDate',
            'totalTransactions',
            'totalDepositAmount',
            'totalWithdrawalAmount',
            'netCashFlow',
            'depositCount',
            'withdrawalCount',
            'availableYears'
        ));
    }

    /**
     * Menampilkan lembar audit detail satu transaksi perbankan.
     * Menyajikan informasi nasabah, saldo awal sebelum transaksi, nominal transaksi, saldo akhir,
     * petugas teller pemroses, serta rincian baris jurnal akuntansi debit & kredit yang terbentuk.
     * 
     * @param Transaction $transaction
     * @return \Illuminate\View\View
     */
    public function show(Transaction $transaction)
    {
        $transaction->load(['saver.member', 'account', 'user', 'journals']);

        return view('admin.transactions.show', compact('transaction'));
    }

    /**
     * Menampilkan dokumen cetak Laporan Rekapitulasi Mutasi Transaksi Bulanan.
     * Dirancang untuk mode cetak browser (print window) / cetak PDF dengan layout landscape dan tanda tangan pengesahan.
     * 
     * @param Request $request
     * @return \Illuminate\View\View
     */
    public function print(Request $request)
    {
        $selectedMonth = $request->input('month', Carbon::now()->format('m'));
        $selectedYear = $request->input('year', Carbon::now()->format('Y'));
        $type = $request->input('type');

        // Ambil seluruh data transaksi pada periode terpilih dengan urutan data terbaru di paling atas (desc)
        $query = Transaction::with(['saver.member', 'account', 'user'])
            ->whereYear('transaction_date', $selectedYear)
            ->whereMonth('transaction_date', $selectedMonth);

        if ($type && in_array($type, ['deposit', 'withdrawal'])) {
            $query->where('transaction_type', $type);
        }

        $transactions = $query->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        // Hitung total ringkasan untuk header laporan cetak
        $monthlyBaseQuery = Transaction::whereYear('transaction_date', $selectedYear)
            ->whereMonth('transaction_date', $selectedMonth);

        $totalTransactions = (clone $monthlyBaseQuery)->count();
        $totalDepositAmount = (int) (clone $monthlyBaseQuery)->where('transaction_type', 'deposit')->sum('amount');
        $totalWithdrawalAmount = (int) (clone $monthlyBaseQuery)->where('transaction_type', 'withdrawal')->sum('amount');
        $netCashFlow = $totalDepositAmount - $totalWithdrawalAmount;

        $periodDate = Carbon::createFromDate((int)$selectedYear, (int)$selectedMonth, 1);

        return view('admin.transactions.print', compact(
            'transactions',
            'selectedMonth',
            'selectedYear',
            'periodDate',
            'totalTransactions',
            'totalDepositAmount',
            'totalWithdrawalAmount',
            'netCashFlow',
            'type'
        ));
    }
}
