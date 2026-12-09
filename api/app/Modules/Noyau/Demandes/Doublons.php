<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Support\Matricule;
use Illuminate\Database\Eloquent\Builder;

/**
 * Agents et autres demandes susceptibles d'être la même personne que le demandeur.
 * Présélection en base sur les critères exacts, puis score calculé ici (le nom est comparé
 * sans accents ni ordre des mots, pour ne pas dépendre d'une extension PostgreSQL).
 */
final class Doublons
{
    /** Poids de chaque critère ; le score est plafonné à 1. */
    private const POIDS = [
        'MATRICULE' => 0.5,
        'NOM_PROCHE' => 0.25,
        'DATE_NAISSANCE' => 0.15,
        'TELEPHONE' => 0.15,
        'EMAIL' => 0.1,
    ];

    /** En dessous, la ressemblance n'est pas signalée (une date de naissance seule ne suffit pas). */
    private const SEUIL = 0.3;

    /** Ressemblance minimale de deux noms complets (0 à 1). */
    private const NOM_PROCHE = 0.85;

    /** @var array<int, list<array<string, mixed>>> */
    private array $cache = [];

    /**
     * Candidats classés par score décroissant (schéma CandidatDoublon).
     *
     * @return list<array<string, mixed>>
     */
    public function candidats(DemandeEnregistrement $demande): array
    {
        if (isset($this->cache[$demande->id])) {
            return $this->cache[$demande->id];
        }

        $candidats = [];

        $agents = Agent::query()
            ->where(fn (Builder $q) => $this->criteresExacts($q, $demande))
            ->limit(50)
            ->get();
        foreach ($agents as $agent) {
            $candidats[] = $this->evaluer('AGENT', $agent->uuid, $agent->nomComplet(), $agent->matricule,
                $agent->date_naissance?->toDateString(), $agent->telephone, $agent->email, $demande);
        }

        $autres = DemandeEnregistrement::query()
            ->where('id', '<>', $demande->id)
            ->where('statut', '<>', StatutDemande::Rejetee->value)
            ->where(fn (Builder $q) => $this->criteresExacts($q, $demande))
            ->limit(50)
            ->get();
        foreach ($autres as $autre) {
            $candidats[] = $this->evaluer('DEMANDE', $autre->uuid, $autre->nomComplet(), $autre->matricule,
                $autre->date_naissance->toDateString(), $autre->telephone, $autre->email, $demande);
        }

        $retenus = array_values(array_filter($candidats, fn (array $c) => $c['score'] >= self::SEUIL));
        usort($retenus, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $this->cache[$demande->id] = $retenus;
    }

    /**
     * @template TModele of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModele>  $q
     */
    private function criteresExacts(Builder $q, DemandeEnregistrement $demande): void
    {
        if ($demande->matricule !== null) {
            $q->orWhere('matricule', $demande->matricule);
        }
        $q->orWhere('telephone', $demande->telephone)
            ->orWhereRaw('lower(email) = ?', [mb_strtolower($demande->email)])
            ->orWhere('date_naissance', $demande->date_naissance->toDateString())
            ->orWhereRaw('lower(nom) = ? AND lower(postnom) = ?', [mb_strtolower($demande->nom), mb_strtolower($demande->postnom)]);
    }

    /** @return array<string, mixed> */
    private function evaluer(string $type, string $uuid, string $nom, ?string $matricule, ?string $dateNaissance,
        ?string $telephone, ?string $email, DemandeEnregistrement $demande): array
    {
        $criteres = [];
        if ($matricule !== null && $matricule === $demande->matricule) {
            $criteres[] = 'MATRICULE';
        }
        if (self::ressemblance($nom, $demande->nomComplet()) >= self::NOM_PROCHE) {
            $criteres[] = 'NOM_PROCHE';
        }
        if ($dateNaissance !== null && $dateNaissance === $demande->date_naissance->toDateString()) {
            $criteres[] = 'DATE_NAISSANCE';
        }
        if ($telephone !== null && $telephone === $demande->telephone) {
            $criteres[] = 'TELEPHONE';
        }
        if ($email !== null && mb_strtolower($email) === mb_strtolower($demande->email)) {
            $criteres[] = 'EMAIL';
        }

        $score = min(1.0, array_sum(array_map(fn (string $c) => self::POIDS[$c], $criteres)));

        return [
            'type' => $type,
            'uuid' => $uuid,
            'nom_complet' => $nom,
            'matricule' => Matricule::formater($matricule),
            'date_naissance' => $dateNaissance,
            'score' => round($score, 2),
            'criteres' => $criteres,
        ];
    }

    /** Ressemblance de deux noms complets, sans casse, accents ni ordre des mots (0 à 1). */
    public static function ressemblance(string $a, string $b): float
    {
        $a = self::cle($a);
        $b = self::cle($b);
        if ($a === '' || $b === '') {
            return 0.0;
        }
        similar_text($a, $b, $pourcentage);

        return $pourcentage / 100;
    }

    private static function cle(string $nom): string
    {
        $sansAccents = \Normalizer::normalize(mb_strtolower($nom), \Normalizer::FORM_D);
        $sansAccents = preg_replace('/[^a-z ]+/', '', is_string($sansAccents) ? $sansAccents : '') ?? '';
        $mots = array_filter(explode(' ', $sansAccents));
        sort($mots);

        return implode(' ', $mots);
    }
}
