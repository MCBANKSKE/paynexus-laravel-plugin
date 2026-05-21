<?php

declare(strict_types=1);

namespace PayNexus\Filament\Resources\PayNexusPaymentResource;

use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use PayNexus\Models\PayNexusPayment;

class PayNexusPaymentResource extends Resource
{
    protected static ?string $model = PayNexusPayment::class;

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
            ->columns([
                TextColumn::make('reference')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('amount')
                    ->money(fn ($record) => $record->currency)
                    ->sortable(),

                TextColumn::make('currency')
                    ->badge()
                    ->sortable(),

                TextColumn::make('phone')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'completed' => 'success',
                        'pending' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('description')
                    ->searchable()
                    ->toggleable()
                    ->limit(30),

                TextColumn::make('checkout_request_id')
                    ->searchable()
                    ->toggleable()
                    ->copyable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'completed' => 'Completed',
                        'failed' => 'Failed',
                    ]),

                Filter::make('created_at')
                    ->form([
                        \Filament\Forms\Components\DatePicker::make('from'),
                        \Filament\Forms\Components\DatePicker::make('until'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['until'],
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->form([
                        \Filament\Forms\Components\Section::make('Payment Details')
                            ->schema([
                                \Filament\Forms\Components\TextInput::make('reference')->disabled(),
                                \Filament\Forms\Components\TextInput::make('amount')->disabled(),
                                \Filament\Forms\Components\TextInput::make('currency')->disabled(),
                                \Filament\Forms\Components\TextInput::make('phone')->disabled(),
                                \Filament\Forms\Components\TextInput::make('status')->disabled(),
                                \Filament\Forms\Components\Textarea::make('description')->disabled(),
                                \Filament\Forms\Components\KeyValue::make('metadata')
                                    ->label('Full Metadata')
                                    ->disabled(),
                            ]),
                    ]),
            ])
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
