<?php

declare(strict_types=1);

namespace PayNexus\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use PayNexus\Models\PayNexusPayment;

class PayNexusStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        try {
            $currency = config('paynexus.currency', 'KES');

            $totalRevenue = PayNexusPayment::completed()->sum('amount') ?? 0;
            $totalCount = PayNexusPayment::count();
            $completedCount = PayNexusPayment::completed()->count();

            return [
                Stat::make('Total Revenue', "{$currency} " . number_format((float) $totalRevenue, 2))
                    ->description("{$completedCount} completed payments")
                    ->color('success'),

                Stat::make('Transactions', number_format($totalCount))
                    ->description('Total payment attempts')
                    ->color('primary'),
            ];
        } catch (\Exception $e) {
            return [
                Stat::make('PayNexus', 'Configure API Keys')
                    ->description('Set PAYNEXUS_SECRET_KEY in .env')
                    ->color('warning'),
            ];
        }
    }
}
