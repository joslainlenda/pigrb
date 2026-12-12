<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Models\PassifEventuel;
use App\Modules\Pigrb\Passifs\CataloguePassifs;
use App\Modules\Pigrb\Passifs\GestionPassifs;
use App\Modules\Pigrb\Passifs\PresentationPassif;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Passifs éventuels (PIGRB, étape 5g) : catalogue, liste, synthèse, saisie et statuts. */
class PassifController extends Controller
{
    public function __construct(
        private readonly GestionPassifs $gestion,
        private readonly PresentationPassif $presentation,
    ) {}

    /** GET /passifs/catalogue */
    public function catalogue(Request $request): JsonResponse
    {
        return response()->json([
            'natures' => CataloguePassifs::NATURES,
            'statuts' => CataloguePassifs::STATUTS,
            'peut_gerer' => $this->gestion->peutGerer($this->moi($request)),
        ]);
    }

    /** GET /passifs */
    public function index(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $page = $this->filtrer($request)->with('fiche')->orderByDesc('id')
            ->paginate($this->parPage($request));

        return response()->json([
            'donnees' => collect($page->items())->map(fn (PassifEventuel $p) => $this->presentation->resume($p))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
            'peut_gerer' => $this->gestion->peutGerer($moi),
        ]);
    }

    /** GET /passifs/synthese : sur les passifs du filtre (nature et statut exclus). */
    public function synthese(Request $request): JsonResponse
    {
        $this->moi($request);

        return response()->json($this->presentation->synthese($this->filtrer($request, false)->get()));
    }

    /** POST /passifs */
    public function store(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $passif = $this->gestion->creer($moi, $this->entree($request));

        return $this->detail($moi, $passif->refresh(), 201);
    }

    /** GET /passifs/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->detail($this->moi($request), $this->trouver($uuid));
    }

    /** PATCH /passifs/{uuid} */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $passif = $this->trouver($uuid);
        VerrouOptimiste::exiger($request, $passif);
        $this->gestion->modifier($moi, $passif, $this->entree($request));

        return $this->detail($moi, $passif->refresh());
    }

    /** POST /passifs/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $passif = $this->trouver($uuid);
        VerrouOptimiste::exiger($request, $passif);
        $action = $request->input('action');
        $commentaire = $request->input('commentaire');
        $this->gestion->transition($moi, $passif, is_string($action) ? $action : '',
            is_string($commentaire) ? $commentaire : null, $request->input('montant_appele'));

        return $this->detail($moi, $passif->refresh());
    }

    /** @return Builder<PassifEventuel> */
    private function filtrer(Request $request, bool $avecStatut = true): Builder
    {
        $filtres = $request->validate([
            'nature' => ['nullable', Rule::in(array_keys(CataloguePassifs::NATURES))],
            'statut' => ['nullable', Rule::in(PassifEventuel::STATUTS)],
            'fiche' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $requete = PassifEventuel::query();
        if ($avecStatut) {
            foreach (['nature', 'statut'] as $champ) {
                if (is_string($filtres[$champ] ?? null)) {
                    $requete->where($champ, $filtres[$champ]);
                }
            }
        }
        if (is_string($filtres['fiche'] ?? null)) {
            $fiche = $filtres['fiche'];
            $requete->whereHas('fiche', fn (Builder $q) => $q->where('uuid', $fiche));
        }
        if (is_string($filtres['q'] ?? null) && trim($filtres['q']) !== '') {
            $motif = '%'.mb_strtolower(trim($filtres['q'])).'%';
            $requete->where(fn (Builder $q) => $q->whereRaw('lower(intitule) like ?', [$motif])
                ->orWhereRaw('lower(beneficiaire) like ?', [$motif])
                ->orWhereRaw('lower(reference) like ?', [$motif]));
        }

        return $requete;
    }

    private function parPage(Request $request): int
    {
        $valeur = $request->query('par_page');

        return is_numeric($valeur) ? max(1, min(100, (int) $valeur)) : 25;
    }

    private function trouver(string $uuid): PassifEventuel
    {
        return PassifEventuel::query()->where('uuid', $uuid)->firstOrFail();
    }

    private function detail(CompteUtilisateur $moi, PassifEventuel $passif, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($passif, $moi), $statut), $passif);
    }

    /** @return array<string, mixed> */
    private function entree(Request $request): array
    {
        $entree = [];
        foreach (GestionPassifs::CHAMPS as $champ) {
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
