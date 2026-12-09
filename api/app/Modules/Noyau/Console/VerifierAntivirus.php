<?php

namespace App\Modules\Noyau\Console;

use App\Modules\Noyau\Documents\Antivirus;
use App\Modules\Noyau\Documents\AntivirusDeveloppement;
use App\Modules\Noyau\Documents\AntivirusIndisponible;
use Illuminate\Console\Command;

/**
 * Contrôle de déploiement : l'antivirus répond-il, et détecte-t-il le fichier de test EICAR
 * (chaîne inoffensive reconnue par tous les antivirus) ? Échoue sinon.
 */
class VerifierAntivirus extends Command
{
    protected $signature = 'noyau:verifier-antivirus';

    protected $description = 'Vérifie que l\'antivirus répond et détecte le fichier de test EICAR';

    public function handle(Antivirus $antivirus): int
    {
        if ($antivirus instanceof AntivirusDeveloppement) {
            $this->warn('Pilote « developpement » : aucune analyse réelle (poste local seulement).');

            return self::FAILURE;
        }

        // Assemblée ici pour que le fichier source lui-même ne soit pas signalé.
        $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

        try {
            $sainOk = $antivirus->estSain('Fichier de contrôle PIGRB, sans danger.');
            $eicarDetecte = ! $antivirus->estSain($eicar);
        } catch (AntivirusIndisponible $e) {
            $this->error('Antivirus injoignable : '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $sainOk || ! $eicarDetecte) {
            $this->error('Réponse incohérente : fichier sain '.($sainOk ? 'accepté' : 'refusé').', EICAR '.($eicarDetecte ? 'détecté' : 'non détecté').'.');

            return self::FAILURE;
        }

        $this->info('Antivirus opérationnel : fichier sain accepté, EICAR détecté.');

        return self::SUCCESS;
    }
}
