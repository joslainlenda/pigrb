<?php

namespace App\Modules\Pigrb\Evaluation;

use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\FicheSource;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Valide la saisie d'une évaluation (création ou modification partielle). Seules les données
 * saisies sont acceptées : niveaux, score, classe et pertes sont recalculés par CalculRisque.
 */
final class SaisieEvaluation
{
    public const CHAMPS = [
        'type', 'periode', 'date_evaluation', 'evenement_declencheur',
        'probabilite', 'methode_estimation', 'source_probabilite', 'niveau_confiance', 'justification',
        'probabilite_residuelle', 'justification_probabilite_residuelle', 'montant_residuel', 'justification_impact_residuel',
        'impacts', 'sources',
    ];

    public const CHAMPS_IMPACT = ['nature', 'secteur', 'variable', 'montant', 'pib', 'periode_pib', 'sens', 'delai', 'transmission', 'hypotheses'];

    /** Année, trimestre, semestre ou mois : 2026, 2026-T1, 2026-S2, 2026-M07. */
    public const FORMAT_PERIODE = '/^\d{4}(-(T[1-4]|S[12]|M(0[1-9]|1[0-2])))?$/';

    /**
     * @param  array<string, mixed>  $entree
     * @return array{colonnes: array<string, mixed>, impacts: list<array<string, mixed>>, sources: list<int>}
     */
    public function valider(array $entree, FicheRisque $fiche, ?Evaluation $existante = null): array
    {
        $donnees = array_merge($existante !== null ? self::enSaisie($existante) : [], array_intersect_key($entree, array_flip(self::CHAMPS)));
        $texte = fn (int $max) => ['nullable', 'string', 'max:'.$max];
        $pourcentage = ['nullable', 'numeric', 'between:0,100'];

        $valide = Validator::make($donnees, [
            'type' => ['required', Rule::in(['INITIALE', 'ANNUELLE', 'EVENEMENTIELLE'])],
            'periode' => ['required', 'string', 'regex:'.self::FORMAT_PERIODE],
            'date_evaluation' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
            'evenement_declencheur' => ['nullable', 'required_if:type,EVENEMENTIELLE', 'string', 'max:2000'],
            'probabilite' => $pourcentage,
            'methode_estimation' => $texte(255),
            'source_probabilite' => $texte(255),
            'niveau_confiance' => ['nullable', Rule::in(['FAIBLE', 'MOYEN', 'ELEVE'])],
            'justification' => $texte(10000),
            'probabilite_residuelle' => $pourcentage,
            'justification_probabilite_residuelle' => ['nullable', 'required_with:probabilite_residuelle', 'string', 'max:10000'],
            'montant_residuel' => ['nullable', 'numeric', 'min:0'],
            'justification_impact_residuel' => ['nullable', 'required_with:montant_residuel', 'string', 'max:10000'],
            'impacts' => ['present', 'array', 'max:20'],
            'impacts.*.nature' => ['required', Rule::in(['RECETTES', 'DEPENSES', 'SOLDE', 'DETTE', 'TRESORERIE'])],
            'impacts.*.secteur' => $texte(100),
            'impacts.*.variable' => $texte(100),
            'impacts.*.montant' => ['nullable', 'numeric', 'min:0'],
            'impacts.*.pib' => ['nullable', 'numeric', 'gt:0'],
            'impacts.*.periode_pib' => ['nullable', 'string', 'regex:'.self::FORMAT_PERIODE],
            'impacts.*.sens' => ['required', Rule::in(['DEFAVORABLE', 'FAVORABLE', 'MIXTE'])],
            'impacts.*.delai' => $texte(50),
            'impacts.*.transmission' => $texte(5000),
            'impacts.*.hypotheses' => $texte(5000),
            'sources' => ['present', 'array'],
            'sources.*' => ['uuid', 'distinct'],
        ], [
            'evenement_declencheur.required_if' => 'L\'événement déclencheur est obligatoire pour une évaluation événementielle.',
            'justification_probabilite_residuelle.required_with' => 'Justifiez la probabilité résiduelle.',
            'justification_impact_residuel.required_with' => 'Justifiez l\'impact résiduel.',
            'date_evaluation.before_or_equal' => 'La date d\'évaluation ne peut pas être dans le futur.',
            'periode.regex' => 'Période attendue : 2026, 2026-T1, 2026-S1 ou 2026-M01.',
            'impacts.*.periode_pib.regex' => 'Période attendue : 2026, 2026-T1, 2026-S1 ou 2026-M01.',
        ])->validate();

        $uuids = array_values(array_filter(is_array($valide['sources']) ? $valide['sources'] : [], 'is_string'));
        $sources = FicheSource::query()->where('fiche_id', $fiche->id)->whereIn('uuid', $uuids)->pluck('id')->all();
        if (count($sources) !== count($uuids)) {
            throw ValidationException::withMessages(['sources' => 'Une source citée n\'appartient pas à la fiche.']);
        }

        $colonnes = [];
        foreach (array_diff(self::CHAMPS, ['impacts', 'sources']) as $champ) {
            $valeur = $valide[$champ] ?? null;
            $colonnes[$champ] = is_string($valeur) ? (trim($valeur) === '' ? null : trim($valeur)) : $valeur;
        }
        foreach (['probabilite', 'probabilite_residuelle', 'montant_residuel'] as $nombre) {
            $colonnes[$nombre] = self::decimal($colonnes[$nombre] ?? null);
        }

        $impacts = [];
        foreach (is_array($valide['impacts']) ? array_values($valide['impacts']) : [] as $impact) {
            $ligne = [];
            foreach (self::CHAMPS_IMPACT as $champ) {
                $valeur = is_array($impact) ? ($impact[$champ] ?? null) : null;
                $ligne[$champ] = is_string($valeur) ? (trim($valeur) === '' ? null : trim($valeur)) : $valeur;
            }
            $ligne['montant'] = self::decimal($ligne['montant']);
            $ligne['pib'] = self::decimal($ligne['pib']);
            $impacts[] = $ligne;
        }

        return ['colonnes' => $colonnes, 'impacts' => $impacts, 'sources' => array_values(array_map(fn ($id) => is_numeric($id) ? (int) $id : 0, $sources))];
    }

