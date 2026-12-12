<?php

namespace App\Modules\Noyau\Acces;

use App\Modules\Noyau\Enums\TypeJeton;
use App\Modules\Noyau\Mail\LienCompte;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\JetonCompte;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Émission des liens d'activation et de réinitialisation.
 */
final class GestionComptes
{
    /**
     * Invalide les jetons encore valides du compte, en crée un nouveau et l'envoie à l'agent
     * (courriel s'il en a un). Renvoie le lien, remis aussi en code QR par l'écran des comptes.
     */
    public function envoyerLien(CompteUtilisateur $compte, TypeJeton $type): string
    {
        return $this->emettre($compte, $type)['url'];
    }

    /**
     * Comme envoyerLien, avec ce que l'écran des comptes affiche : le code QR à faire scanner
     * par l'agent, l'échéance et l'envoi éventuel par courriel (12/12/2026).
     *
     * @return array{url: string, qr: string, expire_le: string, courriel: bool}
     */
    public function emettre(CompteUtilisateur $compte, TypeJeton $type): array
    {
        $compte->jetons()->whereNull('utilise_le')->where('expire_le', '>', now())->update(['expire_le' => now()]);

        $jeton = Str::random(64);
        $expire = now()->addHours(JetonCompte::HEURES_DE_VALIDITE);
        $compte->jetons()->create([
            'type' => $type,
            'empreinte' => JetonCompte::empreinte($jeton),
            'expire_le' => $expire,
            'cree_par' => auth()->id(),
        ]);

        $base = config('app.frontend_url');
        $lien = (is_string($base) ? rtrim($base, '/') : '').'/activation?jeton='.$jeton;

        $agent = $compte->agent;
        if ($agent->email !== null) {
            Mail::to($agent->email)->send(new LienCompte($type, $agent->nomComplet(), $compte->identifiant, $lien));
        }

        return [
            'url' => $lien,
            'qr' => CodeQr::svg($lien),
            'expire_le' => $expire->utc()->toIso8601ZuluString(),
            'courriel' => $agent->email !== null,
        ];
    }
}
