<?php

declare(strict_types=1);

namespace PayNexus\Filament;

use Filament\Contracts\Plugin;
use Filament\Panel;

class PayNexusPlugin implements Plugin
{
    public static function make(): static
    {
        return new static();
    }

    public function getId(): string
    {
        return 'paynexus';
    }

    public function register(Panel $panel): void
    {
        if (!config('paynexus.filament.enabled', false)) {
            return;
        }

        $panel
            ->resources([
                Resources\PayNexusPaymentResource\PayNexusPaymentResource::class,
            ])
            ->widgets([
                Widgets\PayNexusRevenueWidget::class,
                Widgets\PayNexusStatsWidget::class,
            ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}
