<?php

namespace App\Http\Controllers\Teller;

use App\Http\Controllers\Controller;
use App\Models\Saver;
use App\Models\Transaction;
use App\Services\TransactionService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ============================================================================
 * CONTROLLER TRANSAKSI LOKET TELLER - EDUBANK
 * ============================================================================
 * Controller ini bertugas melayani seluruh operasional loket teller harian:
 * 1. Menampilkan riwayat transaksi kasir
 * 2. Scanner QR Code nasabah & pencarian rekening / NIS
 * 3. Halaman formulir setor tunai & tarik tunai
 * 4. Eksekusi setoran tunai & pencetakan struk
 * 5. Eksekusi penarikan tunai & validasi PIN
 * 6. Mengirim permintaan otorisasi PIN real-time ke HP siswa (Push Radar)
 * 7. Polling status persetujuan PIN dari HP siswa
 */
class TransactionController extends Controller
{
    /**
     * Dependency Injection TransactionService untuk mengeksekusi core banking logic.
     */
    public function __construct(
        protected TransactionService $transactionService
    ) {}

    /**
     * ========================================================================
     * METHOD: INDEX (RIWAYAT TRANSAKSI LOKET)
     * ========================================================================
     * Menampilkan daftar transaksi terbaru yang diproses oleh teller, 
     * diurutkan dari yang paling baru, dengan paginasi 15 data per halaman.
     */
    public function index(Request $request)
    {
        // Ambil data transaksi beserta relasi data nasabah (saver) dan petugas (user)
        $transactions = Transaction::with(['saver', 'user'])
            ->orderBy('id', 'desc')
            ->paginate(15);

        return view('teller.transactions.index', compact('transactions'));
    }

    /**
     * ========================================================================
     * METHOD: SCANNER (PEMINDAI QR CODE KARTU SISWA)
     * ========================================================================
     * Menampilkan layar pemindai kamera webcam/USB untuk membaca QR Code
     * pada kartu tabungan digital siswa.
     */
    public function scanner()
    {
        return view('teller.transactions.scanner');
    }

