<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Support\Matricule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma AgentResume. Charger au préalable affectationEnCours.structure et compte.
 */
class AgentResumeResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Agent $agent)
    {
        parent::__construct($this->agent);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return self::donnees($this->agent, $request);
    }

    /** @return array<string, mixed> */
    public static function donnees(Agent $agent, Request $request): array
    {
        $structure = $agent->affectationEnCours?->structure;

        return [
            'uuid' => $agent->uuid,
            'matricule' => Matricule::formater($agent->matricule),
            'nom_complet' => $agent->nomComplet(),
            'grade' => $agent->codeGrade(),
            'bureau' => $structure ? (new StructureResumeResource($structure))->resolve($request) : null,
            'statut' => $agent->statut->value,
            'a_un_compte' => $agent->compte !== null,
        ];
    }
}
