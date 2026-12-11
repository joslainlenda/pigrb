<?php

namespace App\Modules\Pigrb\Console;

use App\Modules\Pigrb\Alertes\ControleAlertes;
use Illuminate\Console\Command;

/** Tâche quotidienne : contrôle des règles d'alerte actives et notification des nouvelles alertes. */
class ControlerAlertes extends Command
{
    protected $signature = 'pigrb:controler-alertes';

    protected $description = 'Contrôle les règles d\'alerte PIGRB, crée les nouvelles alertes et lève celles dont la situation a disparu';

    public function handle(ControleAlertes $controle): int
    {
        $b = $controle->executer();
        $this->info("Règles contrôlées : {$b['regles']} · situations relevées : {$b['detectees']} · nouvelles alertes : {$b['nouvelles']} (dont {$b['critiques']} critiques) · levées : {$b['levees']}");

        return self::SUCCESS;
    }
}
