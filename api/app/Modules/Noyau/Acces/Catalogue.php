<?php

namespace App\Modules\Noyau\Acces;

/**
 * Catalogue des modules, des 16 permissions et des 8 rôles système du noyau.
 *
 * La répartition des permissions entre rôles est une proposition de l'équipe projet,
 * à valider par la DEAMB (registre des décisions du 08/12/2026).
 */
final class Catalogue
{
    /** @var array<string, string> */
    public const MODULES = [
        'NOYAU' => 'Noyau commun',
        'PIGRB' => 'Gestion des risques budgétaires',
        'RH' => 'Ressources humaines',
    ];

    /**
     * code => [libellé, sensible, limitée au périmètre]
     *
     * @var array<string, array{0: string, 1: bool, 2: bool}>
     */
    public const PERMISSIONS = [
        'noyau.demande.consulter' => ['Consulter les demandes d\'enregistrement', false, true],
        'noyau.demande.traiter' => ['Traiter les demandes (prise en charge, correction, complément)', false, true],
        'noyau.demande.decider' => ['Accepter ou rejeter une demande', false, true],
        'noyau.agent.consulter' => ['Consulter les fiches des agents', false, true],
        'noyau.agent.gerer' => ['Créer et modifier les fiches des agents', false, true],
        'noyau.agent.consulter_sensible' => ['Consulter famille, rémunération et comptes bancaires', true, true],
        'noyau.agent.gerer_sensible' => ['Modifier famille, rémunération et comptes bancaires', true, true],
        'noyau.agent.exporter' => ['Exporter la liste des agents', true, true],
        'noyau.compte.consulter' => ['Consulter les comptes utilisateurs', false, true],
        'noyau.compte.gerer' => ['Créer, activer, désactiver et révoquer des comptes', true, true],
        'noyau.role.attribuer' => ['Attribuer des rôles sur un périmètre', true, true],
        'noyau.role.definir' => ['Définir les rôles et leurs permissions', true, false],
        'noyau.structure.gerer' => ['Gérer les structures', false, false],
        'noyau.referentiel.gerer' => ['Gérer les référentiels', false, false],
        'noyau.parametre.gerer' => ['Gérer les paramètres de la plateforme', false, false],
        'noyau.audit.consulter' => ['Consulter le journal d\'audit', true, false],
    ];

    /**
     * code => [libellé, description, permissions]
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>|'*'}>
     */
    public const ROLES = [
        'ADMIN_GENERAL' => ['Administrateur général', 'Toutes les permissions du noyau.', '*'],
        'ADMIN_TECHNIQUE' => ['Administrateur technique', 'Comptes, paramètres et supervision technique.', [
            'noyau.compte.consulter', 'noyau.compte.gerer', 'noyau.parametre.gerer',
        ]],
        'ADMIN_FONCTIONNEL' => ['Administrateur fonctionnel', 'Structures, référentiels et définition des rôles.', [
            'noyau.structure.gerer', 'noyau.referentiel.gerer', 'noyau.role.definir',
            'noyau.compte.consulter', 'noyau.agent.consulter',
        ]],
        'GEST_AGENTS' => ['Gestionnaire des agents', 'Traitement des demandes et tenue des fiches des agents.', [
            'noyau.demande.consulter', 'noyau.demande.traiter',
            'noyau.agent.consulter', 'noyau.agent.gerer', 'noyau.agent.consulter_sensible',
            'noyau.agent.gerer_sensible', 'noyau.agent.exporter',
        ]],
        'GEST_UTILISATEURS' => ['Gestionnaire des utilisateurs', 'Comptes utilisateurs et attribution des rôles.', [
            'noyau.compte.consulter', 'noyau.compte.gerer', 'noyau.role.attribuer', 'noyau.agent.consulter',
        ]],
        'DCS' => ['Directeur-Chef de Service', 'Décision sur les demandes et vue d\'ensemble des agents.', [
            'noyau.demande.consulter', 'noyau.demande.decider',
            'noyau.agent.consulter', 'noyau.agent.consulter_sensible', 'noyau.agent.exporter',
            'noyau.compte.consulter',
        ]],
        'CHEF_DIVISION' => ['Chef de division', 'Consultation des demandes et des agents de sa division.', [
            'noyau.demande.consulter', 'noyau.agent.consulter', 'noyau.agent.exporter',
        ]],
        'AUDITEUR' => ['Auditeur', 'Lecture seule et journal d\'audit ; ne se cumule pas avec un rôle de gestion.', [
            'noyau.audit.consulter', 'noyau.demande.consulter', 'noyau.agent.consulter', 'noyau.compte.consulter',
        ]],
    ];

    /** @return list<string> */
    public static function permissionsDuRole(string $role): array
    {
        $permissions = self::ROLES[$role][2];

        return $permissions === '*' ? array_keys(self::PERMISSIONS) : $permissions;
    }
}
