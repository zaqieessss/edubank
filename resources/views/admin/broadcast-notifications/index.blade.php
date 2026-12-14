@extends('layouts.app')

@section('title', 'Kirim Notifikasi Broadcast Nasabah')
@section('page_title', 'Notifikasi Broadcast')

@section('content')
<div class="w-full flex-1 flex flex-col justify-between gap-4 min-h-0">

    <!-- Top Bento Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 shrink-0">
        <!-- Card 1: Total Broadcast -->
        <div class="bg-white rounded-[24px] p-5 border border-slate-200/70 shadow-[0_4px_20px_-4px_rgba(15,23,42,0.03)] flex flex-col justify-between">
            <span class="text-xs font-semibold text-slate-400 tracking-wide">Total Notifikasi Terkirim</span>
            <div class="mt-2 flex items-baseline gap-2">
                <span class="text-2xl font-bold tracking-tight text-slate-900">{{ number_format($totalNotifications, 0, ',', '.') }}</span>
                <span class="text-xs text-slate-400 font-medium">Pesan</span>
            </div>
        </div>

        <!-- Card 2: Jangkauan Nasabah Aktif -->
        <div class="bg-white rounded-[24px] p-5 border border-slate-200/70 shadow-[0_4px_20px_-4px_rgba(15,23,42,0.03)] flex flex-col justify-between">
            <span class="text-xs font-semibold text-slate-400 tracking-wide">Jangkauan Target Nasabah</span>
            <div class="mt-2 flex items-baseline gap-2">
                <span class="text-2xl font-bold tracking-tight text-blue-600">{{ number_format($totalSavers, 0, ',', '.') }}</span>
                <span class="text-xs text-blue-600/80 font-medium">Nasabah Aktif</span>
            </div>
        </div>

        <!-- Card 3: Saluran Terhubung -->
        <div class="bg-white rounded-[24px] p-5 border border-slate-200/70 shadow-[0_4px_20px_-4px_rgba(15,23,42,0.03)] flex flex-col justify-between">
            <span class="text-xs font-semibold text-slate-400 tracking-wide">Saluran Penerima</span>
            <div class="mt-2 flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    Mobile .APK & Web iOS
                </span>
            </div>
        </div>
    </div>

    <!-- Main Table Bento Box -->
    <div class="bg-white rounded-[24px] p-5 md:p-6 border border-slate-200/70 shadow-[0_4px_25px_-5px_rgba(15,23,42,0.03)] flex-1 flex flex-col justify-between min-h-[420px]">
        
        <div class="flex-1 flex flex-col min-h-0">
            <!-- Action Toolbar -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100 shrink-0">
                <div>
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Riwayat Siaran Notifikasi Massal</h3>
                    <p class="text-[11px] text-slate-400 mt-0.5">Notifikasi yang dikirimkan admin otomatis tampil pada tombol lonceng aplikasi mobile & web nasabah.</p>
                </div>
                <a href="{{ route('admin.broadcast-notifications.create') }}" 
                   class="inline-flex items-center gap-2 px-4 py-2 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white rounded-xl text-xs font-bold transition-all shadow-md shadow-blue-600/20 shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Kirim Notifikasi Baru</span>
                </a>
            </div>

            @if(session('success'))
                <div class="mt-3 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center gap-2">
                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            <!-- Table -->
            <div class="flex-1 overflow-x-auto mt-3">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-100 text-[11px] font-semibold text-slate-400">
                            <th class="py-2.5 px-3 font-medium">Waktu Kirim</th>
                            <th class="py-2.5 px-3 font-medium">Kategori</th>
                            <th class="py-2.5 px-3 font-medium">Judul Pesan</th>
                            <th class="py-2.5 px-3 font-medium">Isi Pengumuman</th>
                            <th class="py-2.5 px-3 font-medium">Pengirim</th>
                            <th class="py-2.5 px-3 font-medium text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @forelse($notifications as $notif)
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                <td class="py-3 px-3 whitespace-nowrap">
                                    <div class="font-semibold text-slate-800">{{ $notif->created_at->translatedFormat('d M Y') }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">{{ $notif->created_at->format('H:i') }} WIB</div>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap">
                                    @if($notif->type === 'announcement')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                            Pengumuman
                                        </span>
                                    @elseif($notif->type === 'warning')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                            Penting
                                        </span>
                                    @elseif($notif->type === 'event')
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                            Kegiatan
                                        </span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Informasi
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-3 font-bold text-slate-900">
                                    {{ $notif->title }}
                                </td>
                                <td class="py-3 px-3 text-slate-600 max-w-md">
                                    <p class="line-clamp-2 leading-relaxed text-[11px]">{{ $notif->message }}</p>
                                </td>
                                <td class="py-3 px-3 whitespace-nowrap text-slate-500 text-[11px]">
                                    {{ $notif->sender->name ?? 'Administrator' }}
                                </td>
                                <td class="py-3 px-3 text-center whitespace-nowrap">
                                    <button type="button"
                                            data-action="{{ route('admin.broadcast-notifications.destroy', $notif->id) }}"
                                            data-title="{{ $notif->title }}"
                                            onclick="openDeleteNotifModal(this)"
                                            class="p-1.5 text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer"
                                            title="Hapus Notifikasi">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center text-slate-400">
                                    <div class="flex flex-col items-center justify-center gap-2">
                                        <svg class="w-8 h-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                                        <span class="text-xs">Belum ada notifikasi broadcast yang dikirim.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination -->
        <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500 shrink-0">
            <div>
                Menampilkan <span class="font-bold text-slate-800">{{ $notifications->firstItem() ?? 0 }}</span> - <span class="font-bold text-slate-800">{{ $notifications->lastItem() ?? 0 }}</span> dari <span class="font-bold text-slate-800">{{ $notifications->total() }}</span> notifikasi
            </div>
            <div>
                {{ $notifications->links() }}
            </div>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Hapus Notifikasi (Centered Backdrop Blur) -->
<div id="deleteNotifModal"
     class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
     onclick="if(event.target === this) closeDeleteNotifModal()">

    <div class="bg-white rounded-[24px] max-w-md w-full p-6 border border-slate-200/80 shadow-2xl space-y-4 relative">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </div>
                <h3 class="text-sm font-bold text-slate-800">Hapus Notifikasi Broadcast</h3>
            </div>
            <button type="button" onclick="closeDeleteNotifModal()" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center transition-colors font-bold text-sm cursor-pointer">
                &times;
            </button>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Apakah Anda yakin ingin menghapus notifikasi <strong class="text-slate-800" id="deleteNotifTitle">ini</strong>? Pesan yang sudah dihapus tidak akan tampil lagi pada daftar pengumuman nasabah.
        </p>

        <form id="deleteNotifForm" method="POST" action="" class="pt-2">
            @csrf
            @method('DELETE')
            <div class="flex items-center justify-end gap-2">
                <button type="button" onclick="closeDeleteNotifModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-xs font-semibold transition-all cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-semibold transition-all shadow-xs cursor-pointer">
                    Ya, Hapus Notifikasi
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function openDeleteNotifModal(btn) {
        const modal = document.getElementById('deleteNotifModal');
        const form = document.getElementById('deleteNotifForm');
        const titleEl = document.getElementById('deleteNotifTitle');

        if (form) form.action = btn.dataset.action || '';
        if (titleEl) titleEl.textContent = btn.dataset.title ? `"${btn.dataset.title}"` : 'ini';

        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }

    function closeDeleteNotifModal() {
        const modal = document.getElementById('deleteNotifModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeDeleteNotifModal();
        }
    });
</script>
@endpush
@endsection
