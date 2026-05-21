<?php

declare(strict_types=1);

namespace PayNexus\Filament;

use Illuminate\Support\ServiceProvider;

class FilamentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (!config('paynexus.filament.enabled', false)) {
            return;
        }

        // Register Filament resources and widgets only when Filament is available
        if (class_exists('\Filament\Panel')) {
            $this->registerFilamentComponents();
        }
    }

    protected function registerFilamentComponents(): void
    {
        // The plugin will be registered via the PayNexusPlugin class
        // This service provider just ensures the plugin is available
    }
}
