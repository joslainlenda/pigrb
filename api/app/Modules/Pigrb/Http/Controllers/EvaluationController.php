<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Evaluation\CalculRisque;
use App\Modules\Pigrb\Evaluation\CycleEvaluation;
use App\Modules\Pigrb\Evaluation\PresentationEvaluation;
use App\Modules\Pigrb\Evaluation\SaisieEvaluation;
use App\Modules\Pigrb\Models\Evaluation;
use App\Modules\Pigrb\Models\FicheRisque;
use App\Modules\Pigrb\Registre\FichesVisibles;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Évaluations versionnées d'un risque (PIGRB, étape 5b). On voit une évaluation si l'on voit sa
 * fiche et que CycleEvaluation::visible() l'accepte ; sinon 404.
 */
class EvaluationController extends Controller
{
    public function __construct(
        private readonly FichesVisibles $fichesVisibles,
        private readonly CycleEvaluation $cycle,
        private readonly PresentationEvaluation $presentation,
    ) {}

    /** GET /fiches/{uuid}/evaluations : de la plus récente à la plus ancienne. */
    public function index(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $fiche = $this->fiche($moi, $uuid);
        $evaluations = $fiche->evaluations()->with('auteur.agent')->orderByDesc('numero')->get()
            ->filter(fn (Evaluation $e) => $this->cycle->visible($moi, $e, $fiche));

        return response()->json([
            'donnees' => $evaluations->map(fn (Evaluation $e) => $this->presentation->resume($e))->values()->all(),
            'peut_evaluer' => $this->cycle->peutEvaluer($moi, $fiche),
            'obstacle' => $this->cycle->obstacle($fiche),
        ]);
    }

    /** POST /fiches/{uuid}/evaluations */
    public function store(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $fiche = $this->fiche($moi, $uuid);
        $evaluation = $this->cycle->creer($moi, $fiche, $this->entree($request));

        return $this->detail($moi, $evaluation->refresh(), $fiche, 201);
    }

    /** GET /evaluations/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        [$evaluation, $fiche] = $this->trouver($moi, $uuid);

        return $this->detail($moi, $evaluation, $fiche);
    }

    /** PATCH /evaluations/{uuid} : modification partielle par l'auteur, sous If-Match. */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        [$evaluation, $fiche] = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $evaluation);
        $this->cycle->modifier($moi, $evaluation, $this->entree($request));

        return $this->detail($moi, $evaluation->refresh(), $fiche);
    }

    /** POST /evaluations/{uuid}/transitions */
    public function transition(Request $request, string $uuid): JsonResponse
    {
        $donnees = $request->validate([
            'action' => ['required', Rule::in(array_keys(CycleEvaluation::ACTIONS))],
            'motif' => ['nullable', 'string', 'max:2000'],
        ]);
        $moi = $this->moi($request);
        [$evaluation, $fiche] = $this->trouver($moi, $uuid);
        VerrouOptimiste::exiger($request, $evaluation);
        $this->cycle->transition($moi, $evaluation, $request->string('action')->toString(),
            is_string($donnees['motif'] ?? null) ? $donnees['motif'] : null);

        return $this->detail($moi, $evaluation->refresh(), $fiche);
    }

    /** GET /evaluations/{uuid}/historique : du plus récent au plus ancien. */
    public function historique(Request $request, string $uuid): JsonResponse
    {
        [$evaluation] = $this->trouver($this->moi($request), $uuid);

        return response()->json($evaluation->historique()->with('acteur.agent')->orderByDesc('cree_le')->orderByDesc('id')->get()
            ->map(fn ($etape) => $this->presentation->etape($etape)));
    }

    /**
     * POST /evaluations/apercu : calcul sans enregistrement, avec la méthode en vigueur, pour
     * l'aperçu du formulaire. L'enregistrement refait toujours le calcul.
     */
    public function apercu(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'probabilite' => ['nullable', 'numeric', 'between:0,100'],
            'probabilite_residuelle' => ['nullable', 'numeric', 'between:0,100'],
            'montant_residuel' => ['nullable', 'numeric', 'min:0'],
            'impacts' => ['present', 'array', 'max:20'],
            'impacts.*.montant' => ['nullable', 'numeric', 'min:0'],
            'impacts.*.pib' => ['nullable', 'numeric', 'gt:0'],
            'impacts.*.sens' => ['required', Rule::in(['DEFAVORABLE', 'FAVORABLE', 'MIXTE'])],
        ]);
        $impacts = array_values(array_filter(is_array($donnees['impacts']) ? $donnees['impacts'] : [], 'is_array'));
        $methode = $this->cycle->methodeEnVigueur();
        $r = (new CalculRisque($methode->methode()))->evaluer(SaisieEvaluation::pourCalcul($donnees, $impacts));

        return response()->json(CycleEvaluation::trace($r) + ['methode_detail' => $this->presentation->methode($methode)]);
    }

    private function detail(CompteUtilisateur $moi, Evaluation $evaluation, FicheRisque $fiche, int $statut = 200): JsonResponse
    {
        return VerrouOptimiste::avecEtag(response()->json($this->presentation->detail($evaluation, $fiche, $moi), $statut), $evaluation);
    }

    private function fiche(CompteUtilisateur $moi, string $uuid): FicheRisque
    {
        return $this->fichesVisibles->requete($moi)->where('uuid', $uuid)->firstOrFail();
    }

    /** @return array{0: Evaluation, 1: FicheRisque} */
    private function trouver(CompteUtilisateur $moi, string $uuid): array
    {
        $evaluation = Evaluation::query()->where('uuid', $uuid)->firstOrFail();
        $fiche = $this->fichesVisibles->requete($moi)->whereKey($evaluation->fiche_id)->firstOrFail();
        if (! $this->cycle->visible($moi, $evaluation, $fiche)) {
            throw new ModelNotFoundException;
        }
        $evaluation->setRelation('fiche', $fiche);

        return [$evaluation, $fiche];
    }

    /** @return array<string, mixed> */
    private function entree(Request $request): array
    {
        $entree = [];
        foreach (SaisieEvaluation::CHAMPS as $champ) {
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
