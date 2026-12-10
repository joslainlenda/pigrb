<?php

namespace App\Modules\Pigrb\Evaluation;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Règles d'une version de la méthode d'évaluation (table pigrb.methode_evaluation).
 * Aucune borne n'est écrite en dur dans le calcul : elles viennent toutes d'ici.
 *
 * Les valeurs de PROVISOIRE sont celles de l'ancienne application (proposition, section 1.2) ;
 * elles restent provisoires tant que la DEAMB ne les a pas validées.
 */
final class Methode
{
    public const FORMULES_CRITICITE = ['PRODUIT'];

    public const IMPACTS_RETENUS = ['MAX_DEFAVORABLE'];

    public const PERTES_POTENTIELLES = ['MONTANT_IMPACT_RETENU'];

    public const CRITERES_HIERARCHISATION = ['score', 'perte_attendue', 'niveau_impact', 'probabilite', 'score_residuel'];

    /** @var array<string, mixed> */
    public const PROVISOIRE = [
        'probabilite' => ['bornes' => [
            ['max' => 10, 'inclus' => false], ['max' => 30, 'inclus' => false],
            ['max' => 50, 'inclus' => false], ['max' => 70, 'inclus' => false],
        ]],
        'impact' => ['bornes' => [
            ['max' => 0.1, 'inclus' => false], ['max' => 0.5, 'inclus' => false],
            ['max' => 1, 'inclus' => false], ['max' => 3, 'inclus' => true],
        ]],
        'criticite' => ['formule' => 'PRODUIT'],
        'classes' => [
            ['code' => 'FAIBLE', 'libelle' => 'Faible', 'min' => 1, 'max' => 4],
            ['code' => 'MODEREE', 'libelle' => 'Modérée', 'min' => 5, 'max' => 9],
            ['code' => 'ELEVEE', 'libelle' => 'Élevée', 'min' => 10, 'max' => 14],
            ['code' => 'CRITIQUE', 'libelle' => 'Critique', 'min' => 15, 'max' => 25],
        ],
        'impact_retenu' => 'MAX_DEFAVORABLE',
        'perte_potentielle' => 'MONTANT_IMPACT_RETENU',
        'alerte_exceptionnelle' => ['actif' => true, 'probabilite' => 1, 'impact' => 5],
        'hierarchisation' => ['score', 'perte_attendue', 'niveau_impact', 'probabilite'],
        'arrondis' => ['pourcentage' => 4, 'montant' => 3],
    ];

    /** @param  array<array-key, mixed>  $regles  règles déjà validées par valider() */
    public function __construct(public readonly string $code, private readonly array $regles) {}

    public static function provisoire(string $code = 'PROVISOIRE_2026'): self
    {
        return new self($code, self::PROVISOIRE);
    }

    /** @return list<array{max: float, inclus: bool}> */
    public function bornes(string $echelle): array
    {
        return array_map(fn (array $b) => ['max' => self::nombre($b['max']), 'inclus' => (bool) $b['inclus']],
            self::liste(self::tableau($this->regles[$echelle] ?? [])['bornes'] ?? []));
    }

    public function formuleCriticite(): string
    {
        return self::texte(self::tableau($this->regles['criticite'] ?? [])['formule'] ?? '');
    }

    /** @return list<array{code: string, libelle: string, min: int, max: int}> */
    public function classes(): array
    {
        return array_map(fn (array $c) => [
            'code' => self::texte($c['code'] ?? ''), 'libelle' => self::texte($c['libelle'] ?? ''),
            'min' => (int) self::nombre($c['min'] ?? 0), 'max' => (int) self::nombre($c['max'] ?? 0),
        ], self::liste($this->regles['classes'] ?? []));
    }

    public function impactRetenu(): string
    {
        return self::texte($this->regles['impact_retenu'] ?? '');
    }

    public function pertePotentielle(): string
    {
        return self::texte($this->regles['perte_potentielle'] ?? '');
    }

    /** @return array{actif: bool, probabilite: int, impact: int} */
    public function alerteExceptionnelle(): array
    {
        $a = self::tableau($this->regles['alerte_exceptionnelle'] ?? []);

        return ['actif' => (bool) ($a['actif'] ?? false), 'probabilite' => (int) self::nombre($a['probabilite'] ?? 0),
            'impact' => (int) self::nombre($a['impact'] ?? 0)];
    }

