<?php

namespace App\Modules\Pigrb\Alertes;

/** Situation relevée par une règle lors d'un contrôle. */
final readonly class Detection
{
    public function __construct(
        public string $cle,
        public int $ficheId,
        public string $titre,
        public string $message,
        public ?float $valeurObservee = null,
        public ?float $valeurSeuil = null,
        public ?string $unite = null,
        public ?int $evaluationId = null,
        public ?int $mesureId = null,
    ) {}
}
