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
     * Invalide les jetons encore valides du compte, en crée un nouveau et l'envoie à l'agent.
     * Renvoie le lien (affiché seulement par la commande d'amorçage).
     */
    public function envoyerLien(CompteUtilisateur $compte, TypeJeton $type): string
    {
        $compte->jetons()->whereNull('utilise_le')->where('expire_le', '>', now())->update(['expire_le' => now()]);

        $jeton = Str::random(64);
        $compte->jetons()->create([
            'type' => $type,
            'empreinte' => JetonCompte::empreinte($jeton),
            'expire_le' => now()->addHours(JetonCompte::HEURES_DE_VALIDITE),
            'cree_par' => auth()->id(),
        ]);

        $base = config('app.frontend_url');
        $lien = (is_string($base) ? rtrim($base, '/') : '').'/activation?jeton='.$jeton;

        $agent = $compte->agent;
        if ($agent->email !== null) {
            Mail::to($agent->email)->send(new LienCompte($type, $agent->nomComplet(), $compte->identifiant, $lien));
        }

        return $lien;
    }
}
