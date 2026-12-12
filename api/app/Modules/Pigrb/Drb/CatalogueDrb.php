<?php

namespace App\Modules\Pigrb\Drb;

/**
 * Déclaration sur les risques budgétaires (étape 5h) : types de critère, critères initiaux
 * PROVISOIRES (à valider par la DEAMB), statuts et actions du circuit.
 */
final class CatalogueDrb
{
    public const PERMISSION_PREPARER = 'pigrb.drb.preparer';

    public const PERMISSION_VALIDER = 'pigrb.drb.valider';

    /** Le réglage des critères relève des paramètres méthodologiques. */
    public const PERMISSION_CRITERES = 'pigrb.methode.gerer';

    /**
     * type => [libellé, paramètre réglable (classe_code, seuil ou null), explication]
     *
     * @var array<string, array{0: string, 1: string|null, 2: string}>
     */
    public const TYPES = [
        'CLASSE_MINIMALE' => ['Classe de criticité minimale', 'classe_code',
            'La dernière évaluation validée place le risque dans la classe indiquée ou une classe supérieure.'],
        'ALERTE_EXCEPTIONNELLE' => ['Alerte exceptionnelle', null,
            'La dernière évaluation validée signale une combinaison exceptionnelle.'],
        'PERTE_ATTENDUE_MINIMALE' => ['Perte attendue minimale', 'seuil',
            'La perte attendue brute de la dernière évaluation validée atteint le seuil (milliards de CDF).'],
        'PASSIF_LIE' => ['Passif éventuel lié', null,
            'Au moins un passif éventuel non éteint est lié au risque.'],
        'TENDANCE_HAUSSE' => ['Tendance à la hausse', null,
            'La fiche du risque indique une tendance à la hausse.'],
    ];

    /**
     * Critères créés par le socle : code => [type, libellé, actif, classe_code, seuil]. Le seuil de
     * perte attendue n'a pas de valeur : il reste inactif tant que la DEAMB ne l'a pas fixé.
     *
     * @var array<string, array{0: string, 1: string, 2: bool, 3: string|null, 4: float|null}>
     */
    public const CRITERES_INITIAUX = [
        'CLASSE_ELEVEE' => ['CLASSE_MINIMALE', 'Risques de criticité élevée ou critique', true, 'ELEVEE', null],
        'EXCEPTIONNEL' => ['ALERTE_EXCEPTIONNELLE', 'Risques en alerte exceptionnelle', true, null, null],
        'PASSIF_LIE' => ['PASSIF_LIE', 'Risques liés à un passif éventuel', true, null, null],
        'PERTE_ATTENDUE' => ['PERTE_ATTENDUE_MINIMALE', 'Risques à forte perte attendue', false, null, null],
        'TENDANCE_HAUSSE' => ['TENDANCE_HAUSSE', 'Risques en hausse', false, null, null],
    ];

    public const LIBELLES_STATUT = [
        'BROUILLON' => 'Brouillon',
        'SOUMISE' => 'Soumise',
        'VALIDEE' => 'Validée',
        'REJETEE' => 'Rejetée',
        'DIFFUSEE' => 'Diffusée',
    ];

    /** action => [statuts de départ, statut d'arrivée] */
    public const TRANSITIONS = [
        'soumettre' => [['BROUILLON'], 'SOUMISE'],
        'valider' => [['SOUMISE'], 'VALIDEE'],
        'rejeter' => [['SOUMISE'], 'REJETEE'],
        'reprendre' => [['REJETEE', 'VALIDEE'], 'BROUILLON'],
        'diffuser' => [['VALIDEE'], 'DIFFUSEE'],
    ];

    public static function parametre(string $type): ?string
    {
        return self::TYPES[$type][1] ?? null;
    }
}
