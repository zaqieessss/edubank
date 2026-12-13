<?php

namespace App\Http\Controllers\Teller;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class BankStatusController extends Controller
{
    /**
     * Tampilkan formulir pengaturan status operasional bank teller.
     */
    public function index()
    {
        $bankStatus = Setting::get('bank_status', 'open');
        $bankStatusNote = Setting::get('bank_status_note', 'Loket kasir siap melayani transaksi setoran dan penarikan tabungan.');

        return view('teller.bank-status.index', compact('bankStatus', 'bankStatusNote'));
    }

    /**
     * Simpan perubahan status operasional bank teller.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'bank_status' => 'required|in:open,closed',
            'bank_status_note' => 'nullable|string|max:255',
        ]);

        Setting::set('bank_status', $validated['bank_status'], [
            'label' => 'Status Operasional Loket Bank',
            'type' => 'select',
            'group' => 'banking',
            'description' => 'Status buka/tutup layanan loket perbankan harian bagi nasabah.',
        ]);

        Setting::set('bank_status_note', $validated['bank_status_note'] ?? '', [
            'label' => 'Catatan Jam Operasional Bank',
            'type' => 'text',
            'group' => 'banking',
            'description' => 'Pesan pengumuman status loket yang tampil di dashboard nasabah.',
        ]);

        return redirect()->route('teller.bank-status.index')
            ->with('success', 'Status operasional loket bank berhasil diperbarui.');
    }
}
