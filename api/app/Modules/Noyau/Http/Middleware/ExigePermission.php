<?php

namespace App\Modules\Noyau\Http\Middleware;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie que le compte détient au moins une des permissions (x-permission du contrat),
 * sur au moins une structure. Le contrôle fin du périmètre se fait dans les contrôleurs.
 * Usage : ->middleware('permission:noyau.compte.consulter') ou 'permission:a|b'.
 */
class ExigePermission
{
    public function __construct(private readonly Autorisation $autorisation) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $compte = $request->user();
        if (! $compte instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        foreach (explode('|', $permissions) as $permission) {
            if ($this->autorisation->possede($compte, $permission)) {
                return $next($request);
            }
        }

        throw new AuthorizationException;
    }
}
