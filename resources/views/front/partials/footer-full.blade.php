            <!-- APPLE LIQUID GLASS BENTO FOOTER (Concentric 36px -> 22px subcards) -->
            @php
                $footerStats = \Illuminate\Support\Facades\Cache::remember('footer_stats', 300, function () {
                    $availableCopies = (int) \App\Models\Book::sum('stok');
                    $borrowedCopies = (int) \App\Models\Loan::whereIn('status', ['dipinjam', 'terlambat'])->count();

                    return [
                        'titles' => \App\Models\Book::count(),
                        'available' => $availableCopies,
                        'total' => $availableCopies + $borrowedCopies,
                    ];
                });
            @endphp
            <footer class="apple-reveal mt-10 sm:mt-12 glass-card relative overflow-hidden rounded-[30px] p-4 shadow-xl border border-white/85 dark:border-white/10">

                <!-- Top Brand & Quick Actions Bar -->
                <div class="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3.5 border-b border-slate-200/60 dark:border-white/10">
                    <div class="flex items-center gap-2.5">
                        <div class="grid h-9 w-9 shrink-0 place-items-center rounded-[14px] bg-white p-0.5 shadow-sm ring-1 ring-emerald-500/15 border border-white/80 dark:border-white/20 overflow-hidden">
                            <img src="{{ asset('images/logo-perpustakaan-akuntansi.jpg') }}" alt="Logo Perpustakaan Jurusan Akuntansi" class="h-full w-full object-contain">
                        </div>
                        <div>
                            <span class="block text-[13.5px] sm:text-[14px] font-bold text-slate-900 leading-tight">Perpustakaan Jurusan Akuntansi</span>
                            <span class="block text-[11px] text-emerald-700 dark:text-emerald-400 font-semibold mt-0.5">Politeknik Negeri Semarang</span>
                        </div>
                    </div>


                </div>

                <!-- Middle Concentric Bento Columns (Outer 26px = 14px + 12px padding; Inner 8px) -->
                <div class="relative z-10 mt-3.5 grid grid-cols-1 md:grid-cols-12 gap-3">
                    <!-- Bento Card 1: Tentang Kami & Lokasi (5 Cols) -->
                    <div class="md:col-span-6 lg:col-span-5 rounded-[14px] bg-white/55 dark:bg-white/5 border border-white/80 dark:border-white/10 p-3 flex flex-col justify-between gap-2.5">
                        <div>
                            <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-emerald-700 dark:text-emerald-400">Tentang Perpustakaan</h4>
                            <p class="mt-1 text-[12px] text-slate-600 dark:text-slate-300 leading-relaxed">
                                Menyediakan koleksi buku akuntansi, perpajakan, audit, manajemen keuangan, serta literatur Tugas Akhir, Skripsi, dan Laporan PKL.
                            </p>
                        </div>
                        <div class="space-y-1 text-[11.5px] text-slate-600 dark:text-slate-300">
                            <div class="flex items-start gap-2">
                                <svg class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                                </svg>
                                <span>Griya HiMA Polines, Tembalang, Semarang</span>
                            </div>
                            <div class="flex items-start gap-2">
                                <svg class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>Senin–Kamis <strong class="text-slate-800 dark:text-slate-100 whitespace-nowrap">08.30–15.30 WIB</strong> • Jumat <strong class="text-slate-800 dark:text-slate-100 whitespace-nowrap">08.30–14.00 WIB</strong></span>
                            </div>
                            <div class="flex items-center gap-2">
                                <svg class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
                                </svg>
                                <a href="https://wa.me/62895336384919?text=Halo%20Admin%20Perpustakaan%20Akuntansi%20Polines" target="_blank" class="inline-flex min-h-[32px] items-center font-semibold text-emerald-800 dark:text-emerald-400 hover:underline">
                                    WA Pustakawan: 0895-3363-84919
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Bento Card 2: Navigasi Portal (3 Cols) -->
                    <div class="md:col-span-6 lg:col-span-3 rounded-[14px] bg-white/55 dark:bg-white/5 border border-white/80 dark:border-white/10 p-3 flex flex-col justify-between">
                        <div>
                            <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-emerald-700 dark:text-emerald-400">Akses Cepat</h4>
                            <ul class="mt-1.5 grid grid-cols-2 lg:grid-cols-1 gap-0.5 text-[12px] font-medium">
                                <li>
                                    <a href="{{ route('beranda') }}" class="inline-flex min-h-[36px] sm:min-h-[28px] items-center text-slate-600 dark:text-slate-300 hover:text-emerald-800 dark:hover:text-emerald-400 transition-colors">Beranda</a>
                                </li>
                                <li>
                                    <a href="{{ route('katalog') }}" class="inline-flex min-h-[36px] sm:min-h-[28px] items-center text-slate-600 dark:text-slate-300 hover:text-emerald-800 dark:hover:text-emerald-400 transition-colors">Katalog Koleksi</a>
                                </li>
                                <li>
                                    <a href="{{ route('tata-tertib') }}" class="inline-flex min-h-[36px] sm:min-h-[28px] items-center text-slate-600 dark:text-slate-300 hover:text-emerald-800 dark:hover:text-emerald-400 transition-colors">Tata Tertib &amp; Denda</a>
                                </li>
                                @if(session('student_id'))
                                    <li>
                                        <a href="{{ route('pinjaman') }}" class="inline-flex min-h-[36px] sm:min-h-[28px] items-center text-slate-600 dark:text-slate-300 hover:text-emerald-800 dark:hover:text-emerald-400 transition-colors">Pinjaman Saya</a>
                                    </li>
                                @else
                                    <li>
                                        <a href="{{ route('masuk') }}" class="inline-flex min-h-[36px] sm:min-h-[28px] items-center text-slate-600 dark:text-slate-300 hover:text-emerald-800 dark:hover:text-emerald-400 transition-colors">Masuk Mahasiswa</a>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </div>

                    <!-- Bento Card 3: Statistik Koleksi Live (4 Cols) -->
                    <div class="md:col-span-12 lg:col-span-4 rounded-[14px] bg-white/55 dark:bg-white/5 border border-white/80 dark:border-white/10 p-3 flex flex-col justify-between gap-2">
                        <div class="flex items-center justify-between">
                            <h4 class="text-[11px] font-bold uppercase tracking-[0.1em] text-emerald-700 dark:text-emerald-400">Statistik Koleksi</h4>
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Langsung
                            </span>
                        </div>
                        <div class="grid grid-cols-3 lg:grid-cols-1 gap-1.5 text-[11.5px]">
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between rounded-[8px] bg-white/75 dark:bg-white/5 border border-white/80 dark:border-white/10 px-3 py-1.5">
                                <span class="text-slate-500">Total Judul</span>
                                <span class="font-bold text-slate-900 tabular-nums">{{ $footerStats['titles'] }} Judul</span>
                            </div>
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between rounded-[8px] bg-white/75 dark:bg-white/5 border border-white/80 dark:border-white/10 px-3 py-1.5">
                                <span class="text-slate-500">Total Koleksi</span>
                                <span class="font-bold text-slate-900 tabular-nums">{{ $footerStats['total'] }} Eksemplar</span>
                            </div>
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between rounded-[8px] bg-white/75 dark:bg-white/5 border border-white/80 dark:border-white/10 px-3 py-1.5">
                                <span class="text-slate-500">Siap Dipinjam</span>
                                <span class="font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{{ $footerStats['available'] }} Eksemplar</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bottom Copyright Bar -->
                <div class="relative z-10 mt-3.5 pt-3 border-t border-slate-200/60 dark:border-white/10 flex flex-col sm:flex-row items-center justify-between gap-2 text-[11px] text-slate-500">
                    <p>© {{ date('Y') }} Perpustakaan Jurusan Akuntansi — Politeknik Negeri Semarang.</p>
                </div>
            </footer>
