<?php

namespace App\Modules\Noyau\Reprise;

/**
 * Suit, ligne après ligne, si l'on est dans une chaîne SQL entre apostrophes, pour savoir
 * quand une instruction se termine (point-virgule hors chaîne en fin de ligne).
 */
final class EtatGuillemets
{
    private bool $dansChaine = false;

    public function termine(string $ligne): bool
    {
        $n = strlen($ligne);
        for ($i = 0; $i < $n; $i++) {
            $c = $ligne[$i];
            if ($this->dansChaine && $c === '\\') {
                $i++;
            } elseif ($c === "'") {
                $this->dansChaine = ! $this->dansChaine;
            }
        }

        return ! $this->dansChaine && str_ends_with(rtrim($ligne), ';');
    }
}
