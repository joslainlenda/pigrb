<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Structure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma StructureResume. */
class StructureResumeResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Structure $structure)
    {
        parent::__construct($structure);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->structure->uuid,
            'type' => $this->structure->type->value,
            'code' => $this->structure->code,
            'libelle' => $this->structure->libelle,
        ];
    }
}
