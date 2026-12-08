<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Connexion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Connexion. */
class ConnexionResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Connexion $connexion)
    {
        parent::__construct($connexion);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'horodatage' => $this->connexion->horodatage->toIso8601ZuluString(),
            'resultat' => $this->connexion->resultat->value,
            'ip' => $this->connexion->ip,
            'navigateur' => $this->connexion->navigateur,
        ];
    }
}
