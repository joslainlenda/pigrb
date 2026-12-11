<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Donnees\CalculIndicateurs;
use App\Modules\Pigrb\Donnees\CatalogueDonnees;
use App\Modules\Pigrb\Donnees\CycleJeu;
use App\Modules\Pigrb\Donnees\DonneesRetenues;
use App\Modules\Pigrb\Donnees\PresentationDonnees;
use App\Modules\Pigrb\Models\JeuDonnees;
use App\Modules\Pigrb\Models\Observation;
use App\Modules\Pigrb\Models\SourceDonnees;
use App\Modules\Pigrb\Models\VariableEconomique;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Données économiques (PIGRB, étape 5e) : catalogue, jeux de données et leur circuit, tableau
 * des données retenues, arbitrage et indicateurs dérivés.
 */
class DonneeController extends Controller
{
    public function __construct(
        private readonly CycleJeu $cycle,
        private readonly DonneesRetenues $retenues,
        private readonly CalculIndicateurs $indicateurs,
        private readonly PresentationDonnees $presentation,
        private readonly Autorisation $autorisation,
    ) {}

    /** GET /donnees/catalogue */
    public function catalogue(Request $request): JsonResponse
    {
        $moi = $this->moi($request);

        return response()->json([
            'variables' => VariableEconomique::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get()
                ->map(fn (VariableEconomique $v) => $this->presentation->variable($v))->values()->all(),
            'sources' => SourceDonnees::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get()
                ->map(fn (SourceDonnees $s) => $this->presentation->source($s))->values()->all(),
            'natures' => CatalogueDonnees::NATURES,
            'peut_saisir' => $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_SAISIR),
            'peut_valider' => $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_VALIDER),
        ]);
    }

    /** GET /jeux-donnees */
    public function index(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $filtres = $request->validate([
            'statut' => ['nullable', Rule::in(JeuDonnees::STATUTS)],
            'source' => ['nullable', 'string', 'max:30'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $requete = $this->visibles($moi)->with(['source', 'auteur.agent'])->withCount('observations');
        if (is_string($filtres['statut'] ?? null)) {
            $requete->where('statut', $filtres['statut']);
        }
        if (is_string($filtres['source'] ?? null)) {
            $source = $filtres['source'];
            $requete->whereHas('source', fn (Builder $q) => $q->where('code', $source));
        }
        $parPage = is_numeric($filtres['par_page'] ?? null) ? (int) $filtres['par_page'] : 25;
        $page = $requete->orderByDesc('id')->paginate($parPage);

        return response()->json([
            'donnees' => collect($page->items())->map(fn (JeuDonnees $j) => $this->presentation->resume($j))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
            'peut_saisir' => $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_SAISIR),
        ]);
    }

    /** POST /jeux-donnees */
    public function store(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $jeu = $this->cycle->creer($moi, $this->entree($request, ['source_code', 'libelle', 'description', 'date_publication', 'observations']));

        return $this->detail($moi, $jeu->refresh(), 201);
    }

    /** GET /jeux-donnees/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);

        return $this->detail($moi, $this->trouver($moi, $uuid));
    }

    /** PATCH /jeux-donnees/{uuid} */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $jeu = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $jeu);
        $this->cycle->modifier($moi, $jeu, $this->entree($request, ['source_code', 'libelle', 'description', 'date_publication', 'observations']));

        return $this->detail($moi, $jeu->refresh());
    }

    /** DELETE /jeux-donnees/{uuid} */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $this->cycle->supprimer($moi, $this->trouver($moi, $uuid));

        return response()->json(null, 204);
    }

    /** POST /jeux-donnees/{uuid}/import : fichier CSV ou xlsx, sous If-Match. */
    public function importer(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $jeu = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $jeu);
        $fichier = $request->file('fichier');
        $this->cycle->importer($moi, $jeu, $fichier instanceof UploadedFile ? $fichier : null, $request->boolean('remplacer'));

        return $this->detail($moi, $jeu->refresh());
    }

    /** POST /jeux-donnees/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $jeu = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $jeu);
        $action = $request->input('action');
        $motif = $request->input('motif');
        $this->cycle->transition($moi, $jeu, is_string($action) ? $action : '', is_string($motif) ? $motif : null);

        return $this->detail($moi, $jeu->refresh());
    }

    /** GET /donnees : tableau annuel des données retenues. */
    public function tableau(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        [$debut, $fin] = $this->annees($request);
        $periodes = array_map('strval', range($debut, $fin));
        $requete = VariableEconomique::query()->where('actif', true)->orderBy('ordre')->orderBy('id');
        $domaine = $request->query('domaine');
        if (is_string($domaine) && $domaine !== '') {
            $requete->where('domaine', $domaine);
        }
        $variables = $requete->get();
        $this->retenues->precharger($variables->map(fn (VariableEconomique $v) => $v->id)->values()->all(), $periodes);

        $aArbitrer = 0;
        $lignes = $variables->map(function (VariableEconomique $v) use ($periodes, &$aArbitrer) {
            return [
                'variable' => $this->presentation->variable($v),
                'cellules' => array_map(function (string $p) use ($v, &$aArbitrer) {
                    $r = $this->retenues->pour($v->id, $p);
                    $aArbitrer += $r['statut'] === DonneesRetenues::A_ARBITRER ? 1 : 0;

                    return [
                        'periode' => $p,
                        'statut' => $r['statut'],
                        'valeur' => $r['observation']?->nombre(),
                        'nature' => $r['observation']?->nature,
                        'source' => $r['observation']?->jeu->source->code,
                        'nombre_sources' => count($r['candidates']),
                    ];
                }, $periodes),
            ];
        })->values()->all();

        return response()->json([
            'periodes' => $periodes,
            'lignes' => $lignes,
            'a_arbitrer' => $aArbitrer,
            'peut_arbitrer' => $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_VALIDER),
        ]);
    }

    /** GET /donnees/{variable}/{periode} : valeurs validées et donnée retenue. */
    public function cellule(Request $request, string $variable, string $periode): JsonResponse
    {
        $moi = $this->moi($request);
        $v = VariableEconomique::query()->where('code', $variable)->firstOrFail();

        return response()->json($this->presentationCellule($moi, $v, $periode));
    }

    /** PUT /donnees/{variable}/{periode}/arbitrage */
    public function arbitrer(Request $request, string $variable, string $periode): JsonResponse
    {
        $moi = $this->moi($request);
        $v = VariableEconomique::query()->where('code', $variable)->firstOrFail();
        $this->retenues->arbitrer($moi, $v, $periode, $this->entree($request, ['observation_uuid', 'justification']));

        return response()->json($this->presentationCellule($moi, $v, $periode));
    }

    /** GET /indicateurs : indicateurs dérivés par année. */
    public function indicateurs(Request $request): JsonResponse
    {
        $this->moi($request);
        [$debut, $fin] = $this->annees($request);
        $codes = ['PIB_NOMINAL', 'PIB_REEL', 'IPC_MOYEN', 'TAUX_CHANGE_MOYEN', 'RECETTES_TOTALES', 'DEPENSES_TOTALES', 'SOLDE_BUDGETAIRE', 'DETTE_PUBLIQUE'];
        $ids = VariableEconomique::query()->whereIn('code', $codes)->get()->map(fn (VariableEconomique $v) => $v->id)->values()->all();
        $this->retenues->precharger($ids, array_map('strval', range($debut - 1, $fin)));

        $annees = [];
        foreach (range($debut, $fin) as $annee) {
            $annees[] = ['periode' => (string) $annee, 'valeurs' => array_map(fn ($r) => $r->enTableau(), $this->indicateurs->annee($annee))];
        }

        return response()->json([
            'indicateurs' => collect(CalculIndicateurs::INDICATEURS)->map(fn (array $i, string $code) => [
                'code' => $code, 'libelle' => $i[0], 'unite' => $i[1], 'formule' => $i[2],
            ])->values()->all(),
            'annees' => $annees,
        ]);
    }

    /** @return array<string, mixed> */
    private function presentationCellule(CompteUtilisateur $moi, VariableEconomique $v, string $periode): array
    {
        $r = $this->retenues->pour($v->id, $periode);
        $arbitrage = $r['arbitrage'];

        return [
            'variable' => $this->presentation->variable($v),
            'periode' => $periode,
            'statut' => $r['statut'],
            'retenue' => $r['observation'] === null ? null : $this->presentation->candidate($r['observation']),
            'candidates' => array_map(fn (Observation $o) => $this->presentation->candidate($o), $r['candidates']),
            'arbitrage' => $arbitrage === null ? null : [
                'justification' => $arbitrage->justification,
                'par' => ($arbitrage->modificateur ?? $arbitrage->auteur)?->agent->nomComplet(),
                'le' => ($arbitrage->modifie_le ?? $arbitrage->cree_le)->utc()->toIso8601ZuluString(),
            ],
            'peut_arbitrer' => $this->autorisation->possede($moi, CatalogueDonnees::PERMISSION_VALIDER) && count($r['candidates']) > 0,
        ];
    }

    /** @return array{0: int, 1: int} */
    private function annees(Request $request): array
    {
        $valide = $request->validate([
            'debut' => ['nullable', 'integer', 'between:1990,2100'],
            'fin' => ['nullable', 'integer', 'between:1990,2100', 'gte:debut'],
        ]);
        $fin = is_numeric($valide['fin'] ?? null) ? (int) $valide['fin'] : (int) now()->format('Y');
        $debut = is_numeric($valide['debut'] ?? null) ? (int) $valide['debut'] : $fin - 7;
        if ($fin - $debut > 30) {
            $debut = $fin - 30;
        }

        return [$debut, $fin];
    }

    /** @return Builder<JeuDonnees> */
    private function visibles(CompteUtilisateur $moi): Builder
    {
        return JeuDonnees::query()->where(fn (Builder $q) => $q->where('statut', '!=', 'BROUILLON')->orWhere('cree_par', $moi->id));
    }

    private function trouver(CompteUtilisateur $moi, string $uuid): JeuDonnees
    {
        return $this->visibles($moi)->where('uuid', $uuid)->firstOrFail();
    }

    private function detail(CompteUtilisateur $moi, JeuDonnees $jeu, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($jeu, $moi), $statut), $jeu);
    }

    /**
     * @param  list<string>  $champs
     * @return array<string, mixed>
     */
    private function entree(Request $request, array $champs): array
    {
        $entree = [];
        foreach ($champs as $champ) {
            if ($request->exists($champ)) {
                $entree[$champ] = $request->input($champ);
            }
        }

        return $entree;
    }

    private function moi(Request $request): CompteUtilisateur
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        return $moi;
    }
}
