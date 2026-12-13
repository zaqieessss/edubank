@extends('layouts.app')

@section('title', 'Status Layanan Bank Operasional')
@section('page_title', 'Status Layanan Bank')

@section('content')
<div class="w-full flex-1 flex flex-col justify-start gap-4 min-h-0">

    <!-- Top Card Header -->
    <div class="bg-white rounded-[22px] px-6 py-4 border border-slate-200/70 shadow-[0_4px_20px_-4px_rgba(15,23,42,0.03)] shrink-0 flex items-center justify-between gap-3">
        <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-600 shadow-sm shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
            </div>
            <div>
                <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Operasional Kasir Teller</span>
                <h1 class="text-lg font-extrabold text-slate-900 mt-0.5">
                    Pengaturan Status Buka / Tutup Layanan Bank
                </h1>
            </div>
        </div>

        <div>
            @if($bankStatus === 'open')
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shadow-sm">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    Saat Ini: Buka
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-rose-50 text-rose-700 border border-rose-200 shadow-sm">
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    Saat Ini: Tutup
                </span>
            @endif
        </div>
    </div>


    <!-- Form Section -->
    <form method="POST" action="{{ route('teller.bank-status.update') }}" class="space-y-5">
        @csrf

        <div class="bg-white rounded-[24px] p-6 border border-slate-200/70 shadow-[0_4px_25px_-5px_rgba(15,23,42,0.03)] space-y-6">
            
            <!-- Description -->
            <div>
                <h3 class="text-sm font-bold text-slate-800">Pilih Status Operasional</h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Perubahan status ini akan seketika langsung tampil di halaman depan aplikasi <strong>Mobile (.apk)</strong> dan <strong>Website Nasabah iOS</strong> seluruh siswa.
                </p>
            </div>

            <!-- Radio Options -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <!-- Option BUKA -->
                <label class="relative flex items-start gap-4 p-5 rounded-2xl border-2 transition-all cursor-pointer {{ $bankStatus === 'open' ? 'border-emerald-500 bg-emerald-50/40 ring-2 ring-emerald-500/20' : 'border-slate-200 hover:border-slate-300 bg-slate-50/30' }}">
                    <input type="radio" name="bank_status" value="open" {{ $bankStatus === 'open' ? 'checked' : '' }} class="mt-1 text-emerald-600 focus:ring-emerald-500">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-bold text-slate-900">Loket Buka (Operasional Aktif)</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase tracking-wide bg-emerald-100 text-emerald-800">Aktif Melayani</span>
                        </div>
                        <p class="text-xs text-slate-500 leading-relaxed">
                            Loket kasir siap melayani setoran tunai, penarikan tabungan, cetak mutasi, dan pembukaan rekening baru.
                        </p>
                    </div>
                </label>

                <!-- Option TUTUP -->
                <label class="relative flex items-start gap-4 p-5 rounded-2xl border-2 transition-all cursor-pointer {{ $bankStatus === 'closed' ? 'border-rose-500 bg-rose-50/40 ring-2 ring-rose-500/20' : 'border-slate-200 hover:border-slate-300 bg-slate-50/30' }}">
                    <input type="radio" name="bank_status" value="closed" {{ $bankStatus === 'closed' ? 'checked' : '' }} class="mt-1 text-rose-600 focus:ring-rose-500">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-bold text-slate-900">Loket Tutup (Non-Operasional)</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-extrabold uppercase tracking-wide bg-rose-100 text-rose-800">Istirahat / Tutup</span>
                        </div>
                        <p class="text-xs text-slate-500 leading-relaxed">
                            Jam operasional kasir telah selesai, hari libur, atau teller sedang istirahat / rekonsiliasi harian.
                        </p>
                    </div>
                </label>
            </div>

            <!-- Notes Field -->
            <div class="space-y-2">
                <label for="bank_status_note" class="block text-xs font-bold text-slate-800">
                    Catatan Tambahan untuk Nasabah <span class="text-slate-400 font-normal">(Muncul pada banner nasabah)</span>
                </label>
                <input type="text" 
                       id="bank_status_note" 
                       name="bank_status_note" 
                       value="{{ old('bank_status_note', $bankStatusNote) }}" 
                       placeholder="Contoh: Jam operasional 08.00 - 14.00 WIB. Istirahat 12.00 - 13.00 WIB."
                       maxlength="255"
                       class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 text-sm text-slate-800 placeholder-slate-400 transition-all">
                @error('bank_status_note')
                    <p class="text-xs text-rose-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Live Preview -->
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Preview Banner Nasabah</span>
                    <span class="text-[10px] text-slate-400">Tampilan di HP Siswa</span>
                </div>
                <div class="p-3.5 rounded-xl border {{ $bankStatus === 'open' ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-900' : 'bg-rose-500/10 border-rose-500/30 text-rose-900' }} flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="w-2.5 h-2.5 rounded-full {{ $bankStatus === 'open' ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500' }}"></span>
                        <div>
                            <span class="text-xs font-extrabold block">
                                {{ $bankStatus === 'open' ? 'Loket Bank BUKA' : 'Loket Bank TUTUP' }}
                            </span>
                            <span class="text-[11px] opacity-80 block">
                                {{ $bankStatusNote ?: ($bankStatus === 'open' ? 'Siap melayani transaksi perbankan siswa' : 'Operasional loket saat ini sedang tutup') }}
                            </span>
                        </div>
                    </div>
                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $bankStatus === 'open' ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white' }}">
                        {{ $bankStatus === 'open' ? 'Live Online' : 'Offline' }}
                    </span>
                </div>
            </div>

            <!-- Submit Button -->
            <div class="pt-2 flex items-center justify-end">
                <button type="submit" 
                        class="px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-md shadow-indigo-600/20 hover:shadow-lg transition-all flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                    Simpan Perubahan Status Bank
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
