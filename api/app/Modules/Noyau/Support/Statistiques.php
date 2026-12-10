<?php

namespace App\Modules\Noyau\Support;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Enums\TypeStructure;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Structures\ArbreStructures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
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

    /** Longueur des séries quotidiennes (courbes d'évolution). */
    private const JOURS_SERIE = 30;

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly ArbreStructures $arbre,
    ) {}

    /**
     * @param  Structure|null  $filtre  division ou bureau : restreint chaque périmètre à cette structure
     *                                  et à ses sous-structures (le journal reste global)
     * @return array<string, mixed>
     */
    public function pour(CompteUtilisateur $moi, ?Structure $filtre = null): array
    {
        $jours = $this->bornes();
        $resultat = ['genere_le' => CarbonImmutable::now('UTC')->toIso8601ZuluString()];
        $perimetre = function (string $permission) use ($moi, $filtre): array {
            $permis = $this->autorisation->perimetre($moi, $permission);

            return $filtre === null ? $permis : array_values(array_intersect($permis, $this->arbre->couverture($filtre->id, true)));
        };

        if ($this->autorisation->possede($moi, 'noyau.demande.consulter')) {
            $resultat['demandes'] = $this->demandes($perimetre('noyau.demande.consulter'), $jours);
        }
        if ($this->autorisation->possede($moi, 'noyau.agent.consulter')) {
            $resultat['agents'] = $this->agents($perimetre('noyau.agent.consulter'), $jours);
        }
        if ($this->autorisation->possede($moi, 'noyau.compte.consulter')) {
            $resultat['comptes'] = $this->comptes($perimetre('noyau.compte.consulter'), $jours);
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
            'par_jour' => $this->serie($base(), 'soumise_le', $jours['aujourdhui']),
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
            'par_division' => $this->parDivision($perimetre),
        ];
    }

    /**
     * Agents actifs par division (la Direction à part), avec ou sans compte utilisateur.
     *
     * @param  list<int>  $perimetre
     * @return list<array{code: string, libelle: string, actifs: int, avec_compte: int}>
     */
    private function parDivision(array $perimetre): array
    {
        $lignes = DB::table('noyau.agent as a')
            ->join('noyau.agent_affectation as af', fn (JoinClause $j) => $j->on('af.agent_id', '=', 'a.id')->whereNull('af.date_fin'))
            ->leftJoin('noyau.compte_utilisateur as c', fn (JoinClause $j) => $j->on('c.agent_id', '=', 'a.id')->where('c.statut', '!=', StatutCompte::Revoque->value))
            ->where('a.statut', StatutAgent::Actif->value)
            ->whereIn('af.structure_id', $perimetre)
            ->groupBy('af.structure_id')
            ->selectRaw('af.structure_id, count(DISTINCT a.id) AS actifs, count(DISTINCT c.agent_id) AS avec_compte')
            ->get();

        $divisions = [];
        foreach ($lignes as $ligne) {
            $structure = $this->arbre->parId(self::entier($ligne->structure_id));
            if ($structure === null) {
                continue;
            }
            // Un bureau compte pour sa division ; la Direction et les divisions pour elles-mêmes.
            $division = $structure->type === TypeStructure::Bureau && $structure->parent_id !== null
                ? ($this->arbre->parId($structure->parent_id) ?? $structure)
                : $structure;
            $divisions[$division->code] ??= ['code' => $division->code, 'libelle' => $division->libelle, 'actifs' => 0, 'avec_compte' => 0];
            $divisions[$division->code]['actifs'] += self::entier($ligne->actifs);
            $divisions[$division->code]['avec_compte'] += self::entier($ligne->avec_compte);
        }
        ksort($divisions);

        return array_values($divisions);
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

        return ['total' => $base()->count()] + $this->periodes($base, 'horodatage', $jours) + [
            'trente_jours' => $base()->where('horodatage', '>=', $jours['aujourdhui']->subDays(29))->count(),
            'par_jour' => $this->serie($base(), 'horodatage', $jours['aujourdhui']),
        ];
    }

    /**
     * Nombre par jour (Kinshasa) sur les JOURS_SERIE derniers jours, aujourd'hui compris, jours vides à 0.
     *
     * @return list<array{date: string, nombre: int}>
     */
    private function serie(Builder $requete, string $colonne, CarbonImmutable $aujourdhui): array
    {
        $debut = $aujourdhui->subDays(self::JOURS_SERIE - 1);
        $parJour = $requete->reorder()
            ->where($colonne, '>=', $debut)
            ->selectRaw("to_char({$colonne} AT TIME ZONE ?, 'YYYY-MM-DD') AS jour, count(*) AS nombre", [Dates::FUSEAU])
            ->groupBy('jour')
            ->pluck('nombre', 'jour');
        $serie = [];
        for ($jour = $debut; $jour <= $aujourdhui; $jour = $jour->addDay()) {
            $date = $jour->setTimezone(Dates::FUSEAU)->toDateString();
            $serie[] = ['date' => $date, 'nombre' => self::entier($parJour[$date] ?? 0)];
        }

        return $serie;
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