    /**
     * ========================================================================
     * METHOD: SEARCH ACCOUNT (PENCARIAN REKENING / NIS)
     * ========================================================================
     * Menerima input nomor rekening atau NIS dari form pencarian manual
     * maupun hasil pembacaan pemindai QR Code scanner.
     */
    public function searchAccount(Request $request)
    {
        // Validasi input pencarian tidak boleh kosong
        $request->validate([
            'query' => ['required', 'string'],
        ]);

        $query = trim($request->input('query'));

        // Cari di database berdasarkan Nomor Rekening ATAU Nomor Induk Siswa (NIS)
        $saver = Saver::where('account_number', $query)
            ->orWhere('student_id_number', $query)
            ->first();

        // Jika data nasabah tidak ditemukan
        if (!$saver) {
            // Jika dipanggil via AJAX/Fetch API dari Scanner QR: return respons JSON 404
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => "Nasabah dengan nomor rekening/NIS '{$query}' tidak ditemukan.",
                ], 404);
            }
            // Jika pencarian biasa dari form web: kembali dengan pesan error
            return back()->with('error', "Nasabah dengan nomor rekening/NIS '{$query}' tidak ditemukan.");
        }

        // Jika berhasil ditemukan via AJAX: kembalikan data profil siswa lengkap untuk preview instan
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'id'                => $saver->id,
                    'account_number'    => $saver->account_number,
                    'student_id_number' => $saver->student_id_number,
                    'full_name'         => $saver->full_name,
                    'class_name'        => $saver->class_name,
                    'major'             => $saver->major,
                    'balance'           => $saver->balance,
                    'balance_formatted' => 'Rp ' . number_format($saver->balance, 0, ',', '.'),
                    'max_withdrawable'  => max(0, $saver->balance - 10000), // Saldo dipotong mengendap Rp 10.000
                    'action_url'        => route('teller.transactions.create', $saver),
                ],
            ]);
        }

        // Pengalihan standar browser langsung ke loket transaksi nasabah tersebut
        return redirect()->route('teller.transactions.create', $saver);
    }

    /**
     * ========================================================================
     * METHOD: CREATE (HALAMAN LOKET PELAYANAN SETOR & TARIK)
     * ========================================================================
     * Menampilkan antarmuka loket kasir bento untuk nasabah tertentu:
     * - Profil dan total saldo rekening nasabah
     * - Batas maksimal yang dapat ditarik (Saldo - Rp 10.000)
     * - 5 riwayat mutasi transaksi terakhir
     * - Cek apakah siswa memiliki permohonan penarikan H-1 yang disetujui hari ini
     */
    public function create(Request $request, Saver $saver)
    {
        // Hitung batas saldo yang bisa ditarik tunai
        $maxWithdrawable = max(0, $saver->balance - 10000);

        // Ambil 5 riwayat mutasi terakhir untuk buku mini kasir
        $recentTransactions = $saver->transactions()->take(5)->get();

        // Cek pengajuan penarikan dana H-1 yang sudah disetujui untuk hari ini
        $todayApprovedRequest = \App\Models\WithdrawalRequest::where('saver_id', $saver->id)
            ->whereDate('pickup_date', today())
            ->where('status', 'approved')
            ->first();

        // Ambil nominal yang sudah di-prefill jika datang dari rujukan pengajuan
        $prefilledAmount = $request->query('amount');

        return view('teller.transactions.create', compact('saver', 'maxWithdrawable', 'recentTransactions', 'todayApprovedRequest', 'prefilledAmount'));
    }

    /**
     * ========================================================================
     * METHOD: DEPOSIT (EKSEKUSI SETORAN TUNAI DI LOKET)
     * ========================================================================
     * Memvalidasi nominal uang, menambahkan saldo nasabah, mencatat mutasi,
     * dan mengarahkan ke struk transaksi.
     */
    public function deposit(Request $request, Saver $saver)
    {
        // [1] Validasi Form: Nominal wajib berupa angka dan minimal Rp 10.000
        $validated = $request->validate([
            'amount'      => ['required', 'integer', 'min:10000'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.min' => 'Nominal setoran minimal adalah Rp 10.000.',
        ]);

        try {
            // [2] Delegasikan eksekusi penambahan saldo & jurnal akuntansi ke TransactionService
            $transaction = $this->transactionService->deposit(
                saver: $saver,
                amount: (int) $validated['amount'],
                tellerId: Auth::id(),
                description: $validated['description'] ?? 'Setoran Tunai di Loket'
            );

            // [3] Berhasil: Langsung alihkan ke halaman cetak struk kasir
            return redirect()->route('teller.transactions.receipt', $transaction)
                ->with('success', 'Setoran tunai berhasil diproses! Saldo nasabah telah diperbarui.');
        } catch (Exception $e) {
            // Gagal: Kembali ke halaman loket dengan pesan error
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * ========================================================================
     * METHOD: WITHDRAW (EKSEKUSI PENARIKAN TUNAI DI LOKET)
     * ========================================================================
     * Memvalidasi otorisasi PIN (lewat token mobile atau 6 digit manual),
     * memotong saldo rekening, dan mengarahkan ke struk penarikan uang.
     */
    public function withdraw(Request $request, Saver $saver)
    {
        // Cek apakah teller menggunakan token persetujuan dari HP siswa
        $hasToken = !empty($request->input('authorization_token'));

        // Aturan validasi dasar
        $rules = [
            'amount'              => ['required', 'integer', 'min:10000'],
            'description'         => ['nullable', 'string', 'max:255'],
            'authorization_token' => ['nullable', 'string'],
        ];

        // Jika tidak ada token otorisasi dari HP, wajib menginput 6 digit PIN loket
        if (!$hasToken) {
            $rules['security_pin'] = ['required', 'digits:6'];
        }

        // Eksekusi validator dengan pesan error berbahasa Indonesia
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules, [
            'amount.min'            => 'Nominal penarikan minimal adalah Rp 10.000.',
            'security_pin.digits'   => 'PIN keamanan nasabah harus berupa 6 digit angka.',
            'security_pin.required' => 'PIN keamanan belum diisi atau belum diotorisasi via HP nasabah.',
        ]);

        // Jika validasi gagal: kembalikan input dan pesan error agar modal error muncul
        if ($validator->fails()) {
            return back()->withInput()->withErrors($validator)->with('error', $validator->errors()->first());
        }

        $validated = $validator->validated();

        try {
            // Panggil TransactionService untuk memverifikasi PIN, saldo mengendap, dan memotong saldo
            $transaction = $this->transactionService->withdraw(
                saver: $saver,
                amount: (int) $validated['amount'],
                pin: $validated['security_pin'] ?? null,
                tellerId: Auth::id(),
                description: $validated['description'] ?? 'Penarikan Tunai di Loket',
                authorizationToken: $validated['authorization_token'] ?? null
            );

            // Berhasil: Arahkan ke halaman struk kasir untuk dicetak dan diserahkan ke nasabah
            return redirect()->route('teller.transactions.receipt', $transaction)
                ->with('success', 'Penarikan tunai berhasil diproses! Silakan serahkan uang tunai dan struk kepada nasabah.');
        } catch (Exception $e) {
            // Gagal (misal PIN salah / saldo tidak cukup): Kembali ke loket dengan pesan error
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * ========================================================================
     * METHOD: REQUEST PIN (KIRIM PERMINTAAN PIN KE HP SISWA)
     * ========================================================================
     * Dipanggil oleh tombol "Minta PIN" di layar teller:
     * - Memvalidasi saldo maksimal
     * - Membuat record permintaan di tabel 'pin_authorization_requests'
     * - Menerbitkan token acak 40 karakter dengan masa berlaku 90 detik
     */
    public function requestPin(Request $request, Saver $saver)
    {
        $validated = $request->validate([
            'amount'      => ['required', 'integer', 'min:10000'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        // Validasi agar nominal yang diminta tidak melebihi saldo yang bisa ditarik
        $maxWithdrawable = max(0, $saver->balance - 10000);
        if ($validated['amount'] > $maxWithdrawable) {
            return response()->json([
                'success' => false,
                'message' => 'Nominal melebihi batas maksimal penarikan (Rp ' . number_format($maxWithdrawable, 0, ',', '.') . ').',
            ], 422);
        }

        // [1] Kadaluarsakan semua permintaan lama yang masih pending agar tidak bentrok
        \App\Models\PinAuthorizationRequest::where('saver_id', $saver->id)
            ->where('status', 'pending')
            ->update([
                'status'     => 'expired',
                'expires_at' => now(),
            ]);

        // [2] Buat token kriptografis acak 40 karakter
        $token = \Illuminate\Support\Str::random(40);
        
        // [3] Simpan permohonan baru dengan durasi kedaluwarsa 90 detik
        $authRequest = \App\Models\PinAuthorizationRequest::create([
            'saver_id'    => $saver->id,
            'teller_id'   => Auth::id(),
            'amount'      => $validated['amount'],
            'description' => $validated['description'] ?? 'Penarikan Tunai di Loket',
            'token'       => $token,
            'status'      => 'pending',
            'expires_at'  => now()->addSeconds(90),
        ]);

        // Kembalikan respons JSON ke browser teller untuk menyalakan radar countdown
        return response()->json([
            'success'    => true,
            'message'    => 'Permintaan PIN telah dikirimkan ke HP nasabah.',
            'request_id' => $authRequest->id,
            'token'      => $token,
            'expires_at' => $authRequest->expires_at->toIso8601String(),
        ]);
    }

    /**
     * ========================================================================
     * METHOD: CHECK PIN STATUS (POLLING REAL-TIME DARI LAYAR TELLER)
     * ========================================================================
     * Dipanggil oleh JavaScript setiap 1,5 detik untuk memantau status
     * apakah siswa di HP sudah memasukkan PIN (approved) atau menolak (rejected).
     */
    public function checkPinStatus(Saver $saver, $requestId)
    {
        // Cari permohonan otorisasi di database
        $authRequest = \App\Models\PinAuthorizationRequest::where('id', $requestId)
            ->where('saver_id', $saver->id)
            ->first();

        if (!$authRequest) {
            return response()->json(['success' => false, 'message' => 'Permintaan otorisasi tidak ditemukan.'], 404);
        }

        // Jika waktu 90 detik sudah habis dan status masih pending, ubah jadi 'expired'
        if ($authRequest->status === 'pending' && $authRequest->isExpired()) {
            $authRequest->update(['status' => 'expired']);
        }

        // Berikan status ke teller: 'pending', 'approved', 'rejected', atau 'expired'
        return response()->json([
            'success' => true,
            'status'  => $authRequest->status,
            'token'   => $authRequest->status === 'approved' ? $authRequest->token : null,
        ]);
    }

    /**
     * ========================================================================
     * METHOD: CANCEL PIN REQUEST (PEMBATALAN PERMINTAAN PIN OLEH TELLER)
     * ========================================================================
     * Jika teller menekan tombol "Batal" saat radar menunggu respons siswa.
     */
    public function cancelPinRequest(Saver $saver, $requestId)
    {
        $authRequest = \App\Models\PinAuthorizationRequest::where('id', $requestId)
            ->where('saver_id', $saver->id)
            ->first();

        if ($authRequest && $authRequest->status === 'pending') {
            $authRequest->update(['status' => 'rejected']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Permintaan PIN telah dibatalkan.',
        ]);
    }

    /**
     * ========================================================================
     * METHOD: RECEIPT (HALAMAN STRUK TRANSAKSI KASIR TERMAL)
     * ========================================================================
     * Menampilkan struk transaksi resmi untuk dicetak menggunakan printer termal
     * kasir (58mm/80mm) yang langsung memicu dialog cetak browser otomatis.
     */
    public function receipt(Transaction $transaction)
    {
        $transaction->load(['saver', 'user']);

        return view('teller.transactions.receipt', compact('transaction'));
    }
}
