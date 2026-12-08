<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Renseigne les colonnes communes (cree_par, modifie_le, modifie_par) et incrémente
 * « version » à chaque modification, pour le verrou optimiste (ETag / If-Match).
 *
 * @mixin Model
 */
trait AvecColonnesAudit
{
    public static function bootAvecColonnesAudit(): void
    {
        static::creating(function (Model $modele): void {
            $modele->setAttribute('cree_par', $modele->getAttribute('cree_par') ?? Auth::id());
        });

        static::updating(function (Model $modele): void {
            $modele->setAttribute('modifie_le', now());
            $modele->setAttribute('modifie_par', Auth::id());
            $version = $modele->getOriginal('version');
            $modele->setAttribute('version', (is_numeric($version) ? (int) $version : 0) + 1);
        });
    }

    public function initializeAvecColonnesAudit(): void
    {
        $this->timestamps = false;
    }
}
