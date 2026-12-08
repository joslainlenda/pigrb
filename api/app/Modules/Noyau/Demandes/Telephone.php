<?php

namespace App\Modules\Noyau\Demandes;

/** Numéro congolais : saisie libre, stocké « +243XXXXXXXXX », restitué « +243 XXX XXX XXX ». */
final class Telephone
{
    public static function normaliser(string $saisie): ?string
    {
        $chiffres = preg_replace('/[\s.\-()\/]+/', '', $saisie) ?? '';
        $chiffres = match (true) {
            str_starts_with($chiffres, '+243') => substr($chiffres, 4),
            str_starts_with($chiffres, '00243') => substr($chiffres, 5),
            str_starts_with($chiffres, '243') && strlen($chiffres) === 12 => substr($chiffres, 3),
            str_starts_with($chiffres, '0') && strlen($chiffres) === 10 => substr($chiffres, 1),
            default => $chiffres,
        };

        return preg_match('/^[1-9][0-9]{8}$/', $chiffres) === 1 ? '+243'.$chiffres : null;
    }

    public static function formater(?string $telephone): ?string
    {
        if ($telephone === null || strlen($telephone) !== 13) {
            return $telephone;
        }

        return '+243 '.substr($telephone, 4, 3).' '.substr($telephone, 7, 3).' '.substr($telephone, 10, 3);
    }
}
