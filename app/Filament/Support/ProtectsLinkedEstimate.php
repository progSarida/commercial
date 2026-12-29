<?php

namespace App\Filament\Support;

use App\Enums\OutcomeType;
use App\Models\Estimate;
use App\Services\RecordLocks;
use Filament\Notifications\Notification;

/**
 * Per le pagine di modifica di chiamate, scadenze e visite [Ticket 333].
 * Salvando un contatto con esito diverso da "Preventivo", Contact::updated cancella il preventivo nato da quel
 * contatto: se il preventivo è in modifica da un altro utente il salvataggio viene rifiutato.
 */
trait ProtectsLinkedEstimate
{
    protected function beforeSave(): void
    {
        // esito dopo il salvataggio: quello del form se il campo c'è (chiamate, visite), altrimenti quello attuale (scadenze)
        $outcome = array_key_exists('outcome_type', $this->data)
            ? $this->data['outcome_type']
            : $this->getRecord()->outcome_type?->value;

        if ($outcome === OutcomeType::ESTIMATE->value) {
            return;
        }

        $estimate = Estimate::where('contact_id', $this->getRecord()->getKey())->first();

        if ($estimate && ($lock = RecordLocks::lockedByOther($estimate))) {
            Notification::make()
                ->title('Modifiche non salvate')
                ->body('Il preventivo collegato è ' . lcfirst(RecordLocks::reason($lock)) . ': con questo esito verrebbe eliminato. Riprova quando è libero o lascia l\'esito "Preventivo".')
                ->danger()
                ->persistent()
                ->send();

            $this->halt();
        }
    }
}
