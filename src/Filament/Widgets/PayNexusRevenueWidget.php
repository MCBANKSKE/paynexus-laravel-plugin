<?php

namespace PayNexus\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use PayNexus\PayNexusClient;

class PayNexusRevenueWidget extends ChartWidget
{
    protected ?string $heading = 'PayNexus Revenue';

    protected ?string $description = 'Last 7 days';

    protected ?string $maxHeight = '280px';

    protected int | string | array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected function getData(): array
    {
        try {
            $client = app(PayNexusClient::class);
            $data = $client->transactions([
                'date_from' => now()->subDays(7)->toDateString(),
                'date_to' => now()->toDateString(),
                'group_by' => 'day',
            ]);

            $labels = [];
            $amounts = [];

            $daily = $data['daily'] ?? [];
            for ($i = 6; $i >= 0; $i--) {
                $date = now()->subDays($i);
                $key = $date->toDateString();
                $labels[] = $date->format('M j');
                $amounts[] = (float) ($daily[$key] ?? 0);
            }

            return [
                'labels' => $labels,
                'datasets' => [
                    [
                        'label' => 'Revenue (' . config('paynexus.currency', 'KES') . ')',
                        'data' => $amounts,
                        'borderColor' => '#179BC4',
                        'backgroundColor' => 'rgba(23, 155, 196, 0.1)',
                        'fill' => true,
                        'tension' => 0.4,
                    ],
                ],
            ];
        } catch (\Exception $e) {
            return ['labels' => [], 'datasets' => []];
        }
    }

    protected function getType(): string
    {
        return 'line';
    }
}
