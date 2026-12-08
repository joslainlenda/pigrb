<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Referentiels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ValeurReferentiel
 */
class ValeurReferentielResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ValeurReferentiel $valeur */
        $valeur = $this->resource;
        $table = str_replace('reference.', '', $valeur->getTable());

        $attributs = [];
        foreach (Referentiels::ATTRIBUTS[$table] ?? [] as $colonne) {
            $attributs[$colonne] = $valeur->getAttribute($colonne);
        }

        return [
            'code' => $valeur->code,
            'libelle' => $valeur->libelle,
            'ordre' => $valeur->ordre,
            'actif' => $valeur->actif,
            'attributs' => (object) $attributs,
        ];
    }
}
