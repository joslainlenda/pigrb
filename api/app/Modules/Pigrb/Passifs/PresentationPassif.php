<?php

namespace App\Modules\Pigrb\Passifs;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Donnees\DonneesRetenues;
use App\Modules\Pigrb\Evaluation\Resultat;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Models\PassifHistorique;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Représentations JSON des passifs éventuels et de leur synthèse (contrat pigrb, étape 5g). */
final class PresentationPassif
{
    public function __construct(
        private readonly GestionPassifs $gestion,
        private readonly DonneesRetenues $retenues,
    ) {}

    /** @return array<string, mixed> */
    public function resume(PassifEventuel $p): array
    {
        $p->loadMissing('fiche');

        return [
            'uuid' => $p->uuid,
            'reference' => $p->reference,
            'intitule' => $p->intitule,
            'nature' => $p->nature,
            'nature_libelle' => CataloguePassifs::NATURES[$p->nature] ?? $p->nature,
            'beneficiaire' => $p->beneficiaire,
            'institution' => $p->institution,
            'date_echeance' => $p->date_echeance?->toDateString(),
            'montant_maximal' => $p->montant_maximal,
            'montant_appele' => $p->montant_appele,
            'encours' => CalculPassif::encours($p->montant_maximal, $p->montant_appele),
            'probabilite_appel' => $p->probabilite_appel,
            'exposition' => $this->exposition($p)->enTableau(),
            'statut' => $p->statut,
            'fiche' => $p->fiche === null ? null : ['uuid' => $p->fiche->uuid, 'reference' => $p->fiche->reference, 'intitule' => $p->fiche->intitule],
        ];
    }

    /** @return array<string, mixed> */
    public function detail(PassifEventuel $p, CompteUtilisateur $moi): array
    {
        $p->loadMissing(['historique.acteur.agent', 'auteur.agent']);
        $exposition = $this->exposition($p);
        $raison = null;
        $pib = $p->periode_reference === null ? null : $this->retenues->valeur('PIB_NOMINAL', $p->periode_reference, $raison);

        return $this->resume($p) + [
            'description' => $p->description,
            'fondement' => $p->fondement,
            'date_octroi' => $p->date_octroi?->toDateString(),
            'justification_probabilite' => $p->justification_probabilite,
            'source' => $p->source,
            'periode_reference' => $p->periode_reference,
            'unite_montant' => $p->unite_montant,
            'pib' => $pib,
            'exposition_pib' => CalculPassif::expositionPib($exposition, $p->periode_reference, $pib, $raison)->enTableau(),
            'historique' => $p->historique->map(fn (PassifHistorique $h) => [
                'action' => $h->action,
                'statut_avant' => $h->statut_avant,
                'statut_apres' => $h->statut_apres,
                'commentaire' => $h->commentaire,
                'acteur' => $h->acteur?->agent->nomComplet(),
                'horodatage' => $h->cree_le->utc()->toIso8601ZuluString(),
            ])->values()->all(),
            'auteur' => $p->auteur?->agent->nomComplet(),
            'cree_le' => $p->cree_le->utc()->toIso8601ZuluString(),
            'modifie_le' => $p->modifie_le?->utc()->toIso8601ZuluString(),
            'actions' => $this->gestion->actions($moi, $p),
            'version' => $p->version,
        ];
    }

    /**
     * Synthèse des passifs non éteints, par nature. L'exposition totale ne somme que les
     * expositions calculables ; le nombre de passifs sans probabilité est donné à côté, pour ne
     * jamais présenter un total partiel comme complet.
     *
     * @param  Collection<int, PassifEventuel>  $passifs
     * @return array<string, mixed>
     */
    public function synthese(Collection $passifs): array
    {
        $vivants = $passifs->filter(fn (PassifEventuel $p) => $p->statut !== 'ETEINT');
        $aujourdhui = CarbonImmutable::parse(Dates::aujourdhui());
        $limite = $aujourdhui->addDays(CataloguePassifs::HORIZON_ECHEANCE);

        $parNature = [];
        foreach (CataloguePassifs::NATURES as $code => $libelle) {
            $parNature[] = ['nature' => $code, 'libelle' => $libelle] + $this->ligne($vivants->where('nature', $code));
        }

        return [
            'natures' => $parNature,
            'total' => $this->ligne($vivants),
            'eteints' => $passifs->count() - $vivants->count(),
            'echeances_proches' => $vivants->filter(fn (PassifEventuel $p) => $p->date_echeance !== null
                && $p->date_echeance->betweenIncluded($aujourdhui, $limite))->count(),
            'horizon_echeance_jours' => CataloguePassifs::HORIZON_ECHEANCE,
            'unite_montant' => 'MDS_CDF',
            'formules' => [CalculPassif::FORMULE_ENCOURS, CalculPassif::FORMULE_EXPOSITION],
        ];
    }

    /**
     * @param  Collection<int, PassifEventuel>  $groupe
     * @return array<string, float|int>
     */
    private function ligne(Collection $groupe): array
    {
        $expositions = $groupe->map(fn (PassifEventuel $p) => $this->exposition($p));

        return [
            'nombre' => $groupe->count(),
            'montant_maximal' => round($groupe->sum(fn (PassifEventuel $p) => $p->montant_maximal), 3),
            'montant_appele' => round($groupe->sum(fn (PassifEventuel $p) => $p->montant_appele), 3),
            'encours' => round($groupe->sum(fn (PassifEventuel $p) => CalculPassif::encours($p->montant_maximal, $p->montant_appele)), 3),
            'exposition' => round($expositions->filter(fn ($r) => $r->calcule())->sum(fn ($r) => (float) $r->nombre()), 3),
            'non_calculables' => $expositions->reject(fn ($r) => $r->calcule())->count(),
        ];
    }

    private function exposition(PassifEventuel $p): Resultat
    {
        return CalculPassif::exposition($p->statut, $p->montant_maximal, $p->montant_appele,
            $p->probabilite_appel);
    }
}
