<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\AttributionRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Attribution. */
class AttributionResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly AttributionRole $attribution)
    {
        parent::__construct($attribution);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {

        return [
            'uuid' => $this->attribution->uuid,
            'role' => $this->attribution->role->code,
            'role_libelle' => $this->attribution->role->libelle,
            'perimetre' => (new StructureResumeResource($this->attribution->structure))->resolve($request),
            'inclut_sous_structures' => $this->attribution->inclut_sous_structures,
            'date_debut' => $this->attribution->date_debut->toDateString(),
            'date_fin' => $this->attribution->date_fin?->toDateString(),
            'attribue_par' => $this->attribution->attribuePar?->agent->nomComplet() ?? 'Système',
            'motif' => $this->attribution->motif,
        ];
    }
}
