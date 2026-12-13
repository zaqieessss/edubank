<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PinAuthorizationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * ============================================================================
 * API CONTROLLER OTORISASI PIN REAL-TIME MOBILE - EDUBANK (V1)
 * ============================================================================
 * Endpoint API yang diakses oleh aplikasi Android Flutter siswa:
 * 1. checkPending() : Mendeteksi apakah ada transaksi penarikan di loket yang menunggu PIN.
 * 2. verify()       : Siswa memasukkan 6 digit PIN di HP, server memverifikasi hash dan memberi status 'approved'.
 * 3. reject()       : Siswa menolak transaksi dari layar HP, status menjadi 'rejected'.
 */
class PinAuthorizationController extends Controller
{
    /**
     * ========================================================================
     * METHOD: CHECK PENDING (DETEKSI PERMINTAAN PIN YANG MENUNGGU)
     * ========================================================================
     * Dipanggil secara periodik oleh timer background aplikasi Flutter.
     * Jika teller di loket baru saja menekan tombol "Minta PIN", method ini
     * mengembalikan data rincian penarikan sehingga modal PIN muncul di HP siswa.
     */
    public function checkPending(Request $request)
    {
        // Ambil data user siswa yang sedang login via Bearer Token Sanctum
        $user  = Auth::user();
        $saver = $user->saver;

        if (!$saver) {
            return response()->json([
                'success' => false,
                'message' => 'Data rekening nasabah tidak ditemukan.',
            ], 404);
        }

        // [1] PEMBERSIHAN OTOMATIS (CLEANUP):
        // Tandai permohonan yang sudah melewati 90 detik sebagai 'expired'
        PinAuthorizationRequest::where('saver_id', $saver->id)
            ->where('status', 'pending')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        // [2] AMBIL PERMINTAAN TERBARU YANG MASIH AKTIF (BELUM EXPIRED):
        $pending = PinAuthorizationRequest::with('teller')
            ->where('saver_id', $saver->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->orderBy('id', 'desc')
            ->first();

        // Jika ada permohonan aktif, batalkan permohonan yang lebih tua
        if ($pending) {
            PinAuthorizationRequest::where('saver_id', $saver->id)
                ->where('status', 'pending')
                ->where('id', '<', $pending->id)
                ->update(['status' => 'expired']);
        }

        // Jika tidak ada permintaan penarikan yang menunggu
        if (!$pending) {
            return response()->json([
                'success'     => true,
                'has_pending' => false,
                'data'        => null,
            ]);
        }

        // Jika ada permintaan penarikan: kirimkan data ke HP siswa
        return response()->json([
            'success'     => true,
            'has_pending' => true,
            'data'        => [
                'id'                 => $pending->id,
                'amount'             => $pending->amount,
                'amount_formatted'   => 'Rp ' . number_format($pending->amount, 0, ',', '.'),
                'teller_name'        => $pending->teller?->name ?? 'Petugas Teller',
                'description'        => $pending->description ?? 'Penarikan Tunai di Loket',
                'expires_in_seconds' => max(0, (int) now()->diffInSeconds($pending->expires_at, false)),
                'created_at'         => $pending->created_at->toIso8601String(),
            ],
        ]);
    }

    /**
     * ========================================================================
     * METHOD: VERIFY (VERIFIKASI PIN NASABAH DARI HP)
     * ========================================================================
     * Dipanggil saat siswa mengetik 6 digit PIN di modal dialog aplikasi Android:
     * - Memvalidasi format 6 digit angka
     * - Mencocokkan input dengan hash Bcrypt di database menggunakan Hash::check()
     * - Jika valid, ubah status permintaan menjadi 'approved'
     */
    public function verify(Request $request, $id)
    {
        // Validasi PIN wajib ada dan tepat 6 digit angka
        $request->validate([
            'pin' => ['required', 'digits:6'],
        ], [
            'pin.required' => 'PIN keamanan wajib diisi.',
            'pin.digits'   => 'PIN harus berupa 6 digit angka.',
        ]);

        $user  = Auth::user();
        $saver = $user->saver;

        if (!$saver) {
            return response()->json([
                'success' => false,
                'message' => 'Data rekening nasabah tidak ditemukan.',
            ], 404);
        }

        // Cari permohonan otorisasi berdasarkan ID dan kepemilikan nasabah
        $authRequest = PinAuthorizationRequest::where('id', $id)
            ->where('saver_id', $saver->id)
            ->first();

        if (!$authRequest) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan otorisasi tidak ditemukan.',
            ], 404);
        }

        // Cek apakah permohonan sudah kadaluarsa (lebih dari 90 detik)
        if ($authRequest->status !== 'pending' || $authRequest->isExpired()) {
            if ($authRequest->status === 'pending') {
                $authRequest->update(['status' => 'expired']);
            }
            return response()->json([
                'success' => false,
                'message' => 'Permintaan otorisasi telah kedaluwarsa atau tidak aktif.',
            ], 422);
        }

        // [VERIFIKASI HASH PIN]: Mencocokkan PIN siswa dengan Bcrypt Hash di database
        if (!Hash::check($request->pin, $saver->security_pin)) {
            return response()->json([
                'success' => false,
                'message' => 'PIN keamanan yang Anda masukkan salah. Silakan coba lagi.',
            ], 422);
        }

        // [PERSETUJUAN / APPROVE]: Ubah status menjadi 'approved'
        // Layar teller yang sedang polling akan langsung mendeteksi status ini
        $authRequest->update([
            'status'          => 'approved',
            'pin_verified_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Otorisasi penarikan berhasil disetujui! Teller akan segera menyerahkan uang tunai.',
        ]);
    }

    /**
     * ========================================================================
     * METHOD: REJECT (PENOLAKAN PENARIKAN OLEH NASABAH DARI HP)
     * ========================================================================
     * Jika siswa merasa tidak sedang berada di depan loket atau tidak ingin menarik uang,
     * siswa menekan tombol "Tolak Transaksi" di aplikasi HP.
     */
    public function reject(Request $request, $id)
    {
        $user  = Auth::user();
        $saver = $user->saver;

        if (!$saver) {
            return response()->json(['success' => false, 'message' => 'Data nasabah tidak ditemukan.'], 404);
        }

        $authRequest = PinAuthorizationRequest::where('id', $id)
            ->where('saver_id', $saver->id)
            ->first();

        if (!$authRequest) {
            return response()->json(['success' => false, 'message' => 'Permintaan tidak ditemukan.'], 404);
        }

        // Ubah status menjadi 'rejected', loket teller akan membatalkan penarikan
        $authRequest->update([
            'status' => 'rejected',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan otorisasi penarikan telah ditolak.',
        ]);
    }
}
