<?php

namespace App\Modules\Noyau\Support;

/**
 * Matricule : 6 ou 7 chiffres, stocké sans espace, restitué « XXX XXX » ou « X XXX XXX ».
 */
final class Matricule
{
    /** Retire les espaces ; renvoie null si la saisie n'est pas un matricule valide. */
    public static function normaliser(string $saisie): ?string
    {
        $chiffres = preg_replace('/\s+/', '', $saisie) ?? '';

        return preg_match('/^[0-9]{6,7}$/', $chiffres) === 1 ? $chiffres : null;
    }

    public static function formater(?string $matricule): ?string
    {
        if ($matricule === null) {
            return null;
        }

        return strlen($matricule) === 7
            ? substr($matricule, 0, 1).' '.substr($matricule, 1, 3).' '.substr($matricule, 4, 3)
            : substr($matricule, 0, 3).' '.substr($matricule, 3, 3);
    }

    /** Identifiant de connexion : le matricule, ou NU-<numéro interne> pour un agent sans matricule. */
    public static function identifiant(?string $matricule, int $agentId): string
    {
        return $matricule ?? 'NU-'.str_pad((string) $agentId, 6, '0', STR_PAD_LEFT);
    }

    /** Normalise un identifiant saisi à la connexion (espaces retirés, majuscules). */
    public static function normaliserIdentifiant(string $saisie): string
    {
        return strtoupper(preg_replace('/\s+/', '', $saisie) ?? '');
    }
}