    /**
     * Les entrées du service de calcul.
     *
     * @param  array<array-key, mixed>  $colonnes
     * @param  list<array<array-key, mixed>>  $impacts
     * @return array{probabilite: ?float, impacts: list<array{montant: ?float, pib: ?float, sens: string}>, probabilite_residuelle: ?float, montant_residuel: ?float}
     */
    public static function pourCalcul(array $colonnes, array $impacts): array
    {
        return [
            'probabilite' => self::decimal($colonnes['probabilite'] ?? null),
            'impacts' => array_map(fn (array $i) => [
                'montant' => self::decimal($i['montant'] ?? null),
                'pib' => self::decimal($i['pib'] ?? null),
                'sens' => is_string($i['sens'] ?? null) ? $i['sens'] : '',
            ], $impacts),
            'probabilite_residuelle' => self::decimal($colonnes['probabilite_residuelle'] ?? null),
            'montant_residuel' => self::decimal($colonnes['montant_residuel'] ?? null),
        ];
    }

    /**
     * Saisie actuelle d'une évaluation, au format de l'API (base d'une modification partielle).
     *
     * @return array<string, mixed>
     */
    public static function enSaisie(Evaluation $evaluation): array
    {
        $saisie = [];
        foreach (array_diff(self::CHAMPS, ['impacts', 'sources']) as $champ) {
            $saisie[$champ] = $evaluation->getAttribute($champ);
        }
        $saisie['date_evaluation'] = $evaluation->date_evaluation->toDateString();
        $saisie['impacts'] = $evaluation->impacts()->get()
            ->map(fn ($i) => array_intersect_key($i->getAttributes(), array_flip(self::CHAMPS_IMPACT)))
            ->map(fn (array $i) => array_merge($i, ['montant' => self::decimal($i['montant'] ?? null), 'pib' => self::decimal($i['pib'] ?? null)]))
            ->values()->all();
        $saisie['sources'] = $evaluation->sources()->pluck('uuid')->sort()->values()->all();

        return $saisie;
    }

    /**
     * Champs modifiés entre deux états saisis (impacts et sources comparés en bloc).
     *
     * @param  array<string, mixed>  $avant
     * @param  array<string, mixed>  $apres
     * @return array<string, array{avant: mixed, apres: mixed}>
     */
    public static function ecarts(array $avant, array $apres): array
    {
        $ecarts = [];
        foreach (self::CHAMPS as $champ) {
            if (($avant[$champ] ?? null) !== ($apres[$champ] ?? null)) {
                $ecarts[$champ] = ['avant' => $avant[$champ] ?? null, 'apres' => $apres[$champ] ?? null];
            }
        }

        return $ecarts;
    }

    private static function decimal(mixed $valeur): ?float
    {
        return is_numeric($valeur) ? (float) $valeur : null;
    }
}
