<?php

namespace App\Modules\Pigrb\Alertes;

/**
 * Types de règle d'alerte (étape 5d). Le type est fixe ; ses paramètres se règlent par
 * l'administrateur PIGRB. Les valeurs des règles initiales sont PROVISOIRES, reprises de
 * l'ancienne application ou des délais du noyau, en attente de validation par la DEAMB.
 */
final class TypesAlerte
{
    /**
     * type => [libellé, paramètre réglable (classe_code, seuil, delai_jours ou null), explication]
     *
     * @var array<string, array{0: string, 1: string|null, 2: string}>
     */
    public const TYPES = [
        'CLASSE_CRITICITE' => ['Classe de criticité', 'classe_code',
            'La dernière évaluation validée d\'un risque actif le place dans la classe indiquée.'],
        'ALERTE_EXCEPTIONNELLE' => ['Alerte exceptionnelle', null,
            'La dernière évaluation validée signale une combinaison exceptionnelle (méthode en vigueur : probabilité très faible et impact extrême).'],
        'HAUSSE_CRITICITE' => ['Hausse de criticité', 'seuil',
            'Le score de la dernière évaluation validée dépasse celui de la précédente d\'au moins le seuil (en points).'],
        'EVALUATION_ANCIENNE' => ['Évaluation ancienne', 'delai_jours',
            'Un risque actif n\'a pas reçu d\'évaluation validée depuis le délai (ou depuis la validation de sa fiche).'],
        'MESURE_EN_RETARD' => ['Mesure en retard', 'delai_jours',
            'Une mesure d\'atténuation ni réalisée ni abandonnée a dépassé sa fin prévue de plus que le délai.'],
        'FICHE_EN_ATTENTE' => ['Fiche en attente de décision', 'delai_jours',
            'Une fiche soumise ou validée techniquement attend la décision suivante depuis plus que le délai.'],
    ];

    /** Bornes des paramètres réglables. */
    public const SEUIL_MAX = 24;

    public const DELAI_MAX = 3650;

    /**
     * Règles créées par le socle : code => [type, libellé, niveau, actif, classe_code, seuil, delai_jours].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: bool, 4: string|null, 5: float|null, 6: int|null}>
     */
    public const REGLES_INITIALES = [
        'CLASSE_CRITIQUE' => ['CLASSE_CRITICITE', 'Risque de criticité critique', 'CRITIQUE', true, 'CRITIQUE', null, null],
        'CLASSE_ELEVEE' => ['CLASSE_CRITICITE', 'Risque de criticité élevée', 'ATTENTION', true, 'ELEVEE', null, null],
        'CLASSE_MODEREE' => ['CLASSE_CRITICITE', 'Risque de criticité modérée', 'INFORMATION', false, 'MODEREE', null, null],
        'CLASSE_FAIBLE' => ['CLASSE_CRITICITE', 'Risque de criticité faible', 'INFORMATION', false, 'FAIBLE', null, null],
        'EXCEPTIONNELLE' => ['ALERTE_EXCEPTIONNELLE', 'Alerte exceptionnelle', 'CRITIQUE', true, null, null, null],
        'HAUSSE_CRITICITE' => ['HAUSSE_CRITICITE', 'Hausse de la criticité', 'ATTENTION', true, null, 1.0, null],
        'EVALUATION_ANCIENNE' => ['EVALUATION_ANCIENNE', 'Risque à réévaluer', 'ATTENTION', true, null, null, 365],
        'MESURE_EN_RETARD' => ['MESURE_EN_RETARD', 'Mesure d\'atténuation en retard', 'ATTENTION', true, null, null, 0],
        'FICHE_EN_ATTENTE' => ['FICHE_EN_ATTENTE', 'Fiche en attente de décision', 'INFORMATION', true, null, null, 10],
    ];

    public static function parametre(string $type): ?string
    {
        return self::TYPES[$type][1] ?? null;
    }
}
