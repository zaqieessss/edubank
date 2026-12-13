@extends('layouts.app')

@section('title', 'Kirim Notifikasi Baru ke Nasabah')
@section('page_title', 'Buat Notifikasi Baru')

@section('content')
<div class="w-full flex-1 flex flex-col justify-between gap-4 min-h-0">

    <!-- Top Card Header -->
    <div class="bg-white rounded-[22px] px-5 py-3 border border-slate-200/70 shadow-[0_4px_20px_-4px_rgba(15,23,42,0.03)] shrink-0 flex items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.broadcast-notifications.index') }}" 
               class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors shrink-0"
               title="Kembali ke Daftar Notifikasi">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            </a>
            <div>
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Broadcast Nasabah</span>
                <h1 class="text-base font-extrabold text-slate-900 mt-0.5">
                    Kirim Notifikasi ke Semua Nasabah Siswa
                </h1>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <span class="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-bold border border-blue-200">
                Target: {{ number_format($activeSaversCount, 0, ',', '.') }} Nasabah Aktif
            </span>
        </div>
    </div>

    <!-- Bento Form Card -->
    <div class="bg-white rounded-[24px] p-6 border border-slate-200/70 shadow-[0_4px_25px_-5px_rgba(15,23,42,0.03)] flex-1 flex flex-col justify-between min-h-0">
        <form method="POST" action="{{ route('admin.broadcast-notifications.store') }}" class="flex-1 flex flex-col justify-between space-y-5">
            @csrf

            <div class="space-y-4 flex-1">
                <!-- Info Alert -->
                <div class="p-3.5 rounded-2xl bg-blue-50/80 border border-blue-200/70 text-blue-900 text-xs flex items-start gap-3">
                    <svg class="w-5 h-5 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <div>
                        <strong class="font-bold block">Pemberitahuan Massal Real-Time</strong>
                        Pesan yang Anda kirim akan langsung muncul di panel notifikasi aplikasi <strong>Mobile (.APK Android)</strong> dan <strong>Website Nasabah iOS</strong> pada tombol lonceng pojok kanan atas.
                    </div>
                </div>

                <!-- Kategori Notifikasi -->
                <div>
                    <label class="block text-xs font-bold text-slate-800 mb-1.5">
                        Kategori / Tipe Notifikasi <span class="text-rose-500">*</span>
                    </label>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-blue-400 bg-slate-50/50 cursor-pointer transition-all has-checked:border-blue-600 has-checked:bg-blue-50/40 has-checked:ring-2 has-checked:ring-blue-500/20">
                            <input type="radio" name="type" value="info" checked class="text-blue-600 focus:ring-blue-500">
                            <div>
                                <span class="block text-xs font-bold text-slate-800">Informasi</span>
                                <span class="block text-[10px] text-slate-400">Kabar berkala</span>
                            </div>
                        </label>
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-blue-400 bg-slate-50/50 cursor-pointer transition-all has-checked:border-blue-600 has-checked:bg-blue-50/40 has-checked:ring-2 has-checked:ring-blue-500/20">
                            <input type="radio" name="type" value="announcement" class="text-blue-600 focus:ring-blue-500">
                            <div>
                                <span class="block text-xs font-bold text-slate-800">Pengumuman</span>
                                <span class="block text-[10px] text-slate-400">Resmi sekolah</span>
                            </div>
                        </label>
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-rose-400 bg-slate-50/50 cursor-pointer transition-all has-checked:border-rose-600 has-checked:bg-rose-50/40 has-checked:ring-2 has-checked:ring-rose-500/20">
                            <input type="radio" name="type" value="warning" class="text-rose-600 focus:ring-rose-500">
                            <div>
                                <span class="block text-xs font-bold text-slate-800">Penting</span>
                                <span class="block text-[10px] text-slate-400">Harap dicermati</span>
                            </div>
                        </label>
                        <label class="flex items-center gap-2.5 p-3 rounded-xl border border-slate-200 hover:border-purple-400 bg-slate-50/50 cursor-pointer transition-all has-checked:border-purple-600 has-checked:bg-purple-50/40 has-checked:ring-2 has-checked:ring-purple-500/20">
                            <input type="radio" name="type" value="event" class="text-purple-600 focus:ring-purple-500">
                            <div>
                                <span class="block text-xs font-bold text-slate-800">Kegiatan</span>
                                <span class="block text-[10px] text-slate-400">Jadwal/Agenda</span>
                            </div>
                        </label>
                    </div>
                    @error('type')
                        <p class="text-xs text-rose-500 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Judul Notifikasi -->
                <div>
                    <label for="title" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Judul Notifikasi <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" 
                           id="title" 
                           name="title" 
                           value="{{ old('title') }}"
                           required 
                           maxlength="200"
                           placeholder="Contoh: Jam Layanan Loket Bank Selama Pekan Ujian"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs text-slate-800 focus:bg-white focus:outline-none focus:border-blue-600 focus:ring-3 focus:ring-blue-500/15 transition-all">
                    @error('title')
                        <p class="text-xs text-rose-500 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Isi Pesan Notifikasi -->
                <div>
                    <label for="message" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Isi Pesan Notifikasi Lengkap <span class="text-rose-500">*</span>
                    </label>
                    <textarea id="message" 
                              name="message" 
                              rows="5" 
                              required 
                              placeholder="Tuliskan isi pengumuman atau informasi lengkap yang ingin disampaikan kepada seluruh siswa nasabah..."
                              class="w-full bg-slate-50 border border-slate-200 rounded-xl p-3.5 text-xs text-slate-800 focus:bg-white focus:outline-none focus:border-blue-600 focus:ring-3 focus:ring-blue-500/15 transition-all leading-relaxed">{{ old('message') }}</textarea>
                    @error('message')
                        <p class="text-xs text-rose-500 font-medium mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Footer Buttons -->
            <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3 shrink-0">
                <a href="{{ route('admin.broadcast-notifications.index') }}" 
                   class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-xs font-bold transition-all">
                    Batal
                </a>
                <button type="submit" 
                        class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white rounded-xl text-xs font-bold transition-all shadow-md shadow-blue-600/25 flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    <span>Kirim Broadcast Sekarang</span>
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
