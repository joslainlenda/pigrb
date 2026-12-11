<?php

namespace App\Modules\Pigrb\Console;

use App\Modules\Pigrb\Demonstration\ChargementDemonstration;
use Illuminate\Console\Command;

/**
 * Charge le jeu de démonstration FICTIF du module PIGRB (20 risques, évaluations, mesures,
 * alertes, données économiques). Refusé en production ; ne charge qu'une fois.
 */
class ChargerDemonstration extends Command
{
    protected $signature = 'pigrb:demonstration';

    protected $description = 'Charge 20 risques budgétaires fictifs, avec évaluations, mesures et alertes (hors production)';

    public function handle(ChargementDemonstration $chargement): int
    {
        if (app()->isProduction()) {
            $this->error('Le jeu de démonstration n\'est jamais chargé en production.');

            return self::FAILURE;
        }
        if ($chargement->donneesManquantes()) {
            $this->info(sprintf('Données économiques de démonstration ajoutées : %d jeux.', $chargement->chargerDonnees()));

            return self::SUCCESS;
        }
        if ($chargement->dejaCharge()) {
            $this->info('Le jeu de démonstration est déjà chargé.');

            return self::SUCCESS;
        }
        $bilan = $chargement->charger();
        $this->info(sprintf('Jeu de démonstration chargé : %d fiches, %d évaluations, %d mesures, %d alertes, %d jeux de données économiques.',
            $bilan['fiches'], $bilan['evaluations'], $bilan['mesures'], $bilan['alertes'], $bilan['jeux']));

        return self::SUCCESS;
    }
}
