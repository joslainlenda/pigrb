<?php

namespace App\Modules\Noyau\Support;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Compteurs du tableau de bord et des listes. Chaque rubrique n'est calculée que si le compte a la
 * permission de consulter la liste correspondante, et dans le même périmètre qu'elle. Les jours
 * s'entendent en heure de Kinshasa.
 */
final class Statistiques
{
    /** Délai validé par la DEAMB au-delà duquel une demande non traitée est signalée. */
    private const JOURS_ALERTE = 10;

    public function __construct(private readonly Autorisation $autorisation) {}

    /** @return array<string, mixed> */
    public function pour(CompteUtilisateur $moi): array
    {
        $jours = $this->bornes();
        $resultat = ['genere_le' => CarbonImmutable::now('UTC')->toIso8601ZuluString()];

        if ($this->autorisation->possede($moi, 'noyau.demande.consulter')) {
            $resultat['demandes'] = $this->demandes($this->autorisation->perimetre($moi, 'noyau.demande.consulter'), $jours);
        }
        if ($this->autorisation->possede($moi, 'noyau.agent.consulter')) {
            $resultat['agents'] = $this->agents($this->autorisation->perimetre($moi, 'noyau.agent.consulter'), $jours);
        }
        if ($this->autorisation->possede($moi, 'noyau.compte.consulter')) {
            $resultat['comptes'] = $this->comptes($this->autorisation->perimetre($moi, 'noyau.compte.consulter'), $jours);
        }
        if ($this->autorisation->possede($moi, 'noyau.audit.consulter')) {
            $resultat['journal'] = $this->journal($jours);
        }

        return $resultat;
    }

    /**
     * @param  list<int>  $perimetre
     * @param  array{aujourdhui: CarbonImmutable, hier: CarbonImmutable, sept_jours: CarbonImmutable}  $jours
     * @return array<string, mixed>
     */
    private function demandes(array $perimetre, array $jours): array
    {
        $base = fn (): Builder => DemandeEnregistrement::query()->whereIn('bureau_id', $perimetre)->toBase();

        return [
            'total' => $base()->count(),
            'par_statut' => $this->parValeur($base(), 'statut', StatutDemande::cases()),
            'en_retard' => $base()->whereIn('statut', [StatutDemande::EnAttente->value, StatutDemande::EnVerification->value])
                ->where('soumise_le', '<', $jours['aujourdhui']->subDays(self::JOURS_ALERTE))->count(),
            'recues' => $this->periodes($base, 'soumise_le', $jours),
        ];
    }

    /**
     * @param  list<int>  $perimetre
     * @param  array{aujourdhui: CarbonImmutable, hier: CarbonImmutable, sept_jours: CarbonImmutable}  $jours
     * @return array<string, mixed>
     */
    private function agents(array $perimetre, array $jours): array
    {
        $base = fn (): Builder => Agent::query()->dansStructures($perimetre)->toBase();
        // Agents enregistrés par le formulaire public : demandes acceptées (création ou fusion).
        $acceptees = fn (): Builder => DemandeEnregistrement::query()->whereIn('bureau_id', $perimetre)
            ->where('statut', StatutDemande::Acceptee->value)->toBase();

        return [
            'total' => $base()->count(),
            'par_statut' => $this->parValeur($base(), 'statut', StatutAgent::cases()),
            'sans_compte' => Agent::query()->dansStructures($perimetre)
                ->where('statut', StatutAgent::Actif->value)->whereDoesntHave('compte')->count(),
            'acceptes' => ['total' => $acceptees()->count()] + $this->periodes($acceptees, 'traitee_le', $jours),
        ];
    }

