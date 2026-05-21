<?php

declare(strict_types=1);

namespace PayNexus\Filament\Resources\PayNexusPaymentResource\Pages;

use Filament\Resources\Pages\ListRecords;
use PayNexus\Filament\Resources\PayNexusPaymentResource\PayNexusPaymentResource;

class ListPayNexusPayments extends ListRecords
{
    protected static string $resource = PayNexusPaymentResource::class;
}
