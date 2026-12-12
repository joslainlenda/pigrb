<?php

namespace App\Modules\Pigrb\TableauDeBord;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Modules\Pigrb\Evaluation\Cartographie;
use App\Modules\Pigrb\Mesures\CalculMesure;
use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\Drb;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Modules\Pigrb\Models\MesureAttenuation;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Models\Simulation;
use App\Modules\Pigrb\Passifs\PresentationPassif;
use App\Modules\Pigrb\Registre\FichesVisibles;

/**
 * Tableau de bord du module PIGRB : indicateurs généraux (registre et criticité, repris de la
 * cartographie), financiers (pertes par période, passifs éventuels), de mesures et de circuit
 * (ce qui attend une décision). Aucune valeur manquante n'est comptée pour zéro.
 */
final class TableauDeBordPigrb
{
    public function __construct(
        private readonly Cartographie $cartographie,
        private readonly FichesVisibles $fichesVisibles,
        private readonly PresentationPassif $passifs,
    ) {}

    /** @return array<string, mixed> */
    public function pour(CompteUtilisateur $moi): array
    {
        $carte = $this->cartographie->pour($moi, []);
        $risques = is_array($carte['risques']) ? $carte['risques'] : [];

        $parStatut = [];
        foreach (StatutCircuit::cases() as $statut) {
            $parStatut[] = [
                'statut' => $statut->value,
                'nombre' => $this->fichesVisibles->requete($moi)->where('statut_circuit', $statut->value)->count(),
            ];
        }

        $aujourdhui = Dates::aujourdhui();
        $mesures = MesureAttenuation::query()->whereHas('fiche', fn ($q) => $q->where('statut_circuit', '<>', StatutCircuit::Brouillon->value))->get();
        $enCours = $mesures->reject(fn (MesureAttenuation $m) => in_array($m->statut, CalculMesure::TERMINES, true));
        $avancements = array_values(array_map('floatval', $enCours->pluck('avancement')->filter(fn ($a) => is_numeric($a))->all()));
        // Taux d'exécution global : sur les seules mesures dont les deux coûts sont renseignés.
        $estime = null;
        $execute = null;
        foreach ($mesures as $m) {
            if ($m->cout_estime !== null && $m->cout_execute !== null) {
                $estime = round(($estime ?? 0.0) + $m->cout_estime, 3);
                $execute = round(($execute ?? 0.0) + $m->cout_execute, 3);
            }
        }

        $alertes = Alerte::query()->whereIn('statut', Alerte::OUVERTES)->get();

        return [
            'genere_le' => now()->utc()->toIso8601ZuluString(),
            'unite_montant' => 'MDS_CDF',
            'risques' => [
                'indicateurs' => $carte['indicateurs'],
                'methode' => $carte['methode'],
                'par_classe' => $carte['par_classe'],
                'par_famille' => $carte['par_famille'],
                'premiers' => array_slice($risques, 0, 5),
            ],
            'financier' => [
                'pertes_par_periode' => $carte['pertes_par_periode'],
                'passifs' => $this->passifs->synthese(PassifEventuel::query()->get()),
            ],
            'mesures' => [
                'total' => $mesures->count(),
                'par_statut' => array_map(fn (string $s) => ['statut' => $s, 'nombre' => $mesures->where('statut', $s)->count()], MesureAttenuation::STATUTS),
                'en_retard' => $mesures->filter(fn (MesureAttenuation $m) => CalculMesure::enRetard($m, $aujourdhui))->count(),
                'avancement_moyen' => CalculMesure::moyenne($avancements, 'moyenne de l\'avancement des mesures non terminées',
                    'Aucune mesure en cours n\'a d\'avancement renseigné.')->enTableau(),
                'taux_execution' => CalculMesure::tauxExecution($execute, $estime)->enTableau(),
            ],
            'circuit' => [
                'fiches' => $parStatut,
                'evaluations_soumises' => Evaluation::query()->where('statut', StatutEvaluation::Soumise->value)->count(),
                'evaluations_a_corriger' => Evaluation::query()->where('statut', StatutEvaluation::ACorriger->value)->count(),
                'jeux_soumis' => JeuDonnees::query()->where('statut', 'SOUMIS')->count(),
                'simulations_soumises' => Simulation::query()->where('statut', 'SOUMISE')->count(),
                'drb_soumises' => Drb::query()->where('statut', 'SOUMISE')->count(),
                'drb_validees_non_diffusees' => Drb::query()->where('statut', 'VALIDEE')->count(),
            ],
            'alertes' => [
                'ouvertes' => $alertes->count(),
                'par_niveau' => array_map(fn (string $n) => ['niveau' => $n, 'nombre' => $alertes->where('niveau', $n)->count()], Alerte::NIVEAUX),
            ],
        ];
    }
}
