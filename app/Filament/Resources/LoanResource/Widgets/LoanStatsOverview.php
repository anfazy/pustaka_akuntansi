<?php

namespace App\Filament\Resources\LoanResource\Widgets;

use App\Models\Loan;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LoanStatsOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $bookedCount = Loan::where('status', 'booked')
            ->where('created_at', '>=', now()->subHours(24))
            ->count();

        $activeCount = Loan::whereIn('status', ['dipinjam', 'terlambat'])->count();

        $overdueCount = Loan::with('book.category')
            ->whereIn('status', ['dipinjam', 'terlambat'])
            ->where('is_lost', false)
            ->get()
            ->filter(fn (Loan $loan): bool => $loan->isOverdue())
            ->count();

        $returnedLoans = Loan::where('status', 'dikembalikan')->get(['fine_amount', 'late_fine_amount', 'lost_fine_amount', 'is_lost', 'lost_compensation_type']);
        $totalFine = (int) $returnedLoans->sum('fine_amount');
        $totalLateFine = (int) $returnedLoans->sum(fn (Loan $loan): int => $loan->getEffectiveLateFineAmount());
        $totalLostFine = (int) $returnedLoans->sum(fn (Loan $loan): int => $loan->getEffectiveLostFineAmount());

        return [
            Stat::make('Booking Menunggu Diambil', $bookedCount.' Transaksi')
                ->description('Kode booking AKT-XXXX aktif')
                ->descriptionIcon('heroicon-m-ticket')
                ->color('info'),

            Stat::make('Sedang Dipinjam', $activeCount.' Buku')
                ->description('Buku yang berada di mahasiswa')
                ->descriptionIcon('heroicon-m-book-open')
                ->color('warning'),

            Stat::make('Melewati Jatuh Tempo', $overdueCount.' Transaksi')
                ->description('Perlu penagihan pengembalian')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($overdueCount > 0 ? 'danger' : 'success'),

            Stat::make('Total Denda Terkumpul', 'Rp '.number_format($totalFine, 0, ',', '.'))
                ->description('Telat: Rp '.number_format($totalLateFine, 0, ',', '.').' • Ganti buku: Rp '.number_format($totalLostFine, 0, ',', '.'))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
        ];
    }
}
