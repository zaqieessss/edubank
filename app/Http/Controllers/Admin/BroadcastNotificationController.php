<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BroadcastNotification;
use App\Models\Saver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BroadcastNotificationController extends Controller
{
    /**
     * Menampilkan riwayat notifikasi broadcast yang telah dikirim ke seluruh nasabah.
     */
    public function index()
    {
        $notifications = BroadcastNotification::with('sender')
            ->orderBy('id', 'desc')
            ->paginate(10);

        $totalNotifications = BroadcastNotification::count();
        $totalSavers = Saver::where('status', 'active')->count();

        return view('admin.broadcast-notifications.index', compact('notifications', 'totalNotifications', 'totalSavers'));
    }

    /**
     * Menampilkan formulir pembuatan notifikasi broadcast baru.
     */
    public function create()
    {
        $activeSaversCount = Saver::where('status', 'active')->count();
        return view('admin.broadcast-notifications.create', compact('activeSaversCount'));
    }

    /**
     * Menyimpan dan menyebarkan notifikasi broadcast ke seluruh nasabah.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title'   => ['required', 'string', 'max:200'],
            'message' => ['required', 'string'],
            'type'    => ['required', 'string', 'in:info,announcement,warning,event'],
        ], [
            'title.required'   => 'Judul notifikasi wajib diisi.',
            'message.required' => 'Isi pesan pengumuman wajib diisi.',
            'type.required'    => 'Pilih kategori notifikasi.',
        ]);

        BroadcastNotification::create([
            'sender_id'   => Auth::id(),
            'title'       => $validated['title'],
            'message'     => $validated['message'],
            'type'        => $validated['type'],
            'target_role' => 'all_savers',
        ]);

        return redirect()->route('admin.broadcast-notifications.index')->with(
            'success',
            'Notifikasi broadcast berhasil dikirimkan ke seluruh nasabah siswa!'
        );
    }

    /**
     * Menghapus notifikasi broadcast dari sistem.
     */
    public function destroy(BroadcastNotification $broadcastNotification)
    {
        $broadcastNotification->delete();

        return redirect()->route('admin.broadcast-notifications.index')->with(
            'success',
            'Notifikasi broadcast berhasil dihapus.'
        );
    }
}
