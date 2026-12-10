<?php

namespace App\Modules\Pigrb\Evaluation;

/**
 * Service de calcul central de l'évaluation d'un risque (proposition, section 4.1 ; référence,
 * sections 4 à 7). Toutes les formules sont ici et nulle part ailleurs : l'écran peut afficher
 * un aperçu, mais c'est le résultat de ce service que l'API enregistre.
 *
 * Chaque calcul rend une valeur ou « non calculable » avec la raison, et la formule employée.
 * Montants en milliards de CDF ; probabilités et impacts en pourcentage.
 */
final class CalculRisque
{
    public const UNITE_MONTANT = 'MDS_CDF';

    public function __construct(private readonly Methode $methode) {}

    /** Impact en % du PIB = montant / PIB × 100 (référence 4.2). */
    public function impactPib(?float $montant, ?float $pib): Resultat
    {
        $formule = 'montant / PIB × 100';
        if ($montant === null) {
            return Resultat::impossible('Montant de l\'impact non renseigné.', $formule);
        }
        if ($pib === null) {
            return Resultat::impossible('PIB de référence non renseigné.', $formule);
        }
        if ($pib <= 0) {
            return Resultat::impossible('Le PIB de référence doit être strictement positif.', $formule);
        }

        return Resultat::valeur(round($montant / $pib * 100, $this->methode->arrondi('pourcentage')), $formule);
    }

    /** Niveau de 1 à 5 d'une probabilité (%) ou d'un impact (% du PIB), selon les bornes de la méthode. */
    public function niveau(string $echelle, ?float $valeur): Resultat
    {
        $formule = "bornes « {$echelle} » de la méthode {$this->methode->code}";
        if ($valeur === null) {
            return Resultat::impossible($echelle === 'probabilite' ? 'Probabilité non renseignée.' : 'Impact non calculable.', $formule);
        }
        if ($echelle === 'probabilite' && ($valeur < 0 || $valeur > 100)) {
            return Resultat::impossible('La probabilité doit être comprise entre 0 et 100 %.', $formule);
        }
        $bornes = $this->methode->bornes($echelle);
        foreach ($bornes as $i => $borne) {
            if ($valeur < $borne['max'] || ($borne['inclus'] && $valeur == $borne['max'])) {
                return Resultat::valeur($i + 1, $formule);
            }
        }

        return Resultat::valeur(count($bornes) + 1, $formule);
    }

    /** Score de criticité = niveau de probabilité × niveau d'impact (référence 5.1), de 1 à 25. */
    public function score(Resultat $probabilite, Resultat $impact): Resultat
    {
        $formule = 'niveau de probabilité × niveau d\'impact';
        $p = $probabilite->entier();
        $i = $impact->entier();
        if ($p === null || $i === null) {
            return Resultat::impossible($p === null ? 'Niveau de probabilité non calculable.' : 'Niveau d\'impact non calculable.', $formule);
        }

        return Resultat::valeur($p * $i, $formule);
    }

    /** Classe de criticité dont l'intervalle contient le score (référence 5.2). */
    public function classe(Resultat $score): Resultat
    {
        $formule = "classes de la méthode {$this->methode->code}";
        $s = $score->entier();
        if ($s === null) {
            return Resultat::impossible('Score de criticité non calculable.', $formule);
        }
        foreach ($this->methode->classes() as $classe) {
            if ($s >= $classe['min'] && $s <= $classe['max']) {
                return Resultat::valeur($classe['code'], $formule);
            }
        }

        return Resultat::impossible('Aucune classe de la méthode ne contient ce score.', $formule);
    }

    /** Perte attendue = probabilité / 100 × perte potentielle (référence 6.2). */
    public function perteAttendue(?float $probabilite, Resultat $pertePotentielle): Resultat
    {
        $formule = 'probabilité / 100 × perte potentielle';
        if ($probabilite === null) {
            return Resultat::impossible('Probabilité non renseignée.', $formule);
        }
        $perte = $pertePotentielle->nombre();
        if ($perte === null) {
            return Resultat::impossible($pertePotentielle->raison ?? 'Perte potentielle non calculable.', $formule);
        }

        return Resultat::valeur(round($probabilite / 100 * $perte, $this->methode->arrondi('montant')), $formule);
    }

    /** Variation de criticité = (brute − résiduelle) / brute × 100 (référence 7.1). */
    public function variation(Resultat $brute, Resultat $residuelle): Resultat
    {
        $formule = '(criticité brute − criticité résiduelle) / criticité brute × 100';
        $b = $brute->entier();
        $r = $residuelle->entier();
        if ($b === null || $r === null) {
            return Resultat::impossible($b === null ? 'Criticité brute non calculable.' : 'Criticité résiduelle non calculable.', $formule);
        }

        return Resultat::valeur(round(($b - $r) / $b * 100, 2), $formule);
    }

