<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Alertes\ControleAlertes;
use App\Modules\Pigrb\Alertes\GestionAlertes;
use App\Modules\Pigrb\Alertes\PresentationAlerte;
use App\Modules\Pigrb\Models\Alerte;
use App\Modules\Pigrb\Models\RegleAlerte;
use App\Modules\Pigrb\Registre\FichesVisibles;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Alertes sur les risques (PIGRB, étape 5d). On voit les alertes des fiches que l'on voit (le
 * registre est commun à la DEAMB) ; les traiter demande « pigrb.alerte.traiter », régler les
 * règles et lancer un contrôle « pigrb.alerte.parametrer ».
 */
class AlerteController extends Controller
{
    public function __construct(
        private readonly FichesVisibles $fichesVisibles,
        private readonly GestionAlertes $gestion,
        private readonly PresentationAlerte $presentation,
        private readonly Autorisation $autorisation,
    ) {}

    /** GET /alertes : ouvertes d'abord, puis par niveau et date de détection. */
    public function index(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $filtres = $request->validate([
            'statut' => ['nullable', Rule::in([...Alerte::STATUTS, 'OUVERTES'])],
            'niveau' => ['nullable', Rule::in(Alerte::NIVEAUX)],
            'fiche' => ['nullable', 'uuid'],
            'regle' => ['nullable', 'string', 'max:30'],
            'page' => ['nullable', 'integer', 'min:1'],
            'par_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $base = $this->visibles($moi);
        if (is_string($filtres['fiche'] ?? null)) {
            $fiche = $filtres['fiche'];
            $base->whereHas('fiche', fn (Builder $q) => $q->where('uuid', $fiche));
        }
        if (is_string($filtres['regle'] ?? null)) {
            $regle = $filtres['regle'];
            $base->whereHas('regle', fn (Builder $q) => $q->where('code', $regle));
        }
        if (is_string($filtres['niveau'] ?? null)) {
            $base->where('niveau', $filtres['niveau']);
        }
        $compteurs = array_fill_keys(Alerte::STATUTS, 0);
        foreach ((clone $base)->selectRaw('statut, count(*) as total')->groupBy('statut')->get() as $ligne) {
            $statut = $ligne->getAttribute('statut');
            $total = $ligne->getAttribute('total');
            if (is_string($statut) && is_numeric($total)) {
                $compteurs[$statut] = (int) $total;
            }
        }
        $statut = $filtres['statut'] ?? null;
        if ($statut === 'OUVERTES') {
            $base->whereIn('statut', Alerte::OUVERTES);
        } elseif (is_string($statut)) {
            $base->where('statut', $statut);
        }
        $parPage = is_numeric($filtres['par_page'] ?? null) ? (int) $filtres['par_page'] : 25;
        $page = $base->with(['regle', 'fiche', 'evaluation', 'mesure', 'preneur.agent'])
            ->orderByRaw("CASE WHEN statut IN ('NOUVELLE', 'PRISE_EN_CHARGE') THEN 0 ELSE 1 END")
            ->orderByRaw("CASE niveau WHEN 'CRITIQUE' THEN 0 WHEN 'ATTENTION' THEN 1 ELSE 2 END")
            ->orderByDesc('detectee_le')->orderByDesc('id')
            ->paginate($parPage);

        return response()->json([
            'donnees' => collect($page->items())->map(fn (Alerte $a) => $this->presentation->resume($a))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
            'compteurs' => $compteurs,
            'peut_controler' => $this->autorisation->possede($moi, GestionAlertes::PERMISSION_PARAMETRER),
        ]);
    }

    /** GET /alertes/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);

        return $this->detail($moi, $this->trouver($moi, $uuid));
    }

    /** POST /alertes/{uuid}/transitions : {action, commentaire}, sous If-Match. */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $alerte = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $alerte);
        $action = $request->input('action');
        $commentaire = $request->input('commentaire');
        $this->gestion->transition($moi, $alerte, is_string($action) ? $action : '', is_string($commentaire) ? $commentaire : null);

        return $this->detail($moi, $alerte->refresh());
    }

    /** POST /alertes/controle : contrôle immédiat des règles actives. */
    public function controler(ControleAlertes $controle): JsonResponse
    {
        return response()->json($controle->executer());
    }

    /** GET /regles-alerte */
    public function regles(Request $request): JsonResponse
    {
        $moi = $this->moi($request);

        return response()->json(RegleAlerte::query()->orderBy('ordre')->orderBy('id')->get()
            ->map(fn (RegleAlerte $r) => $this->presentation->regle($r, $moi))->values()->all());
    }

    /** PATCH /regles-alerte/{uuid} : réglage sous If-Match. */
    public function modifierRegle(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $regle = RegleAlerte::query()->where('uuid', $uuid)->firstOrFail();
        VerrouOptimiste::exiger($request, $regle);
        $entree = [];
        foreach (['libelle', 'description', 'niveau', 'actif', 'classe_code', 'seuil', 'delai_jours'] as $champ) {
            if ($request->exists($champ)) {
                $entree[$champ] = $request->input($champ);
            }
        }
        $this->gestion->modifierRegle($moi, $regle, $entree);
        $regle->refresh();

        return VerrouOptimiste::avecEtag(response()->json($this->presentation->regle($regle, $moi)), $regle);
    }

    /** @return Builder<Alerte> */
    private function visibles(CompteUtilisateur $moi): Builder
    {
        $fiches = $this->fichesVisibles->requete($moi)->select('id');

        return Alerte::query()->whereIn('fiche_id', $fiches);
    }

    private function trouver(CompteUtilisateur $moi, string $uuid): Alerte
    {
        return $this->visibles($moi)->where('uuid', $uuid)->firstOrFail();
    }

    private function detail(CompteUtilisateur $moi, Alerte $alerte): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($alerte, $moi)), $alerte);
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
