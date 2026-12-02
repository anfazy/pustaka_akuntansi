@extends('front.auth-layout')

@section('title', 'Ganti Kata Sandi — Perpustakaan Jurusan Akuntansi')

@section('content')
    <div class="glass-card w-full max-w-[390px] rounded-[28px] p-4 sm:p-5 shadow-2xl animate-rise">
        <!-- Back to Beranda Link -->
        <div class="flex items-center justify-between mb-3.5">
            <a href="{{ route('beranda') }}" class="inline-flex min-h-[44px] sm:min-h-[34px] items-center gap-1.5 text-[11.5px] font-semibold text-slate-500 hover:text-emerald-800 dark:hover:text-emerald-400 transition-colors">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span>Kembali ke Beranda</span>
            </a>

            <span class="inline-flex items-center gap-1.5 rounded-full liquid-badge-emerald px-2.5 py-0.5 text-[11px] font-semibold">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400"></span>
                Akun Saya
            </span>
        </div>

        <!-- Brand Header with Official HMJ Logo -->
        <div class="flex items-center gap-2.5">
            <div class="grid h-9 w-9 shrink-0 place-items-center rounded-[10px] bg-white p-0.5 shadow-sm shadow-emerald-950/15 border border-white/80 dark:border-white/20 overflow-hidden">
                <img src="{{ asset('images/logo-perpustakaan-akuntansi.jpg') }}" alt="Logo Perpustakaan Jurusan Akuntansi" class="h-full w-full object-contain">
            </div>
            <div>
                <span class="block text-[13.5px] font-bold leading-tight tracking-tight text-slate-900">Perpustakaan Jurusan Akuntansi</span>
                <span class="block text-[11px] text-emerald-800 dark:text-emerald-400 font-medium">Politeknik Negeri Semarang</span>
            </div>
        </div>

        <h1 class="mt-4 text-[20px] sm:text-[22px] font-bold tracking-tight text-slate-900">Ganti Kata Sandi</h1>

        <!-- Active Student Info Pill -->
        <div class="mt-3 rounded-[14px] bg-white/60 dark:bg-white/5 border border-white/80 dark:border-white/10 px-3 py-2.5">
            <p class="text-[12.5px] font-semibold text-slate-900 dark:text-white truncate">{{ $student->nama }}</p>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">NIM: <span class="font-mono font-semibold text-emerald-800 dark:text-emerald-400">{{ $student->nim_no_anggota }}</span> • {{ $student->kelas }}</p>
        </div>

        <!-- FLASH MESSAGES -->
        @if(session('error'))
            <div class="mt-4 flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50/90 p-3 text-xs font-medium text-rose-800">
                <svg class="h-4 w-4 shrink-0 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if(session('success'))
            <div class="mt-4 flex items-center gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50/90 p-3 text-xs font-medium text-emerald-800">
                <svg class="h-4 w-4 shrink-0 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <!-- CHANGE PASSWORD FORM -->
        <form action="{{ route('sandi.update') }}" method="POST" class="mt-4 space-y-3">
            @csrf

            <div>
                <label for="currentPasswordInput" class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1">Kata Sandi Saat Ini <span class="text-rose-500">*</span></label>
                <div class="glass-field relative flex items-center rounded-[12px] px-3 py-2.5 sm:py-2">
                    <input type="password" name="current_password" id="currentPasswordInput" required placeholder="Masukkan kata sandi saat ini" class="w-full bg-transparent pr-10 text-[13px] font-medium text-slate-800 outline-none placeholder:text-slate-400">
                    <button type="button" onclick="togglePasswordVisibility('currentPasswordInput', this)" aria-label="Tampilkan atau sembunyikan kata sandi saat ini" class="absolute right-0.5 grid h-11 w-11 sm:h-8 sm:w-8 place-items-center rounded-full text-slate-400 hover:text-emerald-700 active:scale-95 transition">
                        <svg class="eye-open h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg class="eye-closed hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
                @error('current_password') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="newPasswordInput" class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1">Kata Sandi Baru <span class="text-rose-500">*</span></label>
                <div class="glass-field relative flex items-center rounded-[12px] px-3 py-2.5 sm:py-2">
                    <input type="password" name="password" id="newPasswordInput" required minlength="8" placeholder="Minimal 8 karakter" class="w-full bg-transparent pr-10 text-[13px] font-medium text-slate-800 outline-none placeholder:text-slate-400">
                    <button type="button" onclick="togglePasswordVisibility('newPasswordInput', this)" aria-label="Tampilkan atau sembunyikan kata sandi baru" class="absolute right-0.5 grid h-11 w-11 sm:h-8 sm:w-8 place-items-center rounded-full text-slate-400 hover:text-emerald-700 active:scale-95 transition">
                        <svg class="eye-open h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg class="eye-closed hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
                @error('password') <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="confirmNewPasswordInput" class="block text-[11px] font-semibold text-slate-700 uppercase tracking-wider mb-1">Konfirmasi Kata Sandi Baru <span class="text-rose-500">*</span></label>
                <div class="glass-field relative flex items-center rounded-[12px] px-3 py-2.5 sm:py-2">
                    <input type="password" name="password_confirmation" id="confirmNewPasswordInput" required minlength="8" placeholder="Ulangi kata sandi baru" class="w-full bg-transparent pr-10 text-[13px] font-medium text-slate-800 outline-none placeholder:text-slate-400">
                    <button type="button" onclick="togglePasswordVisibility('confirmNewPasswordInput', this)" aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi baru" class="absolute right-0.5 grid h-11 w-11 sm:h-8 sm:w-8 place-items-center rounded-full text-slate-400 hover:text-emerald-700 active:scale-95 transition">
                        <svg class="eye-open h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg class="eye-closed hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
            </div>

            <div class="pt-1 space-y-2">
                <button type="submit" class="btn-emerald w-full min-h-[44px] rounded-full text-[13.5px] font-semibold">
                    Simpan Kata Sandi Baru
                </button>
                <a href="{{ route('beranda') }}" class="btn-glass flex min-h-[44px] sm:min-h-[40px] w-full items-center justify-center rounded-full text-[13px] font-semibold text-slate-600 dark:text-slate-300">
                    Batal
                </a>
            </div>
        </form>
    </div>
@endsection
