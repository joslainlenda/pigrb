<?php

namespace App\Modules\Noyau\Documents;

/**
 * Analyse antivirus d'un fichier reçu. Renvoie true si le fichier est sain, false s'il est infecté ;
 * lève AntivirusIndisponible si l'analyse n'a pas pu se faire (le fichier reste alors en attente).
 */
interface Antivirus
{
    public function estSain(string $contenu): bool;
}
