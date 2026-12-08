<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Support\Matricule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Agent, fiche simplifiée du module « Utilisateurs et accès » :
 * les blocs famille, rémunération et comptes bancaires viendront avec le module 3.
 */
class AgentResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Agent $agent)
    {
        parent::__construct($this->agent);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $affectation = $this->agent->affectationEnCours;

        return [...AgentResumeResource::donnees($this->agent, $request),
            'identite' => [
                'nom' => $this->agent->nom,
                'postnom' => $this->agent->postnom,
                'prenom' => $this->agent->prenom,
                'sexe' => $this->agent->sexe,
                'date_naissance' => $this->agent->date_naissance?->toDateString(),
                'ville_naissance' => $this->agent->ville_naissance,
                'pays_naissance' => $this->agent->pays_naissance,
                'telephone' => self::telephone($this->agent->telephone),
                'email' => $this->agent->email,
                'adresse' => $this->agent->adresse,
            ],
            'administratif' => [
                'matricule' => Matricule::formater($this->agent->matricule),
                'matricule_statut' => $this->agent->matricule_statut,
                'grade_actuel_code' => $this->agent->codeGrade(),
            ],
            'affectation_en_cours' => $affectation === null ? null : [
                'structure' => (new StructureResumeResource($affectation->structure))->resolve($request),
                'reference_commission' => $affectation->reference_commission,
                'date_commission' => $affectation->date_commission?->toDateString(),
                'date_debut' => $affectation->date_debut->toDateString(),
                'date_fin' => $affectation->date_fin?->toDateString(),
            ],
            'statut_date' => $this->agent->statut_date?->toDateString(),
            'compte_utilisateur' => $this->agent->compte === null ? null : [
                'uuid' => $this->agent->compte->uuid,
                'identifiant' => $this->agent->compte->identifiant,
                'statut' => $this->agent->compte->statut->value,
            ],
        ];
    }

    /** +243XXXXXXXXX → « +243 XXX XXX XXX ». */
    public static function telephone(?string $numero): ?string
    {
        if ($numero === null || preg_match('/^\+243([0-9]{3})([0-9]{3})([0-9]{3})$/', $numero, $m) !== 1) {
            return $numero;
        }

        return "+243 {$m[1]} {$m[2]} {$m[3]}";
    }
}