    /** @return list<string> */
    public function hierarchisation(): array
    {
        $criteres = $this->regles['hierarchisation'] ?? [];

        return is_array($criteres) ? array_values(array_filter($criteres, 'is_string')) : [];
    }

    public function arrondi(string $quoi): int
    {
        return (int) self::nombre(self::tableau($this->regles['arrondis'] ?? [])[$quoi] ?? 2);
    }

    /**
     * Contrôle un jeu de règles saisi par l'administrateur : bornes croissantes, classes contiguës
     * couvrant 1 à 25, formules connues.
     *
     * @param  array<string, mixed>  $regles
     * @return array<array-key, mixed>
     */
    public static function valider(array $regles): array
    {
        $valide = Validator::make($regles, [
            'probabilite.bornes' => ['required', 'array', 'size:4'],
            'probabilite.bornes.*.max' => ['required', 'numeric', 'gt:0', 'lt:100'],
            'probabilite.bornes.*.inclus' => ['required', 'boolean'],
            'impact.bornes' => ['required', 'array', 'size:4'],
            'impact.bornes.*.max' => ['required', 'numeric', 'gt:0'],
            'impact.bornes.*.inclus' => ['required', 'boolean'],
            'criticite.formule' => ['required', Rule::in(self::FORMULES_CRITICITE)],
            'classes' => ['required', 'array', 'min:2', 'max:6'],
            'classes.*.code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,30}$/'],
            'classes.*.libelle' => ['required', 'string', 'max:50'],
            'classes.*.min' => ['required', 'integer', 'min:1', 'max:25'],
            'classes.*.max' => ['required', 'integer', 'min:1', 'max:25'],
            'impact_retenu' => ['required', Rule::in(self::IMPACTS_RETENUS)],
            'perte_potentielle' => ['required', Rule::in(self::PERTES_POTENTIELLES)],
            'alerte_exceptionnelle.actif' => ['required', 'boolean'],
            'alerte_exceptionnelle.probabilite' => ['required', 'integer', 'between:1,5'],
            'alerte_exceptionnelle.impact' => ['required', 'integer', 'between:1,5'],
            'hierarchisation' => ['required', 'array', 'min:1'],
            'hierarchisation.*' => ['required', 'distinct', Rule::in(self::CRITERES_HIERARCHISATION)],
            'arrondis.pourcentage' => ['required', 'integer', 'between:0,6'],
            'arrondis.montant' => ['required', 'integer', 'between:0,6'],
        ])->validate();

        $erreurs = [];
        foreach (['probabilite', 'impact'] as $echelle) {
            $bornes = array_map(fn ($b) => self::nombre(self::tableau($b)['max'] ?? 0), self::liste(self::tableau($valide[$echelle] ?? [])['bornes'] ?? []));
            for ($i = 1; $i < count($bornes); $i++) {
                if ($bornes[$i] <= $bornes[$i - 1]) {
                    $erreurs["{$echelle}.bornes"] = 'Les bornes doivent être strictement croissantes.';
                }
            }
        }
        $attendu = 1;
        foreach (self::liste($valide['classes'] ?? []) as $classe) {
            $min = (int) self::nombre($classe['min'] ?? 0);
            $max = (int) self::nombre($classe['max'] ?? 0);
            if ($min !== $attendu || $max < $min) {
                $erreurs['classes'] = 'Les classes doivent se suivre sans trou ni chevauchement, de 1 à 25.';
            }
            $attendu = $max + 1;
        }
        if ($attendu !== 26) {
            $erreurs['classes'] = 'Les classes doivent se suivre sans trou ni chevauchement, de 1 à 25.';
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $valide;
    }

    /** @return array<array-key, mixed> */
    private static function tableau(mixed $valeur): array
    {
        return is_array($valeur) ? $valeur : [];
    }

    /** @return list<array<array-key, mixed>> */
    private static function liste(mixed $valeur): array
    {
        return is_array($valeur) ? array_values(array_filter($valeur, 'is_array')) : [];
    }

    private static function nombre(mixed $valeur): float
    {
        return is_numeric($valeur) ? (float) $valeur : 0.0;
    }

    private static function texte(mixed $valeur): string
    {
        return is_string($valeur) ? $valeur : '';
    }
}
