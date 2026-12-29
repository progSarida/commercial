<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menù ad albero [Ticket 301]: popola il menù standard dei due pannelli con la struttura di oggi
 * (stessi gruppi, stesse pagine, stesso ordine), così al rilascio la barra laterale non cambia.
 * Le pagine oggi nascoste (es. Tender, che ha shouldRegisterNavigation() a false) non vengono inserite:
 * restano tra le 'non collocate' di 'Organizza menù'.
 */
return new class extends Migration
{
    /**
     * Struttura iniziale: chiave stringa = cartella, valore stringa = classe della pagina
     */
    private const MENUS = [
        'user' => [
            'Filament\Pages\Dashboard',
            'Gestione' => [
                'App\Filament\User\Resources\BiddingResource',
                'App\Filament\User\Resources\PrefecturalDecreeResource',
            ],
            'Contatti' => [
                'App\Filament\User\Resources\DeadlineResource',
                'App\Filament\User\Resources\CallResource',
                'App\Filament\User\Resources\VisitResource',
                'App\Filament\User\Resources\EstimateResource',
            ],
            'Clienti' => [
                'App\Filament\User\Resources\ClientResource',
            ],
        ],
        'admin' => [
            'Filament\Pages\Dashboard',
            'Parametri' => [
                'App\Filament\Pages\OrganizeMenu',
            ],
            'Tabelle' => [
                'App\Filament\Resources\UserResource',
                'App\Filament\Resources\BiddingTypeResource',
                'App\Filament\Resources\BiddingStateResource',
                'App\Filament\Resources\BiddingDataSourceResource',
                'App\Filament\Resources\BiddingAdjudicationTypeResource',
                'App\Filament\Resources\ServiceTypeResource',
                'App\Filament\Resources\CityResource',
                'App\Filament\Resources\ProvinceResource',
                'App\Filament\Resources\RegionResource',
                'App\Filament\Resources\StateResource',
            ],
            'Filament Shield' => [
                'BezhanSalleh\FilamentShield\Resources\RoleResource',
            ],
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::MENUS as $panel => $nodes) {
            $this->insertNodes($panel, $nodes, null);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('menu_nodes')->whereNull('company_id')->delete();                                         // i nodi interni seguono le cartelle (cascade)
    }

    private function insertNodes(string $panel, array $nodes, ?int $parentId): void
    {
        $order = 0;
        $now = now();

        foreach ($nodes as $key => $value) {
            $order++;

            if (is_array($value)) {                                                                         // cartella con i suoi nodi
                $folderId = DB::table('menu_nodes')->insertGetId([
                    'panel' => $panel,
                    'company_id' => null,
                    'parent_id' => $parentId,
                    'type' => 'folder',
                    'title' => $key,
                    'item' => null,
                    'order' => $order,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $this->insertNodes($panel, $value, $folderId);

                continue;
            }

            DB::table('menu_nodes')->insert([                                                               // pagina
                'panel' => $panel,
                'company_id' => null,
                'parent_id' => $parentId,
                'type' => 'item',
                'title' => null,
                'item' => $value,
                'order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
