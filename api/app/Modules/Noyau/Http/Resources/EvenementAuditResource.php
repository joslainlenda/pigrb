<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\EvenementAudit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma EvenementAudit. */
class EvenementAuditResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly EvenementAudit $evenement)
    {
        parent::__construct($evenement);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {

        return [
            'id' => $this->evenement->id,
            'horodatage' => $this->evenement->horodatage->toIso8601ZuluString('microsecond'),
            'compte' => $this->evenement->compte?->identifiant,
            'action' => $this->evenement->action,
            'objet_type' => $this->evenement->objet_type,
            'objet_uuid' => $this->evenement->objet_uuid,
            'avant' => $this->evenement->avant,
            'apres' => $this->evenement->apres,
            'ip' => $this->evenement->ip,
        ];
    }
}
