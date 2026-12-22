<?php

namespace App\Filament\User\Resources\CallResource\Pages;

use App\Filament\Exports\ContactExporter;
use App\Filament\Imports\ContactImporter;
use App\Filament\Support\SavesFilteredNavigation;
use App\Filament\User\Resources\CallResource;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions;
use Filament\Actions\ExportAction;
use Filament\Actions\ImportAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Facades\Blade;


class ListCalls extends ListRecords
{
    use SavesFilteredNavigation;

    protected static string $resource = CallResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('print')
                ->icon('heroicon-o-printer')
                ->label('Stampa')
                ->tooltip('Stampa elenco chiamate')
                ->color(Color::rgb('rgb(255, 0, 0)'))
                ->action(function ($livewire) {
                    $records = $livewire->getFilteredTableQuery()->get(); // Recupera i risultati della query
                    $filters = $livewire->tableFilters ?? []; // Recupera i filtri
                    $search = $livewire->tableSearch ?? null; // Recupera la ricerca

                    if(count($records) === 0){
                        Notification::make()
                            ->title('Nessun elemento da stampare')
                            ->warning()
                            ->send();
                        return false;
                    }

                    return response()
                        ->streamDownload(function () use ($records, $search, $filters) {
                            echo Pdf::loadHTML(
                                Blade::render('print.contacts', [
                                    'resourceType' => 'calls',
                                    'items' => $records,
                                    'search' => $search,
                                    'filters' => $filters,
                                ])
                            )
                                ->setPaper('A4', 'landscape')
                                // ->stream();    // con echo inseriva le intestazioni HTTP nel file prima di %PDF
                                ->output();
                        }, 'Chiamate.pdf');

                    Notification::make()
                        ->title('Stampa avviata')
                        ->success()
                        ->send();
                }),
            ExportAction::make('esporta')
                ->icon('heroicon-s-table-cells')
                ->label('Esporta')
                ->tooltip('Esporta elenco chiamate')
                ->color(Color::rgb('rgb(0, 153, 0)'))
                ->exporter(ContactExporter::class),
            ImportAction::make('importa')
                ->icon('fas-file-import')
                ->label('Importa')
                ->tooltip('Importa chiamate da risultato spedizione')
                // ->color(Color::rgb('rgb(0, 153, 0)'))
                ->importer(ContactImporter::class)
                ->options([
                    'updateExisting' => true,
                ])
        ];
    }

    public function getMaxContentWidth(): MaxWidth|string|null                                  // allarga la tabella a tutta pagina
    {
        return MaxWidth::Full;
    }
}
