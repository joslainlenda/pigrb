<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Models\DemandeEnregistrement;

/** Numéro de suivi remis au demandeur : DE-AAAA-XXXX-XXXX, sans caractères ambigus (0/O, 1/I). */
final class NumeroSuivi
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public static function generer(): string
    {
        do {
            $numero = sprintf('DE-%s-%s-%s', now('Africa/Kinshasa')->format('Y'), self::bloc(), self::bloc());
        } while (DemandeEnregistrement::query()->where('numero_suivi', $numero)->exists());

        return $numero;
    }

    public static function normaliser(string $saisie): string
    {
        return strtoupper(preg_replace('/\s+/', '', $saisie) ?? '');
    }

    private static function bloc(): string
    {
        $bloc = '';
        for ($i = 0; $i < 4; $i++) {
            $bloc .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $bloc;
    }
}
