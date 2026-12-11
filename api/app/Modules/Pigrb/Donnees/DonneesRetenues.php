<?php

namespace App\Modules\Pigrb\Donnees;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\DonneeRetenue;
use App\Modules\Pigrb\Models\Observation;
use App\Modules\Pigrb\Models\VariableEconomique;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Donnée retenue pour une variable et une période, parmi les observations des jeux VALIDÉS :
 * - ARBITREE : un analyste a choisi l'observation, avec sa justification ;
 * - UNIQUE : une seule valeur validée (ou toutes égales), retenue d'office ;
 * - A_ARBITRER : des sources validées divergent et personne n'a encore tranché ;
 * - AUCUNE : aucune observation validée.
 * Seules ARBITREE et UNIQUE donnent une valeur ; jamais de zéro par défaut.
 */
final class DonneesRetenues
{
    public const ARBITREE = 'ARBITREE';

    public const UNIQUE = 'UNIQUE';

    public const A_ARBITRER = 'A_ARBITRER';

    public const AUCUNE = 'AUCUNE';

    /** @var array<string, array{statut: string, observation: Observation|null, candidates: list<Observation>, arbitrage: DonneeRetenue|null}> */
    private array $cache = [];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Journal $journal,
    ) {}

    /**
     * Charge d'un coup les variables et périodes demandées (évite une requête par cellule).
     *
     * @param  array<int, int>  $variables
     * @param  list<string>  $periodes
     */
    public function precharger(array $variables, array $periodes): void
    {
        $observations = Observation::query()->with(['jeu.source'])
            ->whereIn('variable_id', $variables)->whereIn('periode', $periodes)
            ->whereHas('jeu', fn ($q) => $q->where('statut', 'VALIDE'))
            ->orderByDesc('id')->get();
        $arbitrages = DonneeRetenue::query()->with(['observation.jeu.source', 'auteur.agent', 'modificateur.agent'])
            ->whereIn('variable_id', $variables)->whereIn('periode', $periodes)->get()
            ->keyBy(fn (DonneeRetenue $d) => $d->variable_id.'|'.$d->periode);
        $groupes = [];
        foreach ($observations as $o) {
            $groupes[$o->variable_id.'|'.$o->periode][] = $o;
        }
        foreach ($variables as $v) {
            foreach ($periodes as $p) {
                $cle = $v.'|'.$p;
                $this->cache[$cle] = $this->resoudre($groupes[$cle] ?? [], $arbitrages->get($cle));
            }
        }
    }

    /** @return array{statut: string, observation: Observation|null, candidates: list<Observation>, arbitrage: DonneeRetenue|null} */
    public function pour(int $variable, string $periode): array
    {
        $cle = $variable.'|'.$periode;
        if (! isset($this->cache[$cle])) {
            $this->precharger([$variable], [$periode]);
        }

        return $this->cache[$cle];
    }

    /** Valeur retenue d'une variable (par son code), ou null avec la raison. */
    public function valeur(string $code, string $periode, ?string &$raison = null): ?float
    {
        $variable = VariableEconomique::query()->where('code', $code)->first();
        if ($variable === null) {
            $raison = "Variable {$code} absente du catalogue.";

            return null;
        }
        $retenue = $this->pour($variable->id, $periode);
        $raison = match ($retenue['statut']) {
            self::AUCUNE => "{$variable->libelle} {$periode} : aucune donnée validée.",
            self::A_ARBITRER => "{$variable->libelle} {$periode} : sources divergentes, à arbitrer.",
            default => null,
        };

        return $retenue['observation']?->nombre();
    }

    /**
     * Arbitrage : retient une observation validée de la variable et de la période, avec sa
     * justification. Un nouvel arbitrage remplace le précédent (journalisé avant / après).
     *
     * @param  array<string, mixed>  $entree
     */
    public function arbitrer(CompteUtilisateur $moi, VariableEconomique $variable, string $periode, array $entree): void
    {
        if (! $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_VALIDER)) {
            throw new AuthorizationException('Permission requise : '.CatalogueDonnees::PERMISSION_VALIDER.'.');
        }
        $valide = Validator::make($entree, [
            'observation_uuid' => ['required', 'uuid'],
            'justification' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'observation_uuid.required' => 'Choisissez la valeur à retenir.',
            'justification.required' => 'La justification est obligatoire.',
            'justification.min' => 'La justification doit compter 5 caractères au moins.',
        ])->validate();

        $observation = Observation::query()->where('uuid', $valide['observation_uuid'])
            ->where('variable_id', $variable->id)->where('periode', $periode)
            ->whereHas('jeu', fn ($q) => $q->where('statut', 'VALIDE'))->first();
        if ($observation === null) {
            throw ValidationException::withMessages(['observation_uuid' => 'Cette valeur n\'est pas une observation validée de cette variable pour cette période.']);
        }

        $justification = is_string($valide['justification']) ? trim($valide['justification']) : '';
        DB::transaction(function () use ($variable, $periode, $observation, $justification): void {
            $existante = DonneeRetenue::query()->where('variable_id', $variable->id)->where('periode', $periode)->lockForUpdate()->first();
            $avant = $existante === null ? null : ['observation' => $existante->observation->uuid, 'justification' => $existante->justification];
            $retenue = $existante ?? new DonneeRetenue(['uuid' => (string) Str::uuid(), 'variable_id' => $variable->id, 'periode' => $periode]);
            $retenue->fill(['observation_id' => $observation->id, 'justification' => $justification])->save();
            $this->journal->enregistrer('pigrb.donnees.arbitrer', 'donnee_retenue', $retenue->uuid, $avant, [
                'variable' => $variable->code, 'periode' => $periode, 'observation' => $observation->uuid,
                'valeur' => $observation->valeur, 'justification' => $justification,
            ]);
        });
        unset($this->cache[$variable->id.'|'.$periode]);
    }

    /**
     * @param  list<Observation>  $candidates
     * @return array{statut: string, observation: Observation|null, candidates: list<Observation>, arbitrage: DonneeRetenue|null}
     */
    private function resoudre(array $candidates, ?DonneeRetenue $arbitrage): array
    {
        if ($arbitrage !== null) {
            return ['statut' => self::ARBITREE, 'observation' => $arbitrage->observation, 'candidates' => $candidates, 'arbitrage' => $arbitrage];
        }
        if ($candidates === []) {
            return ['statut' => self::AUCUNE, 'observation' => null, 'candidates' => [], 'arbitrage' => null];
        }
        $valeurs = array_unique(array_map(fn (Observation $o) => (string) round($o->nombre(), 4), $candidates));

        return count($valeurs) === 1
            ? ['statut' => self::UNIQUE, 'observation' => $candidates[0], 'candidates' => $candidates, 'arbitrage' => null]
            : ['statut' => self::A_ARBITRER, 'observation' => null, 'candidates' => $candidates, 'arbitrage' => null];
    }
}
