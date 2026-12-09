<?php

namespace App\Modules\Noyau\Documents;

use RuntimeException;

/**
 * Poste de développement sans ClamAV : déclare les fichiers sains pour pouvoir afficher les photos.
 * Refusé hors des environnements local et testing.
 */
final class AntivirusDeveloppement implements Antivirus
{
    public function estSain(string $contenu): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Le pilote antivirus « developpement » est interdit hors du poste de développement.');
        }

        return true;
    }
}
