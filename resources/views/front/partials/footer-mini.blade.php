<footer class="mt-10 sm:mt-12 glass-card rounded-[30px] p-4 text-[12px] text-slate-600 dark:text-slate-300">
    <div class="flex flex-col sm:flex-row items-center justify-between gap-2">
        <p>© {{ date('Y') }} Perpustakaan Jurusan Akuntansi — Politeknik Negeri Semarang.</p>
        <p class="flex flex-wrap items-center gap-3">
            <a href="{{ route('beranda') }}" class="hover:text-emerald-800">Beranda</a>
            <a href="{{ route('katalog') }}" class="hover:text-emerald-800">Katalog</a>
            <a href="{{ route('tata-tertib') }}" class="hover:text-emerald-800">Tata Tertib</a>
            <a href="https://wa.me/62895336384919" target="_blank" rel="noopener" class="font-semibold text-emerald-800">WA 0895-3363-84919</a>
        </p>
    </div>
</footer>
