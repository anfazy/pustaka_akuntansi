@extends('front.layout')

@section('title', 'Riwayat Peminjaman — Perpustakaan Jurusan Akuntansi')

@section('content')
    <h1 class="text-[21px] sm:text-[24px] font-bold tracking-tight text-slate-900 mb-4 leading-tight">Riwayat Peminjaman</h1>

    <!-- TOP TOOLBAR: FILTER & SEARCH -->
    <div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <!-- Segmented Filter Tabs -->
        <div class="segment-track inline-flex rounded-full p-1 max-w-full overflow-x-auto no-scrollbar">
            <a href="{{ route('riwayat', array_merge(request()->except('status', 'page'), ['status' => 'semua'])) }}"
               class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentFilter === 'semua' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                Semua
            </a>
            <a href="{{ route('riwayat', array_merge(request()->except('status', 'page'), ['status' => 'tepat'])) }}"
               class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentFilter === 'tepat' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                Tepat Waktu
            </a>
            <a href="{{ route('riwayat', array_merge(request()->except('status', 'page'), ['status' => 'terlambat'])) }}"
               class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentFilter === 'terlambat' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                Terlambat
            </a>
            <a href="{{ route('riwayat', array_merge(request()->except('status', 'page'), ['status' => 'hilang'])) }}"
               class="inline-flex min-h-[44px] sm:min-h-[32px] items-center rounded-full px-3.5 sm:px-3 text-[12px] sm:text-[11.5px] font-semibold transition-all whitespace-nowrap {{ $currentFilter === 'hilang' ? 'bg-white text-emerald-800 dark:bg-emerald-500/25 dark:text-emerald-300 shadow-sm' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900' }}">
                Buku Hilang
            </a>
        </div>

        <!-- Inline Search -->
        <form action="{{ route('riwayat') }}" method="GET" class="w-full sm:w-[250px]">
            <input type="hidden" name="status" value="{{ $currentFilter }}">
            <div class="glass-field flex min-h-[44px] sm:min-h-[34px] items-center gap-2 rounded-full px-3.5 sm:px-3">
                <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
                <input type="text" name="q" value="{{ $currentSearch }}" placeholder="Cari buku..." class="w-full bg-transparent text-xs font-medium text-slate-800 dark:text-slate-100 outline-none">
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
@endsection
