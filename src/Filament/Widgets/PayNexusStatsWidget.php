<?php

namespace PayNexus\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use PayNexus\PayNexusClient;

class PayNexusStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        try {
            $client = app(PayNexusClient::class);
            $data = $client->transactions(['limit' => 0, 'summary' => true]);

            $total = $data['total_amount'] ?? 0;
            $count = $data['total_count'] ?? 0;
            $completed = $data['completed_count'] ?? 0;
            $currency = config('paynexus.currency', 'KES');

            return [
                Stat::make('Total Revenue', "{$currency} " . number_format($total, 2))
                    ->description("{$completed} completed payments")
                    ->color('success'),

                Stat::make('Transactions', number_format($count))
                    ->description('Total payment attempts')
                    ->color('primary'),
            ];
        } catch (\Exception $e) {
            return [
                Stat::make('PayNexus', 'Configure API Keys')
                    ->description('Set PAYNEXUS_API_KEY in .env')
                    ->color('warning'),
            ];
        }
    }
}
