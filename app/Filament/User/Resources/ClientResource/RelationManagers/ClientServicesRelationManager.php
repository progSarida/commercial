<?php

namespace App\Filament\User\Resources\ClientResource\RelationManagers;

use App\Enums\ServiceState;
use App\Models\ClientService;
use App\Models\ServiceType;
use Filament\Forms;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ClientServicesRelationManager extends RelationManager
{
    protected static string $relationship = 'clientServices';

    protected static ?string $title = 'Servizi';

    public static ?string $modelLabel = 'Servizio';

    protected static ?string $recordTitleAttribute = 'id';

    public function form(Form $form): Form
    {
        return $form
            ->columns(12)
            ->schema([
                Select::make('service_type_id')
                    ->label('Tipo di Servizio')
                    ->options(ServiceType::pluck('name', 'id'))
                    ->disabled()
                    ->dehydrated()
                    ->required()
                    ->searchable()
                    ->preload()
                    ->columnSpan(3),
                Select::make('service_state')
                    ->label('Stato del Servizio')
                    ->options(ServiceState::class)
                    ->required()
                    ->columnSpan(3),
                Textarea::make('note')
                    ->label('Note')
                    ->columnSpan(6),
                TextInput::make('referent')
                    ->label('Referente')
                    ->required()
                    ->columnSpan(5),
                TextInput::make('phone')
                    ->label('Telefono')
                    ->tel()
                    ->suffixAction(
                        Forms\Components\Actions\Action::make('call')
                            ->icon('heroicon-m-phone')
                            ->color('success')
                            ->url(fn ($state) => $state ? "tel:{$state}" : null)
                    )
                    ->required()
                    ->columnSpan(3),
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required()
                    ->columnSpan(4),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('serviceType.name')
                    ->label('Tipo di Servizio')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('service_state')
                    ->label('Stato del Servizio')
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('referent')
                    ->label('Referente')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')
                    ->label('Telefono')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('email')
                    ->label('Email')
                    ->sortable()
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('note')
                    ->label('Note')
                    ->limit(50)
                    ->searchable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('service_state')
                    ->label('Stato del Servizio')
                    ->options(ServiceState::class),
            ])
            ->deferFilters()                                    // i filtri si applicano solo cliccando il pulsante
            ->filtersApplyAction(
                fn (Tables\Actions\Action $action) => $action
                    ->label('Applica filtri')
                    ->icon('heroicon-m-magnifying-glass')
                    // allineo il pulsante a destra del pannello dei filtri
                    ->extraAttributes(['style' => 'display: flex; width: fit-content; margin-inline-start: auto;']),
            )
            ->headerActions([
                // Tables\Actions\CreateAction::make()
                //     ->modalWidth('6xl'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->modalWidth('6xl')
                    ->disabledWhenRecordLocked(),                                                       // cliente o riga in modifica da un altro utente [Ticket 333]
                // Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->disabledWhenRecordLocked()                                                        // cliente in modifica da un altro utente [Ticket 333]
                        ->before(fn ($records, $action) => \App\Services\RecordLocks::cancelBulkIfLocked($records, $action)),   // annullata se ci sono righe in modifica da altri [Ticket 333]
                ]),
            ]);
    }
}
