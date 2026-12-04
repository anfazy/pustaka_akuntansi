@extends('front.layout')

@section('title', 'Pinjaman Saya — Perpustakaan Jurusan Akuntansi')

@section('content')
    @php
        $totalActiveCount = $siapDiambil->count() + $sedangDipinjam->count();
    @endphp

    <!-- APPLE TYPOGRAPHY HEADER & QUOTA SUMMARY -->
    <header class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-[21px] sm:text-[24px] font-bold tracking-tight text-slate-900 leading-tight">
                Pinjaman Saya
            </h1>
            <p class="mt-0.5 text-[12.5px] text-slate-600 dark:text-slate-300">
                Pantau booking, masa pinjam, perpanjangan, dan denda aktif Anda.
            </p>
        </div>

        <div class="inline-flex items-center gap-2 rounded-full glass-card px-3 py-1 text-[11.5px] font-semibold tabular-nums shadow-xs">
            <span class="h-1.5 w-1.5 rounded-full {{ $totalActiveCount >= 2 ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
            <span class="text-slate-700 dark:text-slate-200">Kuota aktif {{ $totalActiveCount }} dari 2 buku</span>
        </div>
    </header>

    <!-- INSTANT 0ms SEGMENTED CONTROL WITH GLIDING LIQUID GLASS THUMB -->
    <div id="pinjamanTabTrack" class="segment-track w-full sm:w-fit max-w-full flex flex-nowrap rounded-full p-1 mb-5 overflow-x-auto no-scrollbar">
        <button type="button"
                onclick="switchPinjamanTab('siap', this)"
                data-pinjaman-tab="siap"
                class="{{ $activeTab === 'siap' ? 'is-active text-emerald-800 dark:text-emerald-300' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }} shrink-0 inline-flex min-h-[44px] sm:min-h-[34px] items-center justify-center px-3.5 sm:px-4 text-[11.5px] sm:text-xs font-semibold rounded-full transition-colors whitespace-nowrap tabular-nums">
            Siap Diambil &middot; {{ $siapDiambil->count() }}
        </button>
        <button type="button"
                onclick="switchPinjamanTab('dipinjam', this)"
                data-pinjaman-tab="dipinjam"
                class="{{ $activeTab === 'dipinjam' ? 'is-active text-emerald-800 dark:text-emerald-300' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }} shrink-0 inline-flex min-h-[44px] sm:min-h-[34px] items-center justify-center px-3.5 sm:px-4 text-[11.5px] sm:text-xs font-semibold rounded-full transition-colors whitespace-nowrap tabular-nums">
            Sedang Dipinjam &middot; {{ $sedangDipinjam->count() }}
        </button>
        <button type="button"
                onclick="switchPinjamanTab('denda', this)"
                data-pinjaman-tab="denda"
                class="{{ $activeTab === 'denda' ? 'is-active text-emerald-800 dark:text-emerald-300' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }} shrink-0 inline-flex min-h-[44px] sm:min-h-[34px] items-center justify-center px-3.5 sm:px-4 text-[11.5px] sm:text-xs font-semibold rounded-full transition-colors whitespace-nowrap tabular-nums">
            Terlambat &amp; Denda &middot; {{ $terlambat->count() }}
        </button>
        <button type="button"
                onclick="switchPinjamanTab('riwayat', this)"
                data-pinjaman-tab="riwayat"
                class="{{ $activeTab === 'riwayat' ? 'is-active text-emerald-800 dark:text-emerald-300' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }} shrink-0 inline-flex min-h-[44px] sm:min-h-[34px] items-center justify-center px-3.5 sm:px-4 text-[11.5px] sm:text-xs font-semibold rounded-full transition-colors whitespace-nowrap tabular-nums">
            Riwayat &middot; {{ $historyTotal }}
        </button>
    </div>

    <div class="lg-shelf-stage relative">
    <!-- ================================================================
         TAB 1: SIAP DIAMBIL
         ================================================================ -->
    <div data-pinjaman-panel="siap" class="shelf-panel space-y-3.5 {{ $activeTab === 'siap' ? 'is-active block' : 'hidden' }}">
        @forelse($siapDiambil as $loan)
            @php
                $coverUrl = $loan->book?->cover_url;
                $artIndex = abs(crc32($loan->book?->judul ?? 'buku')) % 6;
                $deadline = $loan->booking_expires_at
                    ? $loan->booking_expires_at->locale('id')->translatedFormat('d M Y, H:i') . ' WIB'
                    : 'maks. 1×24 jam';
            @endphp
            <article class="glass-card rounded-[24px] p-4 flex flex-col sm:flex-row sm:items-center gap-4">
                <!-- Book Cover (Concentric 24px - 16px pad = 8px) -->
                <div class="relative aspect-[5/7] w-12 sm:w-14 shrink-0 overflow-hidden rounded-[8px] book-shadow">
                    @if($coverUrl)
                        <img src="{{ $coverUrl }}" alt="{{ $loan->book?->judul }}" class="h-full w-full object-cover">
                    @else
                        <div class="cover-art-{{ $artIndex }} h-full w-full p-1.5 flex flex-col justify-end">
                            <span class="font-serif text-[6.5px] font-bold leading-tight line-clamp-3">{{ $loan->book?->judul }}</span>
                        </div>
                    @endif
                </div>

                <!-- Booking Details -->
                <div class="flex-1 min-w-0 space-y-0.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="liquid-badge-emerald inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-600 dark:bg-emerald-400"></span>
                            Siap Diambil
                        </span>
                        <span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Kode Booking</span>
                    </div>

                    <h2 class="text-[18px] sm:text-[20px] font-bold tracking-tight text-slate-900 tabular-nums leading-tight">
                        {{ $loan->booking_code }}
                    </h2>

                    <p class="text-[13.5px] font-semibold text-slate-800 dark:text-slate-100 leading-snug">
                        {{ $loan->book?->judul }}
                    </p>

                    <p class="text-[12px] text-slate-500 dark:text-slate-400 tabular-nums">
                        Ambil di perpustakaan sebelum <strong class="font-semibold text-slate-800 dark:text-slate-200">{{ $deadline }}</strong>
                    </p>
                </div>

                <!-- Action -->
                <div class="shrink-0 sm:pl-4 sm:border-l sm:border-slate-200/60 dark:sm:border-white/10">
                    <form action="{{ route('pinjaman.batal', $loan->id) }}" method="POST" onsubmit="return confirm('Batalkan pesanan booking ini?')">
                        @csrf
                        <button type="submit" class="btn-glass inline-flex min-h-[44px] sm:min-h-[34px] w-full sm:w-auto items-center justify-center rounded-full px-4 sm:px-3.5 text-xs font-semibold text-rose-600 dark:text-rose-400 hover:border-rose-300">
                            Batalkan Booking
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="glass-card my-4 flex flex-col items-center justify-center rounded-[20px] p-7 text-center">
                <div class="grid h-11 w-11 place-items-center rounded-full bg-slate-100 dark:bg-white/10 text-slate-400 mb-3">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 010 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 010-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375z" /></svg>
                </div>
                <h2 class="text-[15px] font-bold text-slate-900">Belum ada booking aktif</h2>
                <p class="text-[12.5px] text-slate-500 mt-1 max-w-sm">Pilih buku di katalog untuk memesan sebelum datang ke perpustakaan.</p>
                <a href="{{ route('katalog') }}" class="btn-emerald mt-3.5 inline-flex min-h-[44px] sm:min-h-[36px] items-center rounded-full px-5 sm:px-4 text-xs font-semibold">
                    Jelajahi Katalog
                </a>
            </div>
        @endforelse
    </div>

    <!-- ================================================================
         TAB 2: SEDANG DIPINJAM
         ================================================================ -->
    <div data-pinjaman-panel="dipinjam" class="shelf-panel space-y-3.5 {{ $activeTab === 'dipinjam' ? 'is-active block' : 'hidden' }}">
        @forelse($sedangDipinjam as $loan)
            @php
                $coverUrl = $loan->book?->cover_url;
                $artIndex = abs(crc32($loan->book?->judul ?? 'buku')) % 6;
                $today = today();
                $due = $loan->jatuh_tempo ? $loan->jatuh_tempo->copy()->startOfDay() : null;
                $isOverdue = $loan->isOverdue();
                $daysDiff = $isOverdue ? $loan->calculateOverdueWeekdays(today()) : ($due ? abs((int) $today->diffInDays($due)) : 0);
                $lateFine = $loan->calculateLateFine(today());
                $extensionDays = $loan->getExtensionDurationWeekdays();
            @endphp
            <article class="glass-card rounded-[24px] p-4 flex flex-col sm:flex-row sm:items-center gap-4">
                <!-- Book Cover -->
                <div class="relative aspect-[5/7] w-12 sm:w-14 shrink-0 overflow-hidden rounded-[8px] book-shadow">
                    @if($coverUrl)
                        <img src="{{ $coverUrl }}" alt="{{ $loan->book?->judul }}" class="h-full w-full object-cover">
                    @else
                        <div class="cover-art-{{ $artIndex }} h-full w-full p-1.5 flex flex-col justify-end">
                            <span class="font-serif text-[6.5px] font-bold leading-tight line-clamp-3">{{ $loan->book?->judul }}</span>
                        </div>
                    @endif
                </div>

                <!-- Main Book Meta -->
                <div class="flex-1 min-w-0 space-y-0.5">
                    @if($isOverdue)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-500/15 text-rose-700 dark:text-rose-300 px-2.5 py-0.5 text-[11px] font-semibold">
                            <span class="h-1.5 w-1.5 rounded-full bg-rose-600 animate-pulse"></span>
                            Terlambat {{ $daysDiff }} hari kerja
                        </span>
                    @else
                        <span class="liquid-badge-amber inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-600"></span>
                            Sisa {{ $daysDiff }} hari
                        </span>
                    @endif

                    <h2 class="text-[14.5px] sm:text-[15.5px] font-bold tracking-tight text-slate-900 leading-snug">
                        {{ $loan->book?->judul }}
                    </h2>

                    <p class="text-[12px] font-medium text-slate-500">
                        {{ $loan->book?->penulis }}
                    </p>

                    <div class="pt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11.5px] text-slate-500 dark:text-slate-400 tabular-nums">
                        <span>Kode <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ $loan->book?->book_code ?? $loan->booking_code }}</strong></span>
                        <span>Dipinjam <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ $loan->tanggal_pinjam?->locale('id')->translatedFormat('d M Y') }}</strong></span>
                        <span>Jatuh tempo <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ $loan->jatuh_tempo?->locale('id')->translatedFormat('d M Y') }}</strong></span>
                    </div>
                </div>

                <!-- Unified Right Status & Action Block -->
                <div class="flex sm:flex-col items-center sm:items-end justify-between gap-2 shrink-0 sm:min-w-[155px] pt-2.5 sm:pt-0 border-t sm:border-t-0 sm:border-l border-slate-200/60 dark:border-white/10 sm:pl-4">
                    <div class="sm:text-right tabular-nums">
                        <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Denda berjalan</span>
                        <span class="text-[16px] font-bold {{ $lateFine > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900' }}">
                            Rp {{ number_format($lateFine, 0, ',', '.') }}
                        </span>
                    </div>

                    @if(! $loan->is_extended && ! $isOverdue)
                        <form action="{{ route('pinjaman.perpanjang', $loan->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-glass inline-flex min-h-[44px] sm:min-h-[34px] items-center rounded-full px-4 sm:px-3 text-[11.5px] font-semibold text-emerald-800 dark:text-emerald-300">
                                Perpanjang {{ $extensionDays }} Hari
                            </button>
                        </form>
                    @elseif($loan->is_extended)
                        <span class="inline-flex min-h-[28px] items-center rounded-full bg-slate-100 dark:bg-white/10 px-2.5 text-[11px] font-semibold text-slate-500">
                            Sudah diperpanjang
                        </span>
                    @else
                        <span class="text-[11.5px] font-semibold text-rose-600 dark:text-rose-400">
                            Kembalikan di perpustakaan
                        </span>
                    @endif
                </div>
            </article>
        @empty
            <div class="glass-card my-4 flex flex-col items-center justify-center rounded-[20px] p-7 text-center">
                <div class="grid h-11 w-11 place-items-center rounded-full bg-slate-100 dark:bg-white/10 text-slate-400 mb-3">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" /></svg>
                </div>
                <h2 class="text-[15px] font-bold text-slate-900">Tidak ada pinjaman aktif</h2>
                <p class="text-[12.5px] text-slate-500 mt-1 max-w-sm">Buku yang sedang Anda pinjam akan muncul di sini.</p>
            </div>
        @endforelse
    </div>

    <!-- ================================================================
         TAB 3: TERLAMBAT & DENDA
         ================================================================ -->
    <div data-pinjaman-panel="denda" class="shelf-panel space-y-3.5 {{ $activeTab === 'denda' ? 'is-active block' : 'hidden' }}">
        @forelse($terlambat as $loan)
            @php
                $coverUrl = $loan->book?->cover_url;
                $artIndex = abs(crc32($loan->book?->judul ?? 'buku')) % 6;
                $lateFine = $loan->calculateLateFine(today());
                $daysDiff = $loan->calculateOverdueWeekdays(today());
            @endphp
            <article class="glass-card rounded-[24px] p-4 flex flex-col sm:flex-row sm:items-center gap-4 border-rose-200/80 dark:border-rose-500/25">
                <!-- Consistent Book Cover -->
                <div class="relative aspect-[5/7] w-12 sm:w-14 shrink-0 overflow-hidden rounded-[8px] book-shadow">
                    @if($coverUrl)
                        <img src="{{ $coverUrl }}" alt="{{ $loan->book?->judul }}" class="h-full w-full object-cover">
                    @else
                        <div class="cover-art-{{ $artIndex }} h-full w-full p-1.5 flex flex-col justify-end">
                            <span class="font-serif text-[6.5px] font-bold leading-tight line-clamp-3">{{ $loan->book?->judul }}</span>
                        </div>
                    @endif
                </div>

                <!-- Details -->
                <div class="flex-1 min-w-0 space-y-0.5">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700 dark:text-rose-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-rose-600 animate-pulse"></span>
                        Terlambat {{ $daysDiff }} hari kerja
                    </span>

                    <h2 class="text-[14.5px] sm:text-[15.5px] font-bold tracking-tight text-slate-900 leading-snug">
                        {{ $loan->book?->judul }}
                    </h2>

                    <p class="text-[12px] text-slate-500 tabular-nums">
                        Jatuh tempo <strong class="font-semibold text-slate-700 dark:text-slate-200">{{ $loan->jatuh_tempo?->locale('id')->translatedFormat('d F Y') }}</strong>
                    </p>
                </div>

                <!-- Unified Right Fine Block -->
                <div class="sm:text-right shrink-0 pt-2.5 sm:pt-0 border-t sm:border-t-0 sm:border-l border-slate-200/60 dark:border-white/10 sm:pl-4 tabular-nums">
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Estimasi denda</span>
                    <span class="block text-[18px] font-bold tracking-tight text-rose-600 dark:text-rose-400 leading-tight mt-0.5">
                        Rp {{ number_format($lateFine, 0, ',', '.') }}
                    </span>
                    <span class="block text-[11px] text-slate-500 mt-0.5">Bayar ke petugas saat pengembalian</span>
                </div>
            </article>
        @empty
            <div class="glass-card my-4 flex flex-col items-center justify-center rounded-[20px] p-7 text-center">
                <div class="grid h-11 w-11 place-items-center rounded-full bg-emerald-500/15 text-emerald-600 mb-3">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                </div>
                <h2 class="text-[15px] font-bold text-slate-900">Tidak ada keterlambatan atau denda</h2>
                <p class="text-[12.5px] text-slate-500 mt-1 max-w-sm">Terima kasih selalu mengembalikan buku tepat waktu.</p>
            </div>
        @endforelse
    </div>

    <!-- ================================================================
         TAB 4: RIWAYAT
         ================================================================ -->
    <div data-pinjaman-panel="riwayat" class="shelf-panel space-y-3.5 {{ $activeTab === 'riwayat' ? 'is-active block' : 'hidden' }}">
        <!-- TOP TOOLBAR: FILTER & SEARCH -->
        <div class="mb-1 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <!-- Segmented Filter Tabs -->
            <div class="segment-track inline-flex rounded-full p-1 max-w-full overflow-x-auto no-scrollbar">
                <a href="{{ route('pinjaman', array_merge(request()->except('status', 'page'), ['tab' => 'riwayat', 'status' => 'semua'])) }}"
                   class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentHistoryFilter === 'semua' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                    Semua
                </a>
                <a href="{{ route('pinjaman', array_merge(request()->except('status', 'page'), ['tab' => 'riwayat', 'status' => 'tepat'])) }}"
                   class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentHistoryFilter === 'tepat' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                    Tepat Waktu
                </a>
                <a href="{{ route('pinjaman', array_merge(request()->except('status', 'page'), ['tab' => 'riwayat', 'status' => 'terlambat'])) }}"
                   class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentHistoryFilter === 'terlambat' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                    Terlambat
                </a>
                <a href="{{ route('pinjaman', array_merge(request()->except('status', 'page'), ['tab' => 'riwayat', 'status' => 'hilang'])) }}"
                   class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentHistoryFilter === 'hilang' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                    Buku Hilang
                </a>
            </div>

            <!-- Inline Search -->
            <form action="{{ route('pinjaman') }}" method="GET" class="w-full sm:w-[250px]">
                <input type="hidden" name="tab" value="riwayat">
                <input type="hidden" name="status" value="{{ $currentHistoryFilter }}">
                <div class="glass-field flex min-h-[44px] sm:min-h-[34px] items-center gap-2 rounded-full px-3.5 sm:px-3">
                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                    <input type="text" name="q" value="{{ $currentHistorySearch }}" placeholder="Cari buku..." class="w-full bg-transparent text-xs font-medium text-slate-800 dark:text-slate-100 outline-none">
                </div>
            </form>
        </div>

        <!-- TABLE CARD -->
        @if($historyLoans->count() > 0)
            <div class="glass-card overflow-hidden rounded-[22px] p-3 sm:p-4 shadow-sm border border-white/90 dark:border-white/10">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left text-[12.5px]">
                        <thead class="text-[11px] font-semibold text-slate-400 dark:text-slate-400 border-b border-slate-200/60 dark:border-white/10 uppercase tracking-wider">
                            <tr>
                                <th class="pb-2.5 pl-3 font-medium">Buku & Kode Eksemplar</th>
                                <th class="pb-2.5 font-medium">Tanggal Pinjam</th>
                                <th class="pb-2.5 font-medium">Tanggal Kembali</th>
                                <th class="pb-2.5 font-medium">Status</th>
                                <th class="pb-2.5 pr-3 text-right font-medium">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-white/10">
                            @foreach($historyLoans as $loan)
                                @php
                                    $coverUrl = $loan->book?->cover_url;
                                    $artIndex = abs(crc32($loan->book?->judul ?? 'buku')) % 6;
                                    $isLost = (bool) $loan->is_lost;
                                    $isReplaceBook = $isLost && $loan->lost_compensation_type === \App\Models\Loan::LOST_COMPENSATION_REPLACE_BOOK;
                                    $lateFine = $loan->getEffectiveLateFineAmount();
                                    $lostFine = $loan->getEffectiveLostFineAmount();
                                    $isLate = $isLost ? ($loan->wasReturnedLate() || $lateFine > 0) : ($loan->fine_amount > 0);
                                @endphp
                                <tr class="transition-colors hover:bg-white/40 dark:hover:bg-white/5">
                                    <!-- Book Info -->
                                    <td class="py-4 pl-4">
                                        <div class="flex items-center gap-3.5">
                                            <div class="relative aspect-[5/7] w-10 shrink-0 overflow-hidden rounded-[6px] book-shadow">
                                                @if($coverUrl)
                                                    <img src="{{ $coverUrl }}" alt="{{ $loan->book?->judul }}" class="h-full w-full object-cover">
                                                @else
                                                    <div class="cover-art-{{ $artIndex }} h-full w-full p-1 flex flex-col justify-end">
                                                        <span class="font-serif text-[6px] font-bold leading-tight">{{ $loan->book?->judul }}</span>
                                                    </div>
                                                @endif
                                            </div>
                                            <div>
                                                <div class="font-semibold text-slate-900 dark:text-white leading-snug">{{ $loan->book?->judul }}</div>
                                                <div class="text-xs text-slate-400 font-mono mt-0.5">{{ $loan->book?->book_code ?? $loan->booking_code }}</div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Dates -->
                                    <td class="py-4 text-slate-600 dark:text-slate-300 font-medium">
                                        {{ $loan->tanggal_pinjam?->translatedFormat('d M Y') ?? '-' }}
                                    </td>
                                    <td class="py-4 text-slate-600 dark:text-slate-300 font-medium">
                                        {{ $loan->tanggal_kembali?->translatedFormat('d M Y') ?? '-' }}
                                    </td>

                                    <!-- Status Badge -->
                                    <td class="py-4">
                                        @if($isLost && $isLate)
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="inline-flex items-center rounded-full bg-rose-100 dark:bg-rose-500/20 px-3 py-1 text-xs font-semibold text-rose-800 dark:text-rose-300">
                                                    Terlambat{{ $lateFine > 0 ? ' • Denda Lunas Rp ' . number_format($lateFine, 0, ',', '.') : '' }}
                                                </span>
                                                <span class="inline-flex items-center rounded-full bg-amber-100 dark:bg-amber-500/20 px-3 py-1 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                                    @if($isReplaceBook)
                                                        Buku Hilang • Diganti Buku
                                                    @else
                                                        Buku Hilang{{ $lostFine > 0 ? ' • Ganti Rugi Rp ' . number_format($lostFine, 0, ',', '.') : '' }}
                                                    @endif
                                                </span>
                                            </div>
                                        @elseif($isLost)
                                            <span class="inline-flex items-center rounded-full bg-amber-100 dark:bg-amber-500/20 px-3 py-1 text-xs font-semibold text-amber-800 dark:text-amber-300">
                                                @if($isReplaceBook)
                                                    Buku Hilang • Diganti Buku
                                                @else
                                                    Buku Hilang{{ $lostFine > 0 ? ' • Ganti Rugi Rp ' . number_format($lostFine, 0, ',', '.') : '' }}
                                                @endif
                                            </span>
                                        @elseif($isLate)
                                            <span class="inline-flex items-center rounded-full bg-rose-100 dark:bg-rose-500/20 px-3 py-1 text-xs font-semibold text-rose-800 dark:text-rose-300">
                                                Terlambat • Denda Lunas Rp {{ number_format($loan->fine_amount, 0, ',', '.') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-full liquid-badge-emerald px-3 py-1 text-xs font-semibold">
                                                Tepat Waktu
                                            </span>
                                        @endif
                                    </td>

                                    <!-- Action -->
                                    <td class="py-4 pr-4 text-right">
                                        @if($loan->book)
                                            <a href="{{ route('buku.detail', $loan->book->id) }}" class="btn-glass inline-flex min-h-[44px] items-center rounded-full px-4 text-xs font-semibold text-emerald-800 dark:text-emerald-300 hover:border-emerald-300 whitespace-nowrap">
                                                Pinjam Lagi
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-6 border-t border-slate-100 dark:border-white/10 pt-4">
                    {{ $historyLoans->links('vendor.pagination.liquid') }}
                </div>
            </div>
        @else
            <div class="glass-card my-12 flex flex-col items-center justify-center rounded-[28px] p-10 text-center">
                <div class="grid h-14 w-14 place-items-center rounded-full bg-slate-100 dark:bg-white/10 text-slate-400 mb-4">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                </div>
                <h3 class="text-lg font-bold text-slate-800 dark:text-white">Belum ada riwayat peminjaman</h3>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-1 max-w-sm">Buku yang sudah dikembalikan ke perpustakaan akan tercatat rapi di sini.</p>
            </div>
        @endif
    </div>
    </div>

    <!-- MODAL SUKSES BOOKING -->
    @if($successBookingCode)
        @php
            $successLoan = \App\Models\Loan::with('book')->where('booking_code', $successBookingCode)->first();
            $successDeadline = $successLoan?->booking_expires_at
                ? $successLoan->booking_expires_at->locale('id')->translatedFormat('d M Y, H:i') . ' WIB'
                : 'maks. 1×24 jam';
        @endphp
        <div id="bookingSuccessModal" class="apple-modal-root fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="glass-modal-backdrop fixed inset-0 bg-slate-900/40 backdrop-blur-md" onclick="closeAppleModal('bookingSuccessModal')"></div>

            <div class="glass-card glass-popover-sheet glass-modal-panel relative z-10 w-full max-w-[390px] max-h-[90vh] overflow-y-auto rounded-[32px] p-4 text-center shadow-2xl border border-white/95 dark:border-white/10">
                <div class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 mb-2.5">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path class="lg-check-stroke" stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                </div>

                <h3 class="text-[17px] font-bold tracking-tight text-slate-900">Booking Berhasil Dibuat</h3>
                <p class="text-[13px] text-slate-500 mt-0.5 line-clamp-2">
                    {{ $successLoan?->book?->judul ?? 'Buku Pilihan' }}
                </p>

                <div class="pearl-card mt-4 rounded-[16px] p-4 shadow-sm border border-slate-200 dark:border-white/10">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        Kode Booking
                    </div>
                    <div class="mt-1 text-[24px] font-extrabold tracking-tight text-emerald-700 dark:text-emerald-400 tabular-nums">
                        {{ $successBookingCode }}
                    </div>
                    <p class="mt-2 text-[12px] leading-relaxed text-slate-500 dark:text-slate-300">
                        Tunjukkan kode ini ke petugas di perpustakaan sebelum <strong class="font-semibold text-slate-800 dark:text-slate-100">{{ $successDeadline }}</strong> (1&times;24 jam). Masa pinjam dimulai saat buku diambil.
                    </p>
                </div>

                <div class="mt-4 flex gap-2.5">
                    <button type="button" onclick="closeAppleModal('bookingSuccessModal')"
                            class="btn-glass flex-1 h-10 rounded-full text-[13px] font-semibold">
                        Tutup
                    </button>
                    <button type="button" onclick="closeAppleModal('bookingSuccessModal'); switchPinjamanTab('siap', document.querySelector('[data-pinjaman-tab=siap]'))"
                            class="btn-emerald flex-1 h-10 rounded-full text-[13px] font-semibold">
                        Lihat Siap Diambil
                    </button>
                </div>
            </div>
        </div>
    @endif

    <script>
        function switchPinjamanTab(tabKey, btnEl) {
            const track = document.getElementById('pinjamanTabTrack');
            if (track && btnEl) {
                track.querySelectorAll('button').forEach(function(btn) {
                    btn.classList.remove('is-active', 'text-emerald-800', 'dark:text-emerald-300');
                    btn.classList.add('text-slate-600', 'dark:text-slate-300');
                });
                btnEl.classList.add('is-active', 'text-emerald-800', 'dark:text-emerald-300');
                btnEl.classList.remove('text-slate-600');
                if (typeof moveSegmentThumb === 'function') {
                    moveSegmentThumb(track, btnEl, true);
                }
            }

            document.querySelectorAll('[data-pinjaman-panel]').forEach(function(panel) {
                if (panel.dataset.pinjamanPanel === tabKey) {
                    panel.classList.remove('hidden');
                    panel.classList.add('is-active', 'block');
                } else {
                    panel.classList.add('hidden');
                    panel.classList.remove('is-active', 'block');
                }
            });

            try {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tabKey);
                history.replaceState(history.state, '', url.href);
            } catch (_) {}
        }
    </script>
@endsection
