<?php

namespace App\Modules\Pigrb\Acces;

/**
 * Permissions et rôles du module PIGRB (docs/pigrb-proposition.md, section 5).
 * Les rôles suivent la section 15 de la référence ; la répartition est à valider par la DEAMB.
 * Les permissions des étapes suivantes (mesures, alertes, données, simulations, DRB)
 * seront ajoutées avec elles.
 */
final class CataloguePigrb
{
    public const MODULE = 'PIGRB';

    /**
     * code => [libellé, sensible, limitée au périmètre]
     *
     * @var array<string, array{0: string, 1: bool, 2: bool}>
     */
    public const PERMISSIONS = [
        'pigrb.risque.consulter' => ['Consulter le registre des risques', false, true],
        'pigrb.risque.saisir' => ['Créer et modifier ses fiches de risque, ajouter des sources, soumettre', false, true],
        'pigrb.risque.evaluer' => ['Évaluer un risque validé : probabilité, impacts, criticité et pertes', false, true],
        'pigrb.risque.valider_technique' => ['Vérifier une fiche, demander une correction, valider techniquement', false, true],
        'pigrb.risque.valider' => ['Valider définitivement une fiche de risque', false, true],
        'pigrb.risque.cloturer' => ['Clôturer une fiche de risque validée', false, true],
        'pigrb.referentiel.gerer' => ['Gérer la nomenclature des risques', false, false],
        'pigrb.methode.gerer' => ['Publier une version des paramètres méthodologiques', false, false],
    ];

    /**
     * code => [libellé, description, permissions]
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public const ROLES = [
        'PIGRB_LECTEUR' => ['Lecteur PIGRB', 'Consultation du registre et des tableaux de bord.', [
            'pigrb.risque.consulter',
        ]],
        'PIGRB_SAISIE' => ['Agent de saisie PIGRB', 'Création des fiches, sources, soumission et réponse aux corrections.', [
            'pigrb.risque.consulter', 'pigrb.risque.saisir',
        ]],
        'PIGRB_ANALYSTE' => ['Analyste PIGRB', 'Saisie des fiches, vérification et validation technique des fiches des autres, évaluation des risques.', [
            'pigrb.risque.consulter', 'pigrb.risque.saisir', 'pigrb.risque.valider_technique', 'pigrb.risque.evaluer',
        ]],
        'PIGRB_SUPERVISEUR' => ['Superviseur PIGRB', 'Validation finale et clôture des fiches, validation des évaluations.', [
            'pigrb.risque.consulter', 'pigrb.risque.valider', 'pigrb.risque.cloturer',
        ]],
        'PIGRB_ADMIN' => ['Administrateur PIGRB', 'Nomenclature des risques et paramètres méthodologiques.', [
            'pigrb.risque.consulter', 'pigrb.referentiel.gerer', 'pigrb.methode.gerer',
        ]],
    ];
}
