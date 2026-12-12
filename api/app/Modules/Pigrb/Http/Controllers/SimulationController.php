<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\ModeleSimulation;
use App\Modules\Pigrb\Models\Simulation;
use App\Modules\Pigrb\Models\VariableEconomique;
use App\Modules\Pigrb\Simulations\CatalogueSimulations;
use App\Modules\Pigrb\Simulations\CycleSimulation;
use App\Modules\Pigrb\Simulations\GestionModeles;
use App\Modules\Pigrb\Simulations\MoteurSimulation;
use App\Modules\Pigrb\Simulations\PresentationSimulation;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Transmissions, simulations et tests de résistance (PIGRB, étape 5f) : catalogue, modèles et
 * coefficients, simulations, exécutions (versions figées) et circuit de validation.
 */
class SimulationController extends Controller
{
    public function __construct(
        private readonly GestionModeles $modeles,
        private readonly CycleSimulation $cycle,
        private readonly PresentationSimulation $presentation,
        private readonly Autorisation $autorisation,
    ) {}

    /** GET /simulations/catalogue */
    public function catalogue(Request $request): JsonResponse
    {
        $moi = $this->moi($request);

        return response()->json([
            'modeles' => ModeleSimulation::query()->where('statut', 'ACTIF')->withCount('coefficients')->orderBy('libelle')->get()
                ->map(fn (ModeleSimulation $m) => $this->presentation->modele($m, false))->values()->all(),
            'variables' => VariableEconomique::query()->where('actif', true)->orderBy('ordre')->orderBy('id')->get()
                ->map(fn (VariableEconomique $v) => $this->presentation->variable($v))->values()->all(),
            'types' => Simulation::TYPES,
            'types_coefficient' => array_map(fn (array $t) => ['libelle' => $t[0], 'formule' => $t[1]], MoteurSimulation::TYPES),
            'modes' => MoteurSimulation::MODES,
            'profils' => MoteurSimulation::PROFILS,
            'agregations' => MoteurSimulation::AGREGATIONS,
            'peut_executer' => $this->autorisation->possede($moi, CatalogueSimulations::PERMISSION_EXECUTER),
            'peut_valider' => $this->autorisation->possede($moi, CatalogueSimulations::PERMISSION_VALIDER),
            'peut_gerer_modeles' => $this->modeles->peutGerer($moi),
        ]);
    }

    /** GET /modeles-simulation */
    public function modeles(Request $request): JsonResponse
    {
        $moi = $this->moi($request);

        return response()->json([
            'donnees' => ModeleSimulation::query()->withCount('coefficients')->orderBy('statut')->orderBy('libelle')->get()
                ->map(fn (ModeleSimulation $m) => $this->presentation->modele($m, false))->values()->all(),
            'peut_gerer' => $this->modeles->peutGerer($moi),
        ]);
    }

    /** POST /modeles-simulation */
    public function creerModele(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $modele = $this->modeles->creer($moi, $this->entree($request, ['code', 'libelle', 'description', 'agregation', 'coefficients']));

        return $this->detailModele($modele->refresh(), 201);
    }

    /** GET /modeles-simulation/{uuid} */
    public function modele(Request $request, string $uuid): JsonResponse
    {
        $this->moi($request);

        return $this->detailModele(ModeleSimulation::query()->where('uuid', $uuid)->firstOrFail());
    }

    /** PATCH /modeles-simulation/{uuid} */
    public function modifierModele(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $modele = ModeleSimulation::query()->where('uuid', $uuid)->firstOrFail();
        VerrouOptimiste::exiger($request, $modele);
        $this->modeles->modifier($moi, $modele, $this->entree($request, ['libelle', 'description', 'agregation', 'statut', 'coefficients']));

        return $this->detailModele($modele->refresh());
    }

    /** GET /simulations */
    public function index(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $filtres = $request->validate([
            'statut' => ['nullable', Rule::in(Simulation::STATUTS)],
            'type' => ['nullable', Rule::in(array_keys(Simulation::TYPES))],
            'fiche' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $requete = $this->visibles($moi)->with(['modele', 'auteur.agent', 'versions']);
        foreach (['statut', 'type'] as $champ) {
            if (is_string($filtres[$champ] ?? null)) {
                $requete->where($champ, $filtres[$champ]);
            }
        }
        if (is_string($filtres['fiche'] ?? null)) {
            $fiche = $filtres['fiche'];
            $requete->whereHas('risques', fn (Builder $q) => $q->where('uuid', $fiche));
        }
        $parPage = is_numeric($filtres['par_page'] ?? null) ? (int) $filtres['par_page'] : 25;
        $page = $requete->orderByDesc('id')->paginate($parPage);

        return response()->json([
            'donnees' => collect($page->items())->map(fn (Simulation $s) => $this->presentation->resume($s))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
            'peut_executer' => $this->autorisation->possede($moi, CatalogueSimulations::PERMISSION_EXECUTER),
        ]);
    }

    /** POST /simulations */
    public function store(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $simulation = $this->cycle->creer($moi, $this->entree($request, CycleSimulation::CHAMPS));

        return $this->detail($moi, $simulation->refresh(), 201);
    }

    /** GET /simulations/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);

        return $this->detail($moi, $this->trouver($moi, $uuid));
    }

    /** PATCH /simulations/{uuid} */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $simulation = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $simulation);
        $this->cycle->modifier($moi, $simulation, $this->entree($request, CycleSimulation::CHAMPS));

        return $this->detail($moi, $simulation->refresh());
    }

    /** DELETE /simulations/{uuid} */
    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $this->cycle->supprimer($moi, $this->trouver($moi, $uuid));

        return response()->json(null, 204);
    }

    /** POST /simulations/{uuid}/executions : nouvelle version figée, sous If-Match. */
    public function executer(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $simulation = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $simulation);
        $this->cycle->executer($moi, $simulation);

        return $this->detail($moi, $simulation->refresh(), 201);
    }

    /** POST /simulations/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $simulation = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $simulation);
        $action = $request->input('action');
        $motif = $request->input('motif');
        $this->cycle->transition($moi, $simulation, is_string($action) ? $action : '', is_string($motif) ? $motif : null);

        return $this->detail($moi, $simulation->refresh());
    }

    /** GET /simulations/{uuid}/versions/{numero} */
    public function version(Request $request, string $uuid, int $numero): JsonResponse
    {
        $moi = $this->moi($request);
        $simulation = $this->trouver($moi, $uuid);
        $version = $simulation->versions()->where('numero', $numero)->firstOrFail();

        return response()->json($this->presentation->version($version));
    }

    /** @return Builder<Simulation> */
    private function visibles(CompteUtilisateur $moi): Builder
    {
        return Simulation::query()->where(fn (Builder $q) => $q->where('statut', '!=', 'BROUILLON')->orWhere('cree_par', $moi->id));
    }

    private function trouver(CompteUtilisateur $moi, string $uuid): Simulation
    {
        return $this->visibles($moi)->where('uuid', $uuid)->firstOrFail();
    }

    private function detail(CompteUtilisateur $moi, Simulation $simulation, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($simulation, $moi, null), $statut), $simulation);
    }

    private function detailModele(ModeleSimulation $modele, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->modele($modele, true), $statut), $modele);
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
