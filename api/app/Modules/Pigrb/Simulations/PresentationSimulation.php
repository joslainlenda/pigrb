<?php

namespace App\Modules\Pigrb\Simulations;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Donnees\PresentationDonnees;
use App\Modules\Pigrb\Models\Coefficient;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\Simulation;
use App\Modules\Pigrb\Models\SimulationChoc;
use App\Modules\Pigrb\Models\SimulationHistorique;
use App\Modules\Pigrb\Models\SimulationHypothese;
use App\Modules\Pigrb\Models\SimulationResultat;
use App\Modules\Pigrb\Models\SimulationVersion;
use App\Modules\Pigrb\Models\VariableEconomique;

/** Représentations JSON des modèles et des simulations (contrat pigrb, étape 5f). */
final class PresentationSimulation
{
    public function __construct(
        private readonly CycleSimulation $cycle,
        private readonly PresentationDonnees $donnees,
    ) {}

    /** @return array<string, mixed> */
    public function modele(ModeleSimulation $m, bool $avecCoefficients): array
    {
        $resume = [
            'uuid' => $m->uuid,
            'code' => $m->code,
            'libelle' => $m->libelle,
            'description' => $m->description,
            'agregation' => $m->agregation,
            'statut' => $m->statut,
            'nombre_coefficients' => is_numeric($m->getAttribute('coefficients_count')) ? (int) $m->getAttribute('coefficients_count') : $m->coefficients()->count(),
            'modifie_le' => ($m->modifie_le ?? $m->cree_le)->utc()->toIso8601ZuluString(),
        ];
        if (! $avecCoefficients) {
            return $resume;
        }
        $m->loadMissing(['coefficients.variableSource', 'coefficients.variableCible', 'auteur.agent', 'modificateur.agent']);

        return $resume + [
            'auteur' => $m->auteur?->agent->nomComplet(),
            'modifie_par' => $m->modificateur?->agent->nomComplet(),
            'coefficients' => $m->coefficients->map(fn (Coefficient $c) => [
                'uuid' => $c->uuid,
                'variable_source' => $c->variableSource->code,
                'variable_cible' => $c->variableCible->code,
                'type' => $c->type,
                'valeur' => (float) $c->valeur,
                'retard' => $c->retard,
                'justification' => $c->justification,
                'origine' => $c->source,
                'statut' => $c->statut,
            ])->values()->all(),
            'version' => $m->version,
        ];
    }

    /** @return array<string, mixed> */
    public function resume(Simulation $s): array
    {
        $s->loadMissing(['modele', 'auteur.agent']);
        $derniere = $s->relationLoaded('versions') ? $s->versions->first() : $s->versions()->first();

        return [
            'uuid' => $s->uuid,
            'reference' => $s->reference,
            'intitule' => $s->intitule,
            'type' => $s->type,
            'modele' => ['code' => $s->modele->code, 'libelle' => $s->modele->libelle],
            'annee_debut' => $s->annee_debut,
            'annee_fin' => $s->annee_fin,
            'statut' => $s->statut,
            'a_executer' => $s->a_executer,
            'derniere_execution' => $derniere?->executee_le->utc()->toIso8601ZuluString(),
            'nombre_versions' => $s->relationLoaded('versions') ? $s->versions->count() : $s->versions()->count(),
            'auteur' => $s->auteur?->agent->nomComplet(),
            'cree_le' => $s->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Simulation $s, CompteUtilisateur $moi, ?SimulationVersion $affichee): array
    {
        $s->loadMissing(['chocs.variable', 'hypotheses.variable', 'risques', 'versions.executant.agent', 'historique.acteur.agent', 'decideur.agent', 'versionValidee']);
        $affichee ??= $s->versionValidee ?? $s->versions->first();

        return $this->resume($s) + [
            'description' => $s->description,
            'chocs' => $s->chocs->map(fn (SimulationChoc $c) => [
                'uuid' => $c->uuid,
                'variable' => $c->variable->code,
                'mode' => $c->mode,
                'valeur' => (float) $c->valeur,
                'profil' => $c->profil,
                'annee_debut' => $c->annee_debut,
                'annee_fin' => $c->annee_fin,
                'commentaire' => $c->commentaire,
            ])->values()->all(),
            'hypotheses' => $s->hypotheses->map(fn (SimulationHypothese $h) => [
                'uuid' => $h->uuid,
                'variable' => $h->variable->code,
                'annee' => $h->annee,
                'valeur' => (float) $h->valeur,
                'justification' => $h->justification,
            ])->values()->all(),
            'risques' => $s->risques->map(fn (FicheRisque $f) => ['uuid' => $f->uuid, 'reference' => $f->reference, 'intitule' => $f->intitule])->values()->all(),
            'soumise_le' => $s->soumise_le?->utc()->toIso8601ZuluString(),
            'decide_par' => $s->decideur?->agent->nomComplet(),
            'decide_le' => $s->decide_le?->utc()->toIso8601ZuluString(),
            'motif' => $s->motif,
            'version_validee' => $s->versionValidee?->numero,
            'versions' => $s->versions->map(fn (SimulationVersion $v) => [
                'numero' => $v->numero,
                'executee_le' => $v->executee_le->utc()->toIso8601ZuluString(),
                'executee_par' => $v->executant?->agent->nomComplet(),
                'non_calculables' => $v->non_calculables,
            ])->values()->all(),
            'resultats' => $affichee === null ? null : $this->version($affichee),
            'historique' => $s->historique->map(fn (SimulationHistorique $h) => [
                'action' => $h->action,
                'statut_avant' => $h->statut_avant,
                'statut_apres' => $h->statut_apres,
                'commentaire' => $h->commentaire,
                'acteur' => $h->acteur?->agent->nomComplet(),
                'horodatage' => $h->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'actions' => $this->cycle->actions($moi, $s),
            'version' => $s->version,
        ];
    }

    /**
     * Version figée : paramètres copiés à l'exécution, résultats par variable et indicateurs.
     *
     * @return array<string, mixed>
     */
    public function version(SimulationVersion $v): array
    {
        $v->loadMissing(['resultats.variable', 'executant.agent']);
        $parVariable = [];
        foreach ($v->resultats as $r) {
            $parVariable[$r->variable->code] ??= ['variable' => $this->donnees->variable($r->variable), 'annees' => []];
            $parVariable[$r->variable->code]['annees'][] = $this->resultat($r);
        }

        return [
            'numero' => $v->numero,
            'executee_le' => $v->executee_le->utc()->toIso8601ZuluString(),
            'executee_par' => $v->executant?->agent->nomComplet(),
            'non_calculables' => $v->non_calculables,
            'parametres' => $v->parametres,
            'variables' => array_values($parVariable),
            'indicateurs' => $v->indicateurs,
        ];
    }

    /** @return array<string, mixed> */
    public function variable(VariableEconomique $v): array
    {
        return $this->donnees->variable($v);
    }

    /** @return array<string, mixed> */
    private function resultat(SimulationResultat $r): array
    {
        return [
            'annee' => $r->annee,
            'reference' => $r->valeur_reference === null ? null : round((float) $r->valeur_reference, 4),
            'simulee' => $r->valeur_simulee === null ? null : round((float) $r->valeur_simulee, 4),
            'ecart' => $r->ecart === null ? null : round((float) $r->ecart, 4),
            'ecart_pourcent' => $r->ecart_pourcent === null ? null : round((float) $r->ecart_pourcent, 2),
            'statut' => $r->statut,
            'raison' => $r->raison,
            'contributions' => array_map(fn (array $c) => $c + ['effet' => round($c['effet'], 4)], $r->contributions),
        ];
    }
}