    /**
     * Évaluation complète.
     *
     * @param  array{probabilite: ?float, impacts: list<array{montant: ?float, pib: ?float, sens: string}>, probabilite_residuelle: ?float, montant_residuel: ?float}  $saisie
     * @return array{
     *     methode: string,
     *     impacts: list<array{impact_pib: Resultat, niveau: Resultat}>,
     *     brut: array{niveau_probabilite: Resultat, impact_retenu: int|null, niveau_impact: Resultat, score: Resultat, classe: Resultat, alerte_exceptionnelle: bool, perte_potentielle: Resultat, perte_attendue: Resultat},
     *     residuel: array{niveau_probabilite: Resultat, impact_pib: Resultat, niveau_impact: Resultat, score: Resultat, classe: Resultat, perte_attendue: Resultat, variation: Resultat}
     * }
     */
    public function evaluer(array $saisie): array
    {
        $impacts = [];
        $retenu = null;
        foreach ($saisie['impacts'] as $rang => $impact) {
            $pourcentage = $this->impactPib($impact['montant'], $impact['pib']);
            $niveau = $this->niveau('impact', $pourcentage->nombre());
            $impacts[] = ['impact_pib' => $pourcentage, 'niveau' => $niveau];

            // Impact retenu : le plus haut niveau parmi les impacts défavorables, puis le plus gros montant.
            if ($impact['sens'] === 'DEFAVORABLE' && $niveau->calcule()) {
                $meilleur = $retenu === null ? null : [$impacts[$retenu]['niveau']->entier(), $saisie['impacts'][$retenu]['montant']];
                if ($meilleur === null || [$niveau->entier(), $impact['montant']] > $meilleur) {
                    $retenu = $rang;
                }
            }
        }

        $formuleRetenu = 'plus haut niveau parmi les impacts défavorables';
        $niveauProbabilite = $this->niveau('probabilite', $saisie['probabilite']);
        $niveauImpact = $retenu === null
            ? Resultat::impossible($saisie['impacts'] === [] ? 'Aucun impact saisi.' : 'Aucun impact défavorable calculable.', $formuleRetenu)
            : Resultat::valeur($impacts[$retenu]['niveau']->entier() ?? 0, $formuleRetenu);
        $score = $this->score($niveauProbabilite, $niveauImpact);

        $montantRetenu = $retenu === null ? null : $saisie['impacts'][$retenu]['montant'];
        $pertePotentielle = $montantRetenu === null
            ? Resultat::impossible('Aucun impact défavorable calculable.', 'montant de l\'impact retenu')
            : Resultat::valeur(round($montantRetenu, $this->methode->arrondi('montant')), 'montant de l\'impact retenu');

        $alerte = $this->methode->alerteExceptionnelle();

        // Résiduel : même PIB que l'impact retenu, pour que brut et résiduel restent comparables.
        $pib = $retenu === null ? null : $saisie['impacts'][$retenu]['pib'];
        $impactResiduel = $retenu === null
            ? Resultat::impossible('Aucun impact brut retenu : pas de PIB de référence.', 'montant résiduel / PIB × 100')
            : $this->impactPib($saisie['montant_residuel'], $pib);
        $niveauProbabiliteResiduel = $this->niveau('probabilite', $saisie['probabilite_residuelle']);
        $niveauImpactResiduel = $this->niveau('impact', $impactResiduel->nombre());
        $scoreResiduel = $this->score($niveauProbabiliteResiduel, $niveauImpactResiduel);
        $perteResiduelle = $saisie['montant_residuel'] === null
            ? Resultat::impossible('Montant résiduel non renseigné.', 'probabilité résiduelle / 100 × montant résiduel')
            : $this->perteAttendue($saisie['probabilite_residuelle'],
                Resultat::valeur($saisie['montant_residuel'], 'montant résiduel'));

        return [
            'methode' => $this->methode->code,
            'impacts' => $impacts,
            'brut' => [
                'niveau_probabilite' => $niveauProbabilite,
                'impact_retenu' => $retenu,
                'niveau_impact' => $niveauImpact,
                'score' => $score,
                'classe' => $this->classe($score),
                'alerte_exceptionnelle' => $alerte['actif']
                    && $niveauProbabilite->entier() === $alerte['probabilite'] && $niveauImpact->entier() === $alerte['impact'],
                'perte_potentielle' => $pertePotentielle,
                'perte_attendue' => $this->perteAttendue($saisie['probabilite'], $pertePotentielle),
            ],
            'residuel' => [
                'niveau_probabilite' => $niveauProbabiliteResiduel,
                'impact_pib' => $impactResiduel,
                'niveau_impact' => $niveauImpactResiduel,
                'score' => $scoreResiduel,
                'classe' => $this->classe($scoreResiduel),
                'perte_attendue' => $perteResiduelle,
                'variation' => $this->variation($score, $scoreResiduel),
            ],
        ];
    }
}