    /**
     * @param  list<int>  $perimetre
     * @param  array{aujourdhui: CarbonImmutable, hier: CarbonImmutable, sept_jours: CarbonImmutable}  $jours
     * @return array<string, mixed>
     */
    private function comptes(array $perimetre, array $jours): array
    {
        $ids = CompteUtilisateur::query()->whereHas('agent', fn ($a) => $a->dansStructures($perimetre))->pluck('id');
        $base = fn (): Builder => DB::table('noyau.compte_utilisateur')->whereIn('id', $ids);
        $connexions = fn (string $resultat): Builder => DB::table('audit.connexion')->whereIn('compte_id', $ids)
            ->where('resultat', $resultat)->where('horodatage', '>=', $jours['aujourdhui']);

        return [
            'total' => $ids->count(),
            'par_statut' => $this->parValeur($base(), 'statut', StatutCompte::cases()),
            'connectes_aujourdhui' => $connexions('SUCCES')->distinct()->count('compte_id'),
            'echecs_aujourdhui' => $connexions('ECHEC')->count(),
        ];
    }

    /**
     * @param  array{aujourdhui: CarbonImmutable, hier: CarbonImmutable, sept_jours: CarbonImmutable}  $jours
     * @return array<string, mixed>
     */
    private function journal(array $jours): array
    {
        $base = fn (): Builder => DB::table('audit.evenement');

        $parJour = DB::table('audit.evenement')
            ->where('horodatage', '>=', $jours['sept_jours'])
            ->selectRaw("to_char(horodatage AT TIME ZONE ?, 'YYYY-MM-DD') AS jour, count(*) AS nombre", [Dates::FUSEAU])
            ->groupBy('jour')
            ->pluck('nombre', 'jour');
        $serie = [];
        for ($jour = $jours['sept_jours']; $jour <= $jours['aujourdhui']; $jour = $jour->addDay()) {
            $date = $jour->setTimezone(Dates::FUSEAU)->toDateString();
            $serie[] = ['date' => $date, 'nombre' => self::entier($parJour[$date] ?? 0)];
        }

        return ['total' => $base()->count()] + $this->periodes($base, 'horodatage', $jours) + [
            'trente_jours' => $base()->where('horodatage', '>=', $jours['aujourdhui']->subDays(29))->count(),
            'par_jour' => $serie,
        ];
    }

    /**
     * Aujourd'hui, hier et les 7 derniers jours (aujourd'hui compris).
     *
     * @param  callable(): Builder  $base
     * @param  array{aujourdhui: CarbonImmutable, hier: CarbonImmutable, sept_jours: CarbonImmutable}  $jours
     * @return array{aujourdhui: int, hier: int, sept_jours: int}
     */
    private function periodes(callable $base, string $colonne, array $jours): array
    {
        return [
            'aujourdhui' => $base()->where($colonne, '>=', $jours['aujourdhui'])->count(),
            'hier' => $base()->where($colonne, '>=', $jours['hier'])->where($colonne, '<', $jours['aujourdhui'])->count(),
            'sept_jours' => $base()->where($colonne, '>=', $jours['sept_jours'])->count(),
        ];
    }

    /**
     * Nombre par valeur d'une colonne, toutes les valeurs de l'énumération présentes (0 par défaut).
     *
     * @param  array<int, \BackedEnum>  $valeurs
     * @return array<string, int>
     */
    private function parValeur(Builder $requete, string $colonne, array $valeurs): array
    {
        $comptes = $requete->reorder()->groupBy($colonne)
            ->selectRaw("{$colonne} AS valeur, count(*) AS nombre")->pluck('nombre', 'valeur');
        $resultat = [];
        foreach ($valeurs as $valeur) {
            $resultat[(string) $valeur->value] = self::entier($comptes[$valeur->value] ?? 0);
        }

        return $resultat;
    }

    private static function entier(mixed $valeur): int
    {
        return is_numeric($valeur) ? (int) $valeur : 0;
    }

    /**
     * Débuts de journée (Kinshasa), exprimés en UTC.
     *
     * @return array{aujourdhui: CarbonImmutable, hier: CarbonImmutable, sept_jours: CarbonImmutable}
     */
    private function bornes(): array
    {
        $aujourdhui = CarbonImmutable::now(Dates::FUSEAU)->startOfDay();

        return [
            'aujourdhui' => $aujourdhui->utc(),
            'hier' => $aujourdhui->subDay()->utc(),
            'sept_jours' => $aujourdhui->subDays(6)->utc(),
        ];
    }
}
