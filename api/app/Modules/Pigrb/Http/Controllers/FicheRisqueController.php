<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Models\FicheSource;
use App\Modules\Pigrb\Registre\CycleFiche;
use App\Modules\Pigrb\Registre\PresentationFiche;
use App\Modules\Pigrb\Registre\SaisieFiche;
use App\Modules\Pigrb\Registre\SourcesFiche;
use App\Support\Probleme;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Registre des risques budgétaires (RRB). Chacun ne voit que les fiches des structures de son
 * périmètre « pigrb.risque.consulter » ; un brouillon n'est visible que de son auteur.
 */
class FicheRisqueController extends Controller
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly CycleFiche $cycle,
        private readonly PresentationFiche $presentation,
        private readonly SourcesFiche $sources,
    ) {}

    /** GET /fiches */
    public function index(Request $request, ArbreStructures $arbre): JsonResponse
    {
        $filtres = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'famille' => ['sometimes', 'string', 'max:30'],
            'categorie' => ['sometimes', 'string', 'max:30'],
            'statut_circuit' => ['sometimes', Rule::enum(StatutCircuit::class)],
            'statut_risque' => ['sometimes', Rule::enum(StatutRisque::class)],
            'horizon' => ['sometimes', 'integer', Rule::in([1, 3, 5])],
            'structure' => ['sometimes', 'uuid'],
            'annee' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            'mes_fiches' => ['sometimes', 'boolean'],
            'tri' => ['sometimes', Rule::in(['reference', '-reference', 'intitule', '-intitule', 'cree_le', '-cree_le'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'par_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $moi = $this->moi($request);

        $requete = $this->visibles($moi)->with(['famille', 'categorie', 'structure', 'auteur.agent']);

        if (isset($filtres['q'])) {
            $q = trim($request->string('q')->toString());
            $requete->where(fn (Builder $r) => $r->where('intitule', 'ilike', '%'.$q.'%')->orWhere('reference', 'ilike', '%'.$q.'%'));
        }
        if (isset($filtres['famille'])) {
            $requete->whereHas('famille', fn (Builder $f) => $f->where('code', $filtres['famille']));
        }
        if (isset($filtres['categorie'])) {
            $requete->whereHas('categorie', fn (Builder $c) => $c->where('code', $filtres['categorie']));
        }
        foreach (['statut_circuit', 'statut_risque'] as $champ) {
            if (isset($filtres[$champ])) {
                $requete->where($champ, $filtres[$champ]);
            }
        }
        if (isset($filtres['horizon'])) {
            $requete->where('horizon_temporel', $request->integer('horizon'));
        }
        if (isset($filtres['structure'])) {
            $structure = Structure::query()->where('uuid', $filtres['structure'])->first();
            $requete->whereIn('structure_id', $structure ? $arbre->couverture($structure->id, true) : []);
        }
        if (isset($filtres['annee'])) {
            $requete->whereYear('date_identification', $request->integer('annee'));
        }
        if ($request->boolean('mes_fiches')) {
            $requete->where('cree_par', $moi->id);
        }

        $tri = $request->string('tri', '-reference')->toString();
        $requete->orderBy(ltrim($tri, '-'), str_starts_with($tri, '-') ? 'desc' : 'asc')->orderBy('id');

        $page = $requete->paginate($request->integer('par_page', 25), ['*'], 'page', $request->integer('page', 1));

        return response()->json([
            'donnees' => array_map(fn (FicheRisque $f) => $this->presentation->resume($f), $page->items()),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** POST /fiches */
    public function store(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $fiche = $this->cycle->creer($moi, $this->entree($request, SaisieFiche::CHAMPS));

        return $this->detail($request, $fiche->refresh(), 201);
    }

    /** GET /fiches/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->detail($request, $this->trouver($request, $uuid));
    }

    /** PATCH /fiches/{uuid} : modification partielle par l'auteur, sous If-Match. */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);
        VerrouOptimiste::exiger($request, $fiche);
        $this->cycle->modifier($this->moi($request), $fiche, $this->entree($request, SaisieFiche::CHAMPS));

        return $this->detail($request, $fiche->refresh());
    }

    /** POST /fiches/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $donnees = $request->validate([
            'action' => ['required', Rule::in(array_keys(CycleFiche::ACTIONS))],
            'motif' => ['nullable', 'string', 'max:2000'],
        ]);
        $fiche = $this->trouver($request, $uuid);
        VerrouOptimiste::exiger($request, $fiche);
        $this->cycle->transition($this->moi($request), $fiche, $request->string('action')->toString(),
            is_string($donnees['motif'] ?? null) ? $donnees['motif'] : null);

        return $this->detail($request, $fiche->refresh());
    }

    /** GET /fiches/{uuid}/historique : du plus récent au plus ancien. */
    public function historique(Request $request, string $uuid): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);

        return response()->json($fiche->historique()->with('acteur.agent')->orderByDesc('cree_le')->orderByDesc('id')->get()
            ->map(fn ($etape) => $this->presentation->etape($etape)));
    }

    /** GET /fiches/{uuid}/commentaires : du plus ancien au plus récent. */
    public function commentaires(Request $request, string $uuid): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);

        return response()->json($fiche->commentaires()->with('auteur.agent')->orderBy('cree_le')->orderBy('id')->get()
            ->map(fn ($c) => $this->presentation->commentaire($c)));
    }

    /** POST /fiches/{uuid}/commentaires : observation d'un participant au circuit. */
    public function commenter(Request $request, string $uuid): JsonResponse
    {
        $request->validate(['texte' => ['required', 'string', 'min:2', 'max:2000']]);
        $fiche = $this->trouver($request, $uuid);
        $moi = $this->moi($request);

        $participant = collect(['pigrb.risque.saisir', 'pigrb.risque.valider_technique', 'pigrb.risque.valider'])
            ->contains(fn (string $p) => $this->autorisation->couvre($moi, $p, $fiche->structure_id));
        if (! $participant) {
            throw new AuthorizationException('Seuls les participants au circuit de la fiche peuvent la commenter.');
        }

        $commentaire = $fiche->commentaires()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'OBSERVATION',
            'texte' => $request->string('texte')->trim()->toString(),
        ]);

        return response()->json($this->presentation->commentaire($commentaire->refresh()->load('auteur.agent')), 201);
    }

    /** GET /fiches/{uuid}/sources */
    public function sources(Request $request, string $uuid): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);

        return response()->json($fiche->sources()->with(['document', 'auteur.agent'])->orderBy('cree_le')->orderBy('id')->get()
            ->map(fn (FicheSource $s) => $this->presentation->source($s)));
    }

    /** POST /fiches/{uuid}/sources (multipart pour un document ou un import). */
    public function ajouterSource(Request $request, string $uuid): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);
        $fichier = $request->file('fichier');
        $source = $this->sources->ajouter($this->moi($request), $fiche, $this->entree($request, SourcesFiche::CHAMPS),
            $fichier instanceof UploadedFile ? $fichier : null);

        return response()->json($this->presentation->source($source->refresh()->load(['document', 'auteur.agent'])), 201);
    }

    /** DELETE /fiches/{uuid}/sources/{source} */
    public function retirerSource(Request $request, string $uuid, string $source): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);
        $ligne = $fiche->sources()->where('uuid', $source)->firstOrFail();
        $this->sources->retirer($this->moi($request), $fiche, $ligne);

        return response()->json(null, 204);
    }

    /** GET /fiches/{uuid}/sources/{source}/lien : lien signé de 5 minutes vers un fichier sain. */
    public function lienSource(Request $request, string $uuid, string $source): JsonResponse
    {
        $fiche = $this->trouver($request, $uuid);
        $document = $fiche->sources()->where('uuid', $source)->firstOrFail()->document;
        if ($document === null) {
            throw new ModelNotFoundException;
        }

        if ($document->statut_analyse !== 'SAIN') {
            return Probleme::reponse(409, 'document-en-quarantaine', 'Conflit avec l\'état actuel',
                $document->statut_analyse === 'INFECTE'
                    ? 'Ce fichier a été détecté comme infecté et supprimé.'
                    : 'Ce fichier est en cours d\'analyse antivirus. Réessayez dans quelques minutes.');
        }

        $minutes = config('noyau.documents.minutes_lien');
        $expire = now()->addMinutes(is_numeric($minutes) ? (int) $minutes : 5);

        return response()->json([
            'url' => URL::temporarySignedRoute('noyau.documents.fichier', $expire, ['uuid' => $document->uuid], absolute: false),
            'expire_le' => $expire->utc()->toIso8601ZuluString(),
        ]);
    }

    private function detail(Request $request, FicheRisque $fiche, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($fiche, $this->moi($request)), $statut), $fiche);
    }

    /** @return Builder<FicheRisque> */
    private function visibles(CompteUtilisateur $moi): Builder
    {
        return FicheRisque::query()
            ->whereIn('structure_id', $this->autorisation->perimetre($moi, 'pigrb.risque.consulter'))
            ->where(fn (Builder $q) => $q->where('statut_circuit', '<>', StatutCircuit::Brouillon->value)->orWhere('cree_par', $moi->id));
    }

    /** Fiche visible par le compte ; 404 sinon (on ne révèle pas son existence). */
    private function trouver(Request $request, string $uuid): FicheRisque
    {
        return $this->visibles($this->moi($request))->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Les champs connus présents dans la requête (un champ envoyé à null est gardé, pour l'effacer).
     *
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
