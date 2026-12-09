<?php

namespace App\Modules\Noyau\Http\Resources;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentElementRemuneration;
use App\Modules\Noyau\Models\AgentTransfert;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Support\Matricule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma Agent : fiche complète. Les blocs famille, rémunération et comptes bancaires ne sont
 * présents que si le demandeur a noyau.agent.consulter_sensible sur la structure de l'agent.
 */
class AgentResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(private readonly Agent $agent, private readonly bool $sensible = false)
    {
        parent::__construct($this->agent);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $agent = $this->agent;
        $affectation = $agent->affectationEnCours;

        $fiche = [...AgentResumeResource::donnees($agent, $request),
            'identite' => [
                'nom' => $agent->nom,
                'postnom' => $agent->postnom,
                'prenom' => $agent->prenom,
                'sexe' => $agent->sexe,
                'date_naissance' => $agent->date_naissance?->toDateString(),
                'ville_naissance' => $agent->ville_naissance,
                'pays_naissance' => $agent->pays_naissance,
                'telephone' => self::telephone($agent->telephone),
                'email' => $agent->email,
                'adresse' => $agent->adresse,
            ],
            'administratif' => [
                'matricule' => Matricule::formater($agent->matricule),
                'matricule_statut' => $agent->matricule_statut,
                'date_arrete_admission' => $agent->date_arrete_admission?->toDateString(),
                'grade_engagement_code' => Agent::code('grade', $agent->grade_engagement_id),
                'reference_arrete_admission' => $agent->reference_arrete_admission,
                'grade_actuel_code' => $agent->codeGrade(),
                'reference_avancement_grade' => $agent->reference_avancement_grade,
            ],
            'formation' => [
                'niveau_etudes_code' => Agent::code('niveau_etudes', $agent->niveau_etudes_id),
                'domaine_etudes' => $agent->domaine_etudes,
                'formation_complementaire' => $agent->formation_complementaire,
                'besoin_formation' => $agent->besoin_formation,
                'domaine_formation_souhaite' => $agent->domaine_formation_souhaite,
            ],
            'position' => [
                'position_administrative_code' => Agent::code('position_administrative', $agent->position_administrative_id),
            ],
            'affectation_en_cours' => $affectation === null ? null : self::affectation($affectation, $request),
            'photo_uuid' => $agent->photo?->uuid,
            'statut_date' => $agent->statut_date?->toDateString(),
            'compte_utilisateur' => $agent->compte === null ? null : [
                'uuid' => $agent->compte->uuid,
                'identifiant' => $agent->compte->identifiant,
                'statut' => $agent->compte->statut->value,
            ],
        ];

        if ($this->sensible) {
            $fiche['famille'] = self::famille($agent);
            $fiche['remuneration'] = self::remuneration($agent);
            $fiche['comptes_bancaires'] = $agent->comptesBancaires->map(fn (AgentCompteBancaire $c) => self::compteBancaire($c))->all();
        }

        return $fiche;
    }

    /** @return array<string, mixed> */
    public static function affectation(AgentAffectation $affectation, Request $request): array
    {
        return [
            'structure' => (new StructureResumeResource($affectation->structure))->resolve($request),
            'reference_commission' => $affectation->reference_commission,
            'date_commission' => $affectation->date_commission?->toDateString(),
            'date_debut' => $affectation->date_debut->toDateString(),
            'date_fin' => $affectation->date_fin?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function transfert(AgentTransfert $transfert): array
    {
        return [
            'uuid' => $transfert->uuid,
            'reference_arrete' => $transfert->reference_arrete,
            'date_arrete' => $transfert->date_arrete?->toDateString(),
            'commentaire' => $transfert->commentaire,
        ];
    }

    /** @return array<string, mixed> */
    public static function famille(Agent $agent): array
    {
        return [
            'etat_civil_code' => Agent::code('etat_civil', $agent->etat_civil_id),
            'nom_conjoint' => $agent->nom_conjoint,
            'contact_famille' => self::telephone($agent->contact_famille),
            'nombre_enfants' => $agent->nombre_enfants,
            'enfants' => $agent->enfants->map(fn ($e) => [
                'nom_complet' => $e->nom_complet,
                'date_naissance' => $e->date_naissance?->toDateString(),
            ])->all(),
        ];
    }

    /**
     * Un élément par type actif du référentiel ; sans ligne en cours, l'élément n'est pas perçu.
     *
     * @return list<array<string, mixed>>
     */
    public static function remuneration(Agent $agent): array
    {
        $enCours = $agent->elementsEnCours->keyBy('type_id');

        return array_values(ValeurReferentiel::de('type_element_remuneration')->where('actif', true)->orderBy('ordre')->get()
            ->map(function (ValeurReferentiel $type) use ($enCours): array {
                /** @var AgentElementRemuneration|null $ligne */
                $ligne = $enCours->get($type->id);

                return [
                    'type_code' => $type->code,
                    'libelle' => $type->libelle,
                    'percu' => $ligne->percu ?? false,
                    'depuis' => $ligne?->date_debut->toDateString(),
                ];
            })->all());
    }

    /** @return array<string, mixed> */
    public static function compteBancaire(AgentCompteBancaire $compte): array
    {
        return [
            'uuid' => $compte->uuid,
            'banque' => Agent::code('banque', $compte->banque_id),
            'numero_masque' => $compte->numeroMasque(),
            'principal' => $compte->principal,
            'date_debut' => $compte->date_debut->toDateString(),
            'date_fin' => $compte->date_fin?->toDateString(),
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
