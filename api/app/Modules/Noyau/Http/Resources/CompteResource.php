<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Schéma Compte. */
class CompteResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly CompteUtilisateur $compte)
    {
        parent::__construct($compte);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $this->compte->loadMissing(['agent.affectationEnCours.structure', 'agent.compte']);

        $enCours = AttributionRole::query()
            ->where('compte_id', $this->compte->id)
            ->enVigueur(Dates::aujourdhui())
            ->with(['role', 'structure', 'attribuePar.agent'])
            ->orderBy('date_debut')
            ->get();

        return [
            'uuid' => $this->compte->uuid,
            'identifiant' => $this->compte->identifiant,
            'agent' => (new AgentResumeResource($this->compte->agent))->resolve($request),
            'statut' => $this->compte->statut->value,
            'mfa_active' => $this->compte->mfa_active,
            'derniere_connexion_le' => $this->compte->derniere_connexion_le?->toIso8601ZuluString(),
            'derniere_activite_le' => $this->compte->derniere_activite_le?->toIso8601ZuluString(),
            'en_ligne' => $this->compte->enLigne(),
            'attributions_en_cours' => AttributionResource::collection($enCours)->resolve($request),
        ];
    }
}
