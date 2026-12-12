<?php

namespace App\Modules\Pigrb\Acces;

/**
 * Permissions et rôles du module PIGRB (docs/pigrb-proposition.md, section 5).
 * Les rôles suivent la section 15 de la référence ; la répartition est à valider par la DEAMB.
 * Les permissions des étapes suivantes (alertes, données, simulations, DRB)
 * seront ajoutées avec elles.
 */
final class CataloguePigrb
{
    public const MODULE = 'PIGRB';

    /**
     * code => [libellé, sensible, limitée au périmètre]. Le registre étant commun à toute la
     * DEAMB (11/12/2026), aucune permission PIGRB n'est limitée au périmètre du rôle.
     *
     * @var array<string, array{0: string, 1: bool, 2: bool}>
     */
    public const PERMISSIONS = [
        'pigrb.risque.consulter' => ['Consulter le registre des risques', false, false],
        'pigrb.analyse.consulter' => ['Consulter la cartographie, les alertes, les données économiques, les simulations, les passifs éventuels, la DRB et le tableau de bord des risques', false, false],
        'pigrb.risque.saisir' => ['Créer et modifier ses fiches de risque, ajouter des sources, soumettre', false, false],
        'pigrb.risque.evaluer' => ['Évaluer un risque validé : probabilité, impacts, criticité et pertes', false, false],
        'pigrb.risque.valider_technique' => ['Vérifier une fiche, demander une correction, valider techniquement', false, false],
        'pigrb.risque.valider' => ['Valider définitivement une fiche de risque', false, false],
        'pigrb.risque.cloturer' => ['Clôturer une fiche de risque validée', false, false],
        'pigrb.mesure.gerer' => ['Créer, modifier et suivre les mesures d\'atténuation des risques', false, false],
        'pigrb.referentiel.gerer' => ['Gérer la nomenclature des risques', false, false],
        'pigrb.methode.gerer' => ['Publier une version des paramètres méthodologiques', false, false],
        'pigrb.alerte.traiter' => ['Prendre en charge, résoudre ou ignorer les alertes sur les risques', false, false],
        'pigrb.alerte.parametrer' => ['Régler les règles d\'alerte et lancer un contrôle', false, false],
        'pigrb.donnee.saisir' => ['Saisir et importer des jeux de données économiques, les soumettre', false, false],
        'pigrb.donnee.valider' => ['Valider ou rejeter les jeux de données, arbitrer la donnée retenue', false, false],
        'pigrb.simulation.executer' => ['Préparer et exécuter des simulations et des tests de résistance, les soumettre', false, false],
        'pigrb.simulation.valider' => ['Valider ou rejeter les simulations et tests de résistance', false, false],
        'pigrb.passif.gerer' => ['Enregistrer, modifier et suivre les passifs éventuels (garanties, PPP, contentieux)', false, false],
        'pigrb.drb.preparer' => ['Préparer la déclaration sur les risques budgétaires : sélection, production, soumission', false, false],
        'pigrb.drb.valider' => ['Valider ou rejeter la déclaration sur les risques budgétaires, la diffuser', false, false],
    ];

    /**
     * code => [libellé, description, permissions]
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public const ROLES = [
        'PIGRB_LECTEUR' => ['Lecteur PIGRB', 'Consultation du registre et des tableaux de bord.', [
            'pigrb.risque.consulter', 'pigrb.analyse.consulter',
        ]],
        // Registre seulement (12/12/2026) : ni cartographie, ni alertes, ni données, simulations, passifs, DRB ou tableau de bord.
        'PIGRB_SAISIE' => ['Agent de saisie PIGRB', 'Registre des risques seulement : création des fiches, sources, soumission, réponse aux corrections, suivi des mesures.', [
            'pigrb.risque.consulter', 'pigrb.risque.saisir', 'pigrb.mesure.gerer',
        ]],
        'PIGRB_ANALYSTE' => ['Analyste PIGRB', 'Saisie des fiches, vérification et validation technique des fiches des autres, évaluation des risques, suivi des mesures, traitement des alertes, saisie, validation et arbitrage des données économiques, simulations, passifs éventuels, préparation de la DRB.', [
            'pigrb.risque.consulter', 'pigrb.analyse.consulter', 'pigrb.risque.saisir', 'pigrb.risque.valider_technique', 'pigrb.risque.evaluer', 'pigrb.mesure.gerer', 'pigrb.alerte.traiter',
            'pigrb.donnee.saisir', 'pigrb.donnee.valider', 'pigrb.simulation.executer', 'pigrb.passif.gerer', 'pigrb.drb.preparer',
        ]],
        'PIGRB_SUPERVISEUR' => ['Superviseur PIGRB', 'Validation finale et clôture des fiches, validation des évaluations, traitement des alertes, validation et arbitrage des données économiques, validation des simulations, validation et diffusion de la DRB.', [
            'pigrb.risque.consulter', 'pigrb.analyse.consulter', 'pigrb.risque.valider', 'pigrb.risque.cloturer', 'pigrb.alerte.traiter', 'pigrb.donnee.valider', 'pigrb.simulation.valider',
            'pigrb.drb.valider',
        ]],
        'PIGRB_ADMIN' => ['Administrateur PIGRB', 'Nomenclature des risques, paramètres méthodologiques, règles d\'alerte, modèles de transmission des simulations et critères de sélection de la DRB.', [
            'pigrb.risque.consulter', 'pigrb.analyse.consulter', 'pigrb.referentiel.gerer', 'pigrb.methode.gerer', 'pigrb.alerte.parametrer',
        ]],
    ];
}
