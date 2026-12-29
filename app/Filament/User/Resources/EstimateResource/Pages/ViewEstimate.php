<?php

namespace App\Filament\User\Resources\EstimateResource\Pages;

use App\Filament\User\Resources\EstimateResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewEstimate extends ViewRecord
{
    protected static string $resource = EstimateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\EditAction::make()
                ->disabledWhenRecordLocked(),                                                       // record in modifica da un altro utente [Ticket 333]
        ];
    }
}
