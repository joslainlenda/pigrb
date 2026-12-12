<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Drb\CatalogueDrb;
use App\Modules\Pigrb\Drb\CriteresDrb;
use App\Modules\Pigrb\Drb\CycleDrb;
use App\Modules\Pigrb\Drb\PresentationDrb;
use App\Modules\Pigrb\Models\CritereDrb;
use App\Modules\Pigrb\Models\Drb;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Déclaration sur les risques budgétaires (PIGRB, étape 5h) : critères, sélection, production, circuit. */
class DrbController extends Controller
{
    public function __construct(
        private readonly CycleDrb $cycle,
        private readonly CriteresDrb $criteres,
        private readonly PresentationDrb $presentation,
    ) {}

    /** GET /drb/criteres */
    public function criteres(Request $request): JsonResponse
    {
        $moi = $this->moi($request);

        return response()->json([
            'criteres' => CritereDrb::query()->orderBy('ordre')->get()->map(fn (CritereDrb $c) => $this->criteres->presenter($c))->values()->all(),
            'types' => array_map(fn (array $t) => ['libelle' => $t[0], 'parametre' => $t[1], 'explication' => $t[2]], CatalogueDrb::TYPES),
            'statuts' => CatalogueDrb::LIBELLES_STATUT,
            'peut_regler' => $this->criteres->peutRegler($moi),
            'peut_preparer' => $this->cycle->peutPreparer($moi),
            'peut_valider' => $this->cycle->peutValider($moi),
        ]);
    }

    /** PATCH /drb/criteres/{code} */
    public function reglerCritere(Request $request, string $code): JsonResponse
    {
        $moi = $this->moi($request);
        $critere = CritereDrb::query()->where('code', $code)->firstOrFail();
        VerrouOptimiste::exiger($request, $critere);
        $this->criteres->modifier($moi, $critere, $this->entree($request, ['libelle', 'description', 'actif', 'classe_code', 'seuil']));
        $critere->refresh();

        return VerrouOptimiste::avecEtag(response()->json($this->criteres->presenter($critere)), $critere);
    }

    /** GET /drb */
    public function index(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $filtres = $request->validate([
            'statut' => ['nullable', Rule::in(Drb::STATUTS)],
            'exercice' => ['nullable', 'integer', 'between:2000,2100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $parPage = $request->query('par_page');
        $parPage = is_numeric($parPage) ? (int) $parPage : 25;
        $statut = $filtres['statut'] ?? null;
        $exercice = $request->query('exercice');
        $page = Drb::query()
            ->when(is_string($statut), fn ($q) => $q->where('statut', $statut))
            ->when(is_numeric($exercice), fn ($q) => $q->where('exercice', is_numeric($exercice) ? (int) $exercice : 0))
            ->orderByDesc('exercice')->orderByDesc('id')->paginate($parPage);

        return response()->json([
            'donnees' => collect($page->items())->map(fn (Drb $d) => $this->presentation->resume($d))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
            'peut_preparer' => $this->cycle->peutPreparer($moi),
        ]);
    }

    /** POST /drb */
    public function store(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $drb = $this->cycle->creer($moi, $this->entree($request, ['exercice', 'intitule', 'synthese']));

        return $this->detail($moi, $drb->refresh(), 201);
    }

    /** GET /drb/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->detail($this->moi($request), $this->trouver($uuid));
    }

    /** PATCH /drb/{uuid} */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $drb = $this->trouver($uuid);
        VerrouOptimiste::exiger($request, $drb);
        $this->cycle->modifier($moi, $drb, $this->entree($request, ['exercice', 'intitule', 'synthese']));

        return $this->detail($moi, $drb->refresh());
    }

    /** DELETE /drb/{uuid} */
    public function destroy(Request $request, string $uuid): Response
    {
        $this->cycle->supprimer($this->moi($request), $this->trouver($uuid));

        return response()->noContent();
    }

    /** POST /drb/{uuid}/selection : retenir ou écarter un risque candidat. */
    public function selection(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $drb = $this->trouver($uuid);
        VerrouOptimiste::exiger($request, $drb);
        $donnees = $request->validate([
            'fiche' => ['required', 'uuid'],
            'retenu' => ['required', 'boolean'],
            'motif' => ['nullable', 'string', 'max:2000'],
        ]);
        $fiche = is_string($donnees['fiche']) ? $donnees['fiche'] : '';
        $motif = is_string($donnees['motif'] ?? null) ? $donnees['motif'] : null;
        $this->cycle->decider($moi, $drb, $fiche, (bool) $donnees['retenu'], $motif);

        return $this->detail($moi, $drb->refresh());
    }

    /** POST /drb/{uuid}/productions */
    public function produire(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $drb = $this->trouver($uuid);
        VerrouOptimiste::exiger($request, $drb);
        $this->cycle->produire($moi, $drb);

        return $this->detail($moi, $drb->refresh());
    }

    /** POST /drb/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $drb = $this->trouver($uuid);
        VerrouOptimiste::exiger($request, $drb);
        $action = $request->input('action');
        $motif = $request->input('motif');
        $this->cycle->transition($moi, $drb, is_string($action) ? $action : '', is_string($motif) ? $motif : null);

        return $this->detail($moi, $drb->refresh());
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

    private function trouver(string $uuid): Drb
    {
        return Drb::query()->where('uuid', $uuid)->firstOrFail();
    }

    private function detail(CompteUtilisateur $moi, Drb $drb, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($drb, $moi), $statut), $drb);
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
