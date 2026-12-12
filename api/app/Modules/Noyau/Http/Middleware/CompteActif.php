<?php

namespace App\Modules\Noyau\Http\Middleware;

use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\CompteUtilisateur;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ferme la session d'un compte qui n'est plus ACTIF (désactivé ou révoqué entre-temps) :
 * c'est ce qui rend effective la fermeture des sessions ouvertes. Note aussi la dernière
 * activité du compte, pour la liste des utilisateurs connectés.
 */
class CompteActif
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $compte = $request->user();

        if (! $compte instanceof CompteUtilisateur || $compte->statut !== StatutCompte::Actif) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
            }

            throw new AuthenticationException;
        }

        // Dernière activité (liste des connectés), au plus une écriture par minute.
        if ($compte->derniere_activite_le === null || $compte->derniere_activite_le->lessThan(now()->subMinute())) {
            CompteUtilisateur::query()->whereKey($compte->id)->update(['derniere_activite_le' => now()]);
        }

        return $next($request);
    }
}
