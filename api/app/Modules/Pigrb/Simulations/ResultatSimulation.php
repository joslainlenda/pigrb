<?php

namespace App\Modules\Pigrb\Simulations;

/**
 * Résultat du moteur pour une variable et une année : valeur de référence, valeur simulée et
 * effets reçus, ou « non calculable » avec la raison (jamais zéro à la place d'une valeur
 * manquante).
 */
final class ResultatSimulation
{
    public const CALCULE = 'CALCULE';

    public const NON_CALCULABLE = 'NON_CALCULABLE';

    /**
     * @param  list<array{source: string, type: string, retard: int, effet: float}>  $contributions
     */
    private function __construct(
        public readonly ?float $reference,
        public readonly ?float $simulee,
        public readonly string $statut,
        public readonly ?string $raison,
        public readonly array $contributions,
    ) {}

    /** @param  list<array{source: string, type: string, retard: int, effet: float}>  $contributions */
    public static function calcule(float $reference, float $simulee, array $contributions): self
    {
        return new self($reference, $simulee, self::CALCULE, null, $contributions);
    }

    public static function impossible(?float $reference, string $raison): self
    {
        return new self($reference, null, self::NON_CALCULABLE, $raison, []);
    }

    public function calculable(): bool
    {
        return $this->statut === self::CALCULE;
    }

    /** Écart simulé − référence, dans l'unité de la variable. */
    public function ecart(): ?float
    {
        return $this->reference !== null && $this->simulee !== null ? $this->simulee - $this->reference : null;
    }

    /** Écart en % de la référence ; null si la référence est nulle (division impossible). */
    public function ecartPourcent(): ?float
    {
        $ecart = $this->ecart();

        return $ecart !== null && $this->reference !== null && $this->reference != 0.0 ? $ecart / $this->reference * 100 : null;
    }
}
