<?php

namespace App\Modules\Noyau\Console;

use App\Modules\Noyau\Demandes\EcheancesDemandes;
use Illuminate\Console\Command;

/** Tâche quotidienne : clôture à 20 jours, purge à 3 mois, puis alerte à 10 jours. */
class EcheancesDemandesCommande extends Command
{
    protected $signature = 'noyau:echeances-demandes';

    protected $description = 'Applique les délais des demandes d\'enregistrement (clôture, purge, alerte)';

    public function handle(EcheancesDemandes $echeances): int
    {
        $closes = $echeances->cloturer();
        $purgees = $echeances->purger();
        $alertes = $echeances->alerter();
        $this->info("Demandes closes : {$closes} · purgées : {$purgees} · alertes envoyées : {$alertes}");

        return self::SUCCESS;
    }
}
