<?php

namespace App\Modules\Pigrb\Evaluation;

/**
 * Résultat d'un calcul : une valeur, ou « non calculable » avec la raison. Une valeur manquante
 * n'est jamais remplacée par zéro (proposition, section 4.1).
 */
final class Resultat
{
    public const CALCULE = 'CALCULE';

    public const NON_CALCULABLE = 'NON_CALCULABLE';

    private function __construct(
        public readonly int|float|string|null $valeur,
        public readonly string $statut,
        public readonly ?string $raison,
        public readonly string $formule,
    ) {}

    public static function valeur(int|float|string $valeur, string $formule): self
    {
        return new self($valeur, self::CALCULE, null, $formule);
    }

    public static function impossible(string $raison, string $formule): self
    {
        return new self(null, self::NON_CALCULABLE, $raison, $formule);
    }

    public function calcule(): bool
    {
        return $this->statut === self::CALCULE;
    }

    public function nombre(): ?float
    {
        return is_int($this->valeur) || is_float($this->valeur) ? (float) $this->valeur : null;
    }

    public function entier(): ?int
    {
        return is_int($this->valeur) ? $this->valeur : null;
    }

    /** @return array{valeur: int|float|string|null, statut: string, raison: string|null, formule: string} */
    public function enTableau(): array
    {
        return ['valeur' => $this->valeur, 'statut' => $this->statut, 'raison' => $this->raison, 'formule' => $this->formule];
    }
}
