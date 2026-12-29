<?php
namespace App\Filament\User\Resources;
use App\Enums\ContactType;
use App\Enums\OutcomeType;
use App\Filament\User\Resources\CallResource\Pages;
use App\Filament\User\Resources\CallResource\RelationManagers;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Province;
use App\Models\Referent;
use App\Models\Region;
use App\Models\ServiceType;
use Filament\Forms;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CallResource extends Resource
{
    protected static ?string $model = Contact::class;
    public static ?string $pluralModelLabel = 'Chiamate';
    public static ?string $modelLabel = 'Chiamata';
    protected static ?string $navigationIcon = 'fas-phone';
    protected static ?string $navigationGroup = 'Contatti';
    protected static ?int $navigationSort = 2;
    public static function form(Form $form): Form
    {
        return $form
            ->columns(24)
            ->schema([
                Select::make('contact_type')
                    ->label('Tipo contatto')
                    ->options(ContactType::class)
                    ->default(ContactType::CALL)
                    ->disabled()
                    ->dehydrated()
                    ->columnSpan(['sm' => 'full', 'md' => 4]),
                Select::make('client_id')
                    ->label('Cliente')
                    ->required()
                    ->rule(fn () => \App\Services\RecordLocks::parentRule(\App\Models\Client::class, 'Il cliente', 'chiamate'))   // niente nuove chiamate per un cliente in modifica da un altro utente [Ticket 333]
                    ->live()
                    ->searchable()
                    // ->relationship( name: 'client', titleAttribute: 'name')
                    ->relationship(
                        name: 'client',
                        titleAttribute: 'name',
                        // Carichiamo anche il campo phone nella query per averlo disponibile
                        modifyQueryUsing: fn (Builder $query) => $query->select(['id', 'name', 'phone'])
                    )
                    ->getOptionLabelFromRecordUsing(function ($record) {
                        $phone = $record->phone ?? 'Nessun numero';
                        return "{$record->name} - {$phone}";
                    })
                    // ->hintAction(
                    //     Forms\Components\Actions\Action::make('open_client_old')
                    //         ->label('Modifica')
                    //         ->icon('heroicon-m-arrow-top-right-on-square')
                    //         ->color('gray')
                    //         ->visible(fn ($get) => filled($get('client_id')))
                    //         ->url(function ($get) {
                    //             $clientId = $get('client_id');
                    //             if (!$clientId) return null;

                    //             // Genera l'URL per l'edit del cliente (cambia ClientResource con il nome reale della tua risorsa)
                    //             return ClientResource::getUrl('view', ['record' => $clientId]);
                    //         })
                    //         ->openUrlInNewTab() // Fondamentale per non perdere il lavoro sulla chiamata
                    // )
                    ->hintAction(
                        Forms\Components\Actions\Action::make('open_client')
                            ->label('Modifica')
                            ->icon('heroicon-m-arrow-top-right-on-square')
                            ->color('gray')
                            // la finestra salva il cliente: disattivata se il cliente è in modifica da un altro utente [Ticket 333]
                            ->disabled(fn ($get): bool => ($client = \App\Models\Client::find($get('client_id'))) && \App\Services\RecordLocks::lockedByOther($client) !== null)
                            ->tooltip(fn ($get): ?string => ($client = \App\Models\Client::find($get('client_id'))) && ($lock = \App\Services\RecordLocks::lockedByOther($client)) ? \App\Services\RecordLocks::reason($lock, $client) : null)
                            ->visible(fn ($get) => filled($get('client_id')))
                            ->modalSubmitActionLabel('Salva')
                            ->form(fn(Form $form) => ClientResource::modalForm($form))
                            ->fillForm(function ($record) {
                                $client = $record->client;
                                if (!$client) {
                                    Log::warning("Client with ID {$record->client_id} not found for Call ID {$record->id}");
                                    return [];
                                }
                                return [
                                    'id' => $client->id,
                                    'name' => $client->name,
                                    'client_type' => $client->client_type,
                                    'phone' => $client->phone,
                                    'email' => $client->email,
                                    'site' => $client->site,
                                    'state_id' => $client->state_id,
                                    'region_id' => $client->region_id,
                                    'province_id' => $client->province_id,
                                    'city_id' => $client->city_id,
                                    'place' => $client->place,
                                    'zip_code' => $client->zip_code,
                                    'address' => $client->address,
                                    'civic' => $client->civic,
                                    'note' => $client->note,
                                    'referents' => $client->referents->toArray(),
                                ];
                            })
                            ->modalWidth('7xl')
                            ->modalHeading('')
                            ->action(fn (array $data, $record) => CallResource::saveClient($data, $record->client))
                    )
                    ->columnSpan(['sm' => 'full', 'md' => 20]),
                DatePicker::make('date')
                    ->label('Data')
                    ->extraInputAttributes(['class' => 'text-center'])
                    ->required(fn(Get $get) => $get('outcome_type'))
                    ->columnSpan(['sm' => 'full', 'md' => 4]),
                TimePicker::make('time')
                    ->label('Orario')
                    ->required(fn(Get $get) => $get('outcome_type'))
                    ->seconds(false)
                    ->displayFormat('H:i')
                    ->columnSpan(['sm' => 'full', 'md' => 3]),
                Select::make('outcome_type')
                    ->label('Esito')
                    ->live()
                    // ->options(OutcomeType::class)
                    ->options(OutcomeType::getOptionsByContactType(ContactType::CALL))
                    ->afterStateUpdated( function(Set $set, $state) {
                        if($state){
                            $now = now()->timezone('Europe/Rome');
                            $set('date', $now->format('Y-m-d'));
                            $set('time', $now->format('H:i'));
                        } else {
                            $set('date', null);
                            $set('time', null);
                        }
                    })
                    ->columnSpan(['sm' => 'full', 'md' => 5]),
                DatePicker::make('visit_date')
                    ->label('Data visita')
                    ->visible(fn (Get $get) => $get('outcome_type') === OutcomeType::VISIT->value)
                    // ->required()
                    ->dehydrated(true)
                    ->extraInputAttributes(['class' => 'text-center'])
                    ->columnSpan(['sm' => 'full', 'md' => 4]),
                TimePicker::make('visit_time')
                    ->label('Orario visita')
                    ->visible(fn (Get $get) => $get('outcome_type') === OutcomeType::VISIT->value)
                    // ->required()
                    ->dehydrated(true)
                    ->seconds(false)
                    ->displayFormat('H:i')
                    ->columnSpan(['sm' => 'full', 'md' => 3]),
                Select::make('services')
                    ->label('Servizi')
                    ->live()
                    ->required(fn (Get $get) =>
                        $get('outcome_type') !== null &&
                        $get('outcome_type') !== OutcomeType::NEGATIVE->value
                    )
                    ->options(ServiceType::pluck('name', 'id'))
                    ->multiple()
                    ->searchable()
                    ->columnSpan(['sm' => 'full', 'md' => 'full']),
                Textarea::make('note')
                    ->label('Note')
                    ->columnSpan(['sm' => 'full', 'md' => 20]),
                Select::make('user_id')
                    ->label('Utente')
                    ->relationship('user', 'name')
                    ->default(Auth::user()->id)
                    // ->disabled(!Auth::user()->is_admin)
                    ->disabled(!Auth::user()->hasRole('super_admin'))
                    ->dehydrated()
                    ->columnSpan(['sm' => 'full', 'md' => 4]),
                Forms\Components\Placeholder::make('client_referents')
                    ->label('Referenti del Cliente')
                    ->visible(fn (Get $get) => filled($get('client_id')))
                    ->content(function (Get $get) {
                        $clientId = $get('client_id');
                        if (!$clientId) return 'Seleziona un cliente';

                        $referents = \App\Models\Referent::where('client_id', $clientId)->get();

                        if ($referents->isEmpty()) return 'Nessun referente registrato.';

                        // Crea una lista testuale o HTML
                        return new \Illuminate\Support\HtmlString(
                            '<ul class="list-disc ml-4">' .
                            $referents->map(fn($r) => "<li><strong>{$r->name}</strong>" . ($r->phone ? " - {$r->phone}" : "") . "</li>")->implode('') .
                            '</ul>'
                        );
                    })
                    ->columnSpan(['sm' => 'full', 'md' => 'full']),
            ]);
    }
    public static function table(Table $table): Table
    {
        return $table
            ->query(Contact::calls())
            ->poll('10s')
            ->columns([
                Tables\Columns\TextColumn::make('client.name')
                    ->label('Cliente'),
                Tables\Columns\TextColumn::make('services')
                    ->label('Servizi')
                    ->formatStateUsing(function ($record) {
                        return $record->getServiceTypes()->pluck('name')->join(' - ');
                    }),
                Tables\Columns\TextColumn::make('date')
                    ->label('Data')
                    ->date('d/m/Y'),
                Tables\Columns\TextColumn::make('time')
                    ->label('Orario')
                    ->time('H:i'),
                Tables\Columns\TextColumn::make('outcome_type')
                    ->label('Esito'),
                Tables\Columns\IconColumn::make('note')
                    ->label('Note')
                    ->icon(fn ($state): string => filled($state) ? 'fas-note-sticky' : '')
                    ->color(fn ($state): string => filled($state) ? 'grey' : '')
                    ->tooltip(fn ($record) => $record->note ?? '')
                    ->alignCenter()
                    ->width('1%'),
            ])
            ->filtersFormColumns(2)
            ->filters([
                SelectFilter::make('region_id')
                    ->label('Regione')
                    ->options(fn () => Region::pluck('name', 'id')->toArray())
                    ->query(function (Builder $query, array $data) {
                        $value = $data['value'] ?? null;
                        if ($value) {
                            $query->whereHas('client', fn (Builder $q) => $q->where('region_id', $value));
                        }
                    })
                    ->searchable()
                    ->preload(),

                SelectFilter::make('province_id')
                    ->label('Provincia')
                    ->options(fn () => Province::pluck('name', 'id')->toArray())
                    ->query(function (Builder $query, array $data) {
                        $value = $data['value'] ?? null;
                        if ($value) {
                            $query->whereHas('client', fn (Builder $q) => $q->where('province_id', $value));
                        }
                    })
                    ->searchable()
                    ->preload(),
                SelectFilter::make('client_id')
                    ->label('Cliente')
                    ->relationship('client', 'name')
                    ->searchable(),
                SelectFilter::make('outcome_type')
                    ->label('Esito')
                    ->options(function () {
                        // Creiamo l'array partendo da quello che vogliamo noi
                        $options = [
                            'void' => 'Nessun esito',
                        ];

                        // Aggiungiamo i casi dell'Enum
                        foreach (OutcomeType::cases() as $case) {
                            // Usa $case->getLabel() se hai implementato HasLabel,
                            // altrimenti usa $case->name o $case->value
                            $options[$case->value] = $case->getLabel();
                        }

                        return $options;
                    })
                    ->multiple()
                    // ->query(function (Builder $query, array $data): Builder {
                    //     // Se l'utente sceglie la nostra opzione personalizzata
                    //     if ($data['value'] === 'void') {
                    //         return $query->whereNull('outcome_type');
                    //     }

                    //     // Se l'utente sceglie un'opzione dell'Enum
                    //     if (!empty($data['value'])) {
                    //         return $query->where('outcome_type', $data['value']);
                    //     }

                    //     return $query;
                    // })
                    ->query(function (Builder $query, array $data): Builder {
                        // Se non c'è nulla di selezionato, usciamo subito
                        if (empty($data['values'])) {
                            return $query;
                        }

                        $selectedValues = $data['values'];

                        return $query->where(function (Builder $q) use ($selectedValues) {
                            // Controlliamo se 'void' è tra le opzioni selezionate
                            if (in_array('void', $selectedValues)) {
                                // Filtriamo per i valori NULL...
                                $q->whereNull('outcome_type');

                                // ...e aggiungiamo in OR gli altri valori Enum selezionati (se esistono)
                                $enumValues = array_diff($selectedValues, ['void']);
                                if (!empty($enumValues)) {
                                    $q->orWhereIn('outcome_type', $enumValues);
                                }
                            } else {
                                // Se 'void' non c'è, facciamo una semplice WhereIn
                                $q->whereIn('outcome_type', $selectedValues);
                            }
                        });
                    }),
                SelectFilter::make('status_select')
                    ->label('Stato chiamata (seleziona)')
                    ->multiple()
                    ->options(static::getVisitStatusOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = $data['values'] ?? [];
                        if (empty($values)) {
                            return $query;
                        }
                        return static::applyVisitStatuses($query, $values);
                    }),
                SelectFilter::make('status_exclude')
                    ->label('Stato chiamata (escludi)')
                    ->multiple()
                    ->default(['no_date', 'expired_without_outcome', 'expired_with_outcome'])
                    ->options(static::getVisitStatusOptions())
                    ->query(function (Builder $query, array $data): Builder {
                        $values = $data['values'] ?? [];
                        if (empty($values)) {
                            return $query;
                        }
                        // Gli stati sono mutuamente esclusivi: escludere N stati
                        // equivale a includere tutti gli altri
                        $remaining = array_diff(array_keys(static::getVisitStatusOptions()), $values);
                        return static::applyVisitStatuses($query, array_values($remaining));
                    }),
                Filter::make('date_range')
                    ->columns(2)
                    ->form([
                        DatePicker::make('from_date')
                            ->label('Da data'),
                        DatePicker::make('to_date')
                            ->label('A data'),
                    ])
                    ->query(function (Builder $query, array $data) {
                        if (! empty($data['from_date'])) {
                            $query->whereDate('date', '>=', $data['from_date']);
                        }
                        if (! empty($data['to_date'])) {
                            $query->whereDate('date', '<=', $data['to_date']);
                        }
                    })
                    ->indicateUsing(function (array $data): ?string {
                        if ($data['from_date'] && $data['to_date']) {
                            return "Dal {$data['from_date']} al {$data['to_date']}";
                        }
                        if ($data['from_date']) {
                            return "Da {$data['from_date']}";
                        }
                        if ($data['to_date']) {
                            return "Fino a {$data['to_date']}";
                        }
                        return null;
                    })
                    ->columnSpan(['default' => 'full', 'lg' => 2]),
                // SelectFilter::make('date_status')
                //     ->label('Stato Data')
                //     ->options([
                //         'no_date' => 'Senza data',
                //         'date' => 'Con data programmata',
                //     ])
                //     ->query(function (Builder $query, array $data): Builder {
                //         return match ($data['value']) {
                //             'no_date' => $query->whereNull('date'),
                //             'date' => $query->whereNotNull('date'),
                //             default => $query,
                //         };
                //     }),
                SelectFilter::make('user_id')->label('Utente')
                    ->relationship(name: 'user', titleAttribute: 'name')
                    ->searchable()
                    ->preload()->optionsLimit(5),
            ])
            ->deferFilters()                                    // i filtri si applicano solo cliccando il pulsante
            ->filtersApplyAction(
                fn (Tables\Actions\Action $action) => $action
                    ->label('Applica filtri')
                    ->icon('heroicon-m-magnifying-glass')
                    // allineo il pulsante a destra del pannello dei filtri
                    ->extraAttributes(['style' => 'display: flex; width: fit-content; margin-inline-start: auto;']),
            )
            ->actions([
                Tables\Actions\ViewAction::make(),
                // Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->disabledWhenRecordLocked(),                                                       // record in modifica da un altro utente [Ticket 333]
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->before(fn ($records, $action) => \App\Services\RecordLocks::cancelBulkIfLocked($records, $action)),   // annullata se ci sono record in modifica da altri [Ticket 333]
                ]),
            ]);
    }
    
    /**
     * Stati della visita, mutuamente esclusivi ed esaustivi.
     */
    public static function getVisitStatusOptions(): array
    {
        return [
            'no_date' => 'Senza data',
            'scheduled' => 'Programmata',
            'expired_without_outcome' => 'Scaduta senza esito',
            'expired_with_outcome' => 'Scaduta con esito',
        ];
    }

    /**
     * Limita la query alle sole visite che rientrano negli stati indicati.
     */
    public static function applyVisitStatuses(Builder $query, array $statuses): Builder
    {
        if (empty($statuses)) {
            // Nessuno stato ammesso: nessun risultato
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $group) use ($statuses) {
            foreach ($statuses as $status) {
                $group->orWhere(function (Builder $q) use ($status) {
                    match ($status) {
                        'no_date' => $q->whereNull('date'),
                        'scheduled' => $q->whereNotNull('date')
                            ->whereDate('date', '>=', today()),
                        'expired_without_outcome' => $q->whereDate('date', '<', today())
                            ->whereNull('outcome_type'),
                        'expired_with_outcome' => $q->whereDate('date', '<', today())
                            ->whereNotNull('outcome_type'),
                        default => $q->whereRaw('1 = 0'),
                    };
                });
            }
        });
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCalls::route('/'),
            'create' => Pages\CreateCall::route('/create'),
            'edit' => Pages\EditCall::route('/{record}/edit'),
            'view' => Pages\ViewCall::route('/{record}'),
        ];
    }

    public static function saveClient(array $data, Client $client): void
    {
        // 1. Estraiamo i dati del repeater
        $referentsData = $data['referents'] ?? [];
        unset($data['referents']);

        // 2. Aggiorno il client
        $client->update($data);

        // 3. Gestisco i referenti
        $processedIds = [];
        
        foreach ($referentsData as $referentData) {
            // Se ha un ID, lo aggiorniamo
            if (!empty($referentData['id'])) {
                $referent = Referent::find($referentData['id']);
                if ($referent && $referent->client_id === $client->id) {
                    $referent->update($referentData);
                    $processedIds[] = $referent->id;
                }
            } else {
                // Creiamo un nuovo referente
                $referentData['client_id'] = $client->id;
                $newReferent = Referent::create($referentData);
                $processedIds[] = $newReferent->id;
            }
        }

        // 4. Opzionale: elimina referenti rimossi dal form
        Referent::where('client_id', $client->id)
            ->whereNotIn('id', $processedIds)
            ->delete();

        // 5. Notifica di successo
        Notification::make()
            ->title('Cliente aggiornato con successo')
            ->success()
            ->send();
    }
}
