<?php

declare(strict_types=1);

namespace PayNexus\Filament\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;
use PayNexus\Models\PayNexusPayment;

class PayNexusRevenueWidget extends ChartWidget
{
    protected ?string $heading = 'PayNexus Revenue';

    protected ?string $description = 'Last 7 days';

    protected ?string $maxHeight = '280px';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    protected function getData(): array
    {
        try {
            $labels = [];
            $amounts = [];

            $dailyRevenue = PayNexusPayment::completed()
                ->select(DB::raw('DATE(created_at) as date'), DB::raw('SUM(amount) as total'))
                ->whereDate('created_at', '>=', now()->subDays(7)->toDateString())
                ->groupBy(DB::raw('DATE(created_at)'))
                ->pluck('total', 'date');

            for ($i = 6; $i >= 0; $i--) {
                $date = now()->subDays($i);
                $key = $date->toDateString();
                $labels[] = $date->format('M j');
                $amounts[] = (float) ($dailyRevenue[$key] ?? 0);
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
