<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Agents\FicheAgent;
use App\Modules\Noyau\Agents\SaisieAgent;
use App\Modules\Noyau\Http\Resources\AgentResource;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\AgentAffectation;
use App\Modules\Noyau\Models\AgentCompteBancaire;
use App\Modules\Noyau\Models\AgentTransfert;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Dates;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sous-ressources de la fiche agent : affectations, transferts, famille, rémunération et comptes
 * bancaires. Les trois dernières relèvent des permissions « sensibles ».
 */
class AgentDossierController extends Controller
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly SaisieAgent $saisie,
        private readonly FicheAgent $fiche,
    ) {}

    /** GET /agents/{uuid}/affectations */
    public function affectations(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.consulter');
        $affectations = AgentAffectation::query()->where('agent_id', $agent->id)->with('structure')
            ->orderByDesc('date_debut')->get();

        return response()->json($affectations->map(fn (AgentAffectation $a) => AgentResource::affectation($a, $request))->all());
    }

    /** POST /agents/{uuid}/affectations */
    public function affecter(Request $request, string $uuid): JsonResponse
    {
        $donnees = $request->validate([
            'structure_uuid' => ['required', 'uuid'],
            'reference_commission' => ['nullable', 'string', 'max:255'],
            'date_commission' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'date_debut' => ['required', 'date_format:Y-m-d'],
        ]);
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer');
        $structure = Structure::query()->where('uuid', $donnees['structure_uuid'])->firstOrFail();
        if (! $this->autorisation->couvre($this->moi($request), 'noyau.agent.gerer', $structure->id)) {
            throw new AuthorizationException('Cette structure est hors de votre périmètre.');
        }

        $affectation = $this->fiche->affecter($agent, $structure, $request->string('date_debut')->toString(),
            self::texte($donnees['reference_commission'] ?? null), self::texte($donnees['date_commission'] ?? null));

        return response()->json(AgentResource::affectation($affectation->load('structure'), $request), 201);
    }

    /** GET /agents/{uuid}/transferts */
    public function transferts(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.consulter');

        return response()->json($agent->transferts->map(fn (AgentTransfert $t) => AgentResource::transfert($t))->all());
    }

    /** POST /agents/{uuid}/transferts */
    public function ajouterTransfert(Request $request, string $uuid): JsonResponse
    {
        $donnees = $request->validate([
            'reference_arrete' => ['required', 'string', 'max:255'],
            'date_arrete' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'commentaire' => ['nullable', 'string', 'max:1000'],
        ]);
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer');
        $transfert = $this->fiche->ajouterTransfert($agent, trim($request->string('reference_arrete')->toString()),
            self::texte($donnees['date_arrete'] ?? null), self::texte($donnees['commentaire'] ?? null));

        return response()->json(AgentResource::transfert($transfert), 201);
    }

    /** GET /agents/{uuid}/famille (ETag = version de la fiche) */
    public function famille(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.consulter_sensible');

        return VerrouOptimiste::avecEtag(response()->json(AgentResource::famille($agent)), $agent);
    }

    /** PUT /agents/{uuid}/famille */
    public function remplacerFamille(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer_sensible');
        VerrouOptimiste::exiger($request, $agent);
        $this->fiche->remplacerFamille($agent, $this->saisie->famille($request->all()));
        $agent->refresh();

        return VerrouOptimiste::avecEtag(response()->json(AgentResource::famille($agent)), $agent);
    }

    /** GET /agents/{uuid}/remuneration */
    public function remuneration(Request $request, string $uuid): JsonResponse
    {
        return response()->json(AgentResource::remuneration($this->trouver($request, $uuid, 'noyau.agent.consulter_sensible')));
    }

    /** PUT /agents/{uuid}/remuneration */
    public function majRemuneration(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer_sensible');
        $this->fiche->majRemuneration($agent, $this->saisie->remuneration($request->all()));

        return response()->json(AgentResource::remuneration($agent->refresh()));
    }

    /** GET /agents/{uuid}/comptes-bancaires : tous les comptes, ouverts d'abord. */
    public function comptesBancaires(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.consulter_sensible');
        $comptes = AgentCompteBancaire::query()->where('agent_id', $agent->id)
            ->orderByRaw('date_fin IS NOT NULL')->orderByDesc('principal')->orderByDesc('date_debut')->get();

        return response()->json($comptes->map(fn (AgentCompteBancaire $c) => AgentResource::compteBancaire($c))->all());
    }

    /** POST /agents/{uuid}/comptes-bancaires */
    public function ajouterCompte(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer_sensible');
        $compte = $this->fiche->ajouterCompte($agent, $this->saisie->compte($request->all()));

        return response()->json(AgentResource::compteBancaire($compte), 201);
    }

    /** GET /agents/{uuid}/comptes-bancaires/{compte_uuid} : numéro en clair, journalisé. */
    public function compteBancaire(Request $request, string $uuid, string $compteUuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.consulter_sensible');
        $compte = $this->compte($agent, $compteUuid);

        return response()->json([...AgentResource::compteBancaire($compte), 'numero' => $this->fiche->reveler($agent, $compte)]);
    }

    /** PATCH /agents/{uuid}/comptes-bancaires/{compte_uuid} */
    public function modifierCompte(Request $request, string $uuid, string $compteUuid): JsonResponse
    {
        $donnees = $request->validate([
            'principal' => ['sometimes', 'accepted'],
            // « today » serait le jour UTC : entre minuit et 1 h à Kinshasa, il refusait la date du jour.
            'date_fin' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
        ], ['principal.accepted' => 'Désignez un autre compte comme principal plutôt que de retirer ce statut.']);
        if ($donnees === []) {
            throw ValidationException::withMessages(['principal' => 'Indiquez le compte principal ou la date de clôture.']);
        }
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer_sensible');
        $compte = $this->compte($agent, $compteUuid);
        $this->fiche->modifierCompte($agent, $compte, isset($donnees['principal']) ? true : null, self::texte($donnees['date_fin'] ?? null));

        return response()->json(AgentResource::compteBancaire($compte->refresh()));
    }

    private function compte(Agent $agent, string $uuid): AgentCompteBancaire
    {
        return AgentCompteBancaire::query()->where('agent_id', $agent->id)->where('uuid', $uuid)->firstOrFail();
    }

    private function trouver(Request $request, string $uuid, string $permission): Agent
    {
        return Agent::query()->where('uuid', $uuid)
            ->dansStructures($this->autorisation->perimetre($this->moi($request), $permission))
            ->with('affectationEnCours')
            ->firstOrFail();
    }

    private function moi(Request $request): CompteUtilisateur
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        return $moi;
    }

    private static function texte(mixed $valeur): ?string
    {
        return is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null;
    }
}
