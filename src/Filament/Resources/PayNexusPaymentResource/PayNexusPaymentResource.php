<?php

namespace PayNexus\Filament\Resources\PayNexusPaymentResource;

use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PayNexusPaymentResource extends Resource
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'PayNexus';

    protected static ?string $navigationLabel = 'Payments';

    protected static ?string $modelLabel = 'Payment';

    public static function getNavigationGroup(): ?string
    {
        return config('paynexus.filament.navigation_group', 'PayNexus');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateHeading('No payments yet')
            ->emptyStateDescription('Payments made through PayNexus will appear here.')
            ->emptyStateIcon('heroicon-o-banknotes');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayNexusPayments::route('/'),
        ];
    }
}
