<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Demandes\CycleDemande;
use App\Modules\Noyau\Demandes\Doublons;
use App\Modules\Noyau\Demandes\NumeroSuivi;
use App\Modules\Noyau\Demandes\PresentationDemande;
use App\Modules\Noyau\Demandes\Telephone;
use App\Modules\Noyau\Enums\StatutDemande;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\DemandeHistorique;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Modules\Noyau\Support\Matricule;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Traitement interne des demandes d'enregistrement. Chaque gestionnaire ne voit que les
 * demandes dont le bureau relève du périmètre de sa permission.
 */
class DemandeController extends Controller
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly PresentationDemande $presentation,
        private readonly CycleDemande $cycle,
        private readonly Doublons $doublons,
    ) {}

    /** GET /demandes */
    public function index(Request $request, ArbreStructures $arbre): JsonResponse
    {
        $filtres = $request->validate([
            'statut' => ['sometimes', Rule::enum(StatutDemande::class)],
            'q' => ['sometimes', 'string', 'max:100'],
            'structure' => ['sometimes', 'uuid'],
            'soumise_depuis' => ['sometimes', 'date_format:Y-m-d'],
            'tri' => ['sometimes', Rule::in(['soumise_le', '-soumise_le', 'nom', '-nom'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'par_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $requete = $this->dansPerimetre($request, 'noyau.demande.consulter')->with('bureau');

        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }
        if (isset($filtres['structure'])) {
            $structure = Structure::query()->where('uuid', $filtres['structure'])->first();
            $requete->whereIn('bureau_id', $structure ? $arbre->couverture($structure->id, true) : []);
        }
        if (isset($filtres['soumise_depuis'])) {
            $requete->where('soumise_le', '>=', $filtres['soumise_depuis']);
        }
        if (isset($filtres['q'])) {
            $q = trim($request->string('q')->toString());
            $chiffres = preg_replace('/\D/', '', $q) ?? '';
            $requete->where(function (Builder $r) use ($q, $chiffres) {
                $r->whereRaw("concat_ws(' ', nom, postnom, prenom) ILIKE ?", ['%'.$q.'%'])
                    ->orWhere('numero_suivi', 'like', '%'.NumeroSuivi::normaliser($q).'%');
                $matricule = Matricule::normaliser($chiffres);
                if ($matricule !== null) {
                    $r->orWhere('matricule', $matricule);
                }
                $telephone = Telephone::normaliser($q);
                if ($telephone !== null) {
                    $r->orWhere('telephone', $telephone);
                }
            });
        }

        $tri = $request->string('tri', '-soumise_le')->toString();
        $sens = str_starts_with($tri, '-') ? 'desc' : 'asc';
        match (ltrim($tri, '-')) {
            'nom' => $requete->orderBy('nom', $sens)->orderBy('postnom', $sens)->orderBy('prenom', $sens),
            default => $requete->orderBy('soumise_le', $sens),
        };
        $requete->orderBy('id');

        $page = $requete->paginate($request->integer('par_page', 25), ['*'], 'page', $request->integer('page', 1));

        return response()->json([
            'donnees' => array_map(fn (DemandeEnregistrement $d) => $this->presentation->resume($d, $request), $page->items()),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /demandes/{uuid} : numéros de compte en clair avec noyau.agent.consulter_sensible seulement. */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $demande = $this->trouver($request, $uuid, 'noyau.demande.consulter');

        return $this->detail($request, $demande);
    }

    /** PATCH /demandes/{uuid} : corrections d'une demande en vérification. */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $request->validate([
            'corrections' => ['required', 'array'],
            'commentaire' => ['required', 'string', 'min:5', 'max:1000'],
        ]);
        $demande = $this->trouver($request, $uuid, 'noyau.demande.traiter');
        VerrouOptimiste::exiger($request, $demande);

        /** @var array<mixed> $corrections */
        $corrections = $request->input('corrections');
        $this->cycle->corriger($demande, $corrections, $request->string('commentaire')->toString(),
            $this->autorisation->couvre($this->moi($request), 'noyau.agent.gerer_sensible', $demande->bureau_id));

        return $this->detail($request, $demande->refresh());
    }

    /** GET /demandes/{uuid}/doublons */
    public function doublons(Request $request, string $uuid): JsonResponse
    {
        $demande = $this->trouver($request, $uuid, 'noyau.demande.traiter');

        return response()->json($this->doublons->candidats($demande));
    }

    /** POST /demandes/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $donnees = $request->validate([
            'action' => ['required', Rule::in(array_keys(CycleDemande::DEPARTS))],
            'motif' => ['required_if:action,demander_complement,rejeter', 'nullable', 'string', 'min:5', 'max:1000'],
            'decision' => ['required_if:action,accepter', 'nullable', Rule::in(['CREATION', 'FUSION'])],
            'agent_uuid' => ['required_if:decision,FUSION', 'nullable', 'uuid'],
        ], [
            'motif.required_if' => 'Le motif est obligatoire.',
            'decision.required_if' => 'Choisissez de créer une fiche ou de rattacher la demande à une fiche existante.',
            'agent_uuid.required_if' => 'Choisissez la fiche agent à compléter.',
        ]);

        $action = $request->string('action')->toString();
        $decision = $request->string('decision')->toString();
        $permission = in_array($action, ['accepter', 'rejeter'], true) ? 'noyau.demande.decider' : 'noyau.demande.traiter';
        $demande = $this->trouver($request, $uuid, $permission);
        VerrouOptimiste::exiger($request, $demande);

        $moi = $this->moi($request);
        $motif = is_string($donnees['motif'] ?? null) ? trim($donnees['motif']) : '';

        match ($action) {
            'prendre_en_charge' => $this->cycle->prendreEnCharge($demande),
            'demander_complement' => $this->cycle->demanderComplement($demande, $motif),
            'rejeter' => $this->cycle->rejeter($moi, $demande, $motif),
            'accepter' => $this->cycle->accepter($moi, $demande, $decision,
                $decision === 'FUSION'
                    ? Agent::query()->where('uuid', $request->string('agent_uuid')->toString())->firstOrFail()
                    : null),
            default => throw new \LogicException("Action non prévue : {$action}"),
        };

        return $this->detail($request, $demande->refresh());
    }

    /** GET /demandes/{uuid}/historique : du plus récent au plus ancien. */
    public function historique(Request $request, string $uuid): JsonResponse
    {
        $demande = $this->trouver($request, $uuid, 'noyau.demande.consulter');

        $evenements = $demande->historique()->with('acteur.agent')
            ->orderByDesc('cree_le')->orderByDesc('id')->get()
            ->map(fn (DemandeHistorique $h) => [
                'horodatage' => $h->cree_le->utc()->toIso8601ZuluString(),
                'acteur' => $h->acteur?->agent->nomComplet(),
                'statut_avant' => $h->statut_avant?->value,
                'statut_apres' => $h->statut_apres->value,
                'commentaire' => $h->commentaire,
                'corrections' => $h->corrections,
            ]);

        return response()->json($evenements);
    }

    private function detail(Request $request, DemandeEnregistrement $demande): JsonResponse
    {
        $demande->loadMissing(['bureau', 'photo.document', 'agent', 'traiteePar.agent']);
        $sensible = $this->autorisation->couvre($this->moi($request), 'noyau.agent.consulter_sensible', $demande->bureau_id);

        return VerrouOptimiste::avecEtag(
            response()->json($this->presentation->detail($demande, $request, $sensible)), $demande);
    }

    /** Demande du périmètre de la permission ; 404 sinon (on ne révèle pas son existence). */
    private function trouver(Request $request, string $uuid, string $permission): DemandeEnregistrement
    {
        if (! $this->autorisation->possede($this->moi($request), $permission)) {
            throw new AuthorizationException;
        }

        return $this->dansPerimetre($request, $permission)->where('uuid', $uuid)->firstOrFail();
    }

    /** @return Builder<DemandeEnregistrement> */
    private function dansPerimetre(Request $request, string $permission): Builder
    {
        return DemandeEnregistrement::query()
            ->whereIn('bureau_id', $this->autorisation->perimetre($this->moi($request), $permission));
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
