<?php

namespace App\Providers;

use App\Http\Middleware\CheckDbSession;
use App\Responses\SsoLogoutResponse;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\ServiceProvider;
use Filament\Http\Responses\Auth\LogoutResponse;
use Illuminate\Support\Facades\Config;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(LogoutResponse::class, SsoLogoutResponse::class);
        // Filament::serving(function () {
        //     foreach (Filament::getPanels() as $panel) {
        //         $panel->middleware([
        //             CheckDbSession::class, // Applicazione diretta
        //         ]);
        //     }
        // });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ->disabledWhenRecordLocked(): pulsante disabilitato, con il motivo nel tooltip, se il record è in modifica da un altro utente [Ticket 333]
        // anche sulle azioni massive; $extraReason: altro motivo di blocco, ricevuto il record
        foreach ([\Filament\Actions\Action::class, \Filament\Tables\Actions\Action::class, \Filament\Tables\Actions\BulkAction::class] as $actionClass) {
            $actionClass::macro('disabledWhenRecordLocked', function (?\Closure $extraReason = null) {
                return \App\Services\RecordLocks::guardAction($this, $extraReason);
            });
        }

        FileUpload::configureUsing(function (FileUpload $component): void {

                $diskName = $component->getDiskName() ?? Config::get('filesystems.default');
                $diskConfig = Config::get("filesystems.disks.{$diskName}");

                if (
                    $diskConfig &&
                    ($diskConfig['driver'] ?? '') === 's3' &&
                    empty($diskConfig['url'])
                ) {
                    $component->visibility('private');
                }
            });
    }
}
