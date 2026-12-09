<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Agents\FicheAgent;
use App\Modules\Noyau\Agents\SaisieAgent;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Http\Resources\AgentResource;
use App\Modules\Noyau\Http\Resources\AgentResumeResource;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Noyau\Support\Matricule;
use App\Modules\Noyau\Support\Pagination;
use App\Support\Classeur;
use App\Support\VerrouOptimiste;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Fiche agent : liste, consultation, saisie RH, statut, photo et export, limités au
 * périmètre de la permission du demandeur.
 */
class AgentController extends Controller
{
    private const RELATIONS = ['affectationEnCours.structure', 'compte', 'photo'];

    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly ArbreStructures $arbre,
        private readonly SaisieAgent $saisie,
        private readonly FicheAgent $fiche,
    ) {}

    /** GET /agents */
    public function index(Request $request): JsonResponse
    {
        $requete = $this->filtrer($request, 'noyau.agent.consulter')->with(['affectationEnCours.structure', 'compte']);

        return Pagination::reponse($request, $requete, AgentResumeResource::class);
    }

    /** GET /agents/{uuid} */
    public function show(Request $request, string $uuid): JsonResponse
    {
        return $this->fiche($request, $this->trouver($request, $uuid, 'noyau.agent.consulter'));
    }

    /** POST /agents : saisie directe par la RH. */
    public function store(Request $request): JsonResponse
    {
        $fiche = $this->saisie->fiche($request->all(), true);
        $bureau = Structure::query()->where('uuid', $fiche['administratif']['bureau_uuid'])->sole();
        if (! $this->autorisation->couvre($this->moi($request), 'noyau.agent.gerer', $bureau->id)) {
            throw new AuthorizationException('Ce bureau est hors de votre périmètre.');
        }

        return $this->fiche($request, $this->fiche->creer($fiche, $bureau), 201);
    }

    /** PATCH /agents/{uuid} : les blocs envoyés remplacent les valeurs de la fiche. */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer');
        VerrouOptimiste::exiger($request, $agent);
        $this->fiche->modifier($agent, $this->saisie->fiche($request->all(), false));

        return $this->fiche($request, $agent->refresh());
    }

    /** PUT /agents/{uuid}/statut */
    public function statut(Request $request, string $uuid): JsonResponse
    {
        $donnees = $request->validate([
            'statut' => ['required', Rule::enum(StatutAgent::class)],
            'date_statut' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Dates::aujourdhui()],
            'motif' => ['nullable', 'string', 'max:500'],
        ], ['date_statut.before_or_equal' => 'La date ne peut pas être dans le futur.']);
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer');
        $statut = StatutAgent::from($request->string('statut')->toString());
        $motif = $donnees['motif'] ?? null;
        $this->fiche->changerStatut($agent, $statut, $request->string('date_statut')->toString(), is_string($motif) ? $motif : null);

        return $this->fiche($request, $agent->refresh());
    }

    /** PUT /agents/{uuid}/photo : la photo reste en quarantaine jusqu'à l'analyse antivirus. */
    public function photo(Request $request, string $uuid): Response
    {
        $request->validate(['photo' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:5120']],
            ['photo.mimes' => 'La photo doit être au format JPEG ou PNG.', 'photo.max' => 'La photo dépasse 5 Mo.']);
        $agent = $this->trouver($request, $uuid, 'noyau.agent.gerer');
        $photo = $request->file('photo');
        if (! $photo instanceof UploadedFile) {
            abort(422);
        }
        $this->fiche->remplacerPhoto($agent, $photo);

        return response()->noContent();
    }

    /** GET /agents/export : sans données sensibles, journalisé. */
    public function export(Request $request, Journal $journal): Response
    {
        $request->validate(['format' => ['sometimes', Rule::in(['xlsx', 'csv'])]]);
        $format = $request->string('format', 'xlsx')->toString();
        $agents = $this->filtrer($request, 'noyau.agent.exporter')
            ->with(['affectationEnCours.structure'])->get();

        $entetes = ['Matricule', 'Nom', 'Postnom', 'Prénom', 'Sexe', 'Grade', 'Structure', 'Libellé de la structure', 'Affecté depuis', 'Statut'];
        $lignes = $agents->map(fn (Agent $a) => [
            Matricule::formater($a->matricule), $a->nom, $a->postnom, $a->prenom, $a->sexe, $a->codeGrade(),
            $a->affectationEnCours?->structure->code, $a->affectationEnCours?->structure->libelle,
            $a->affectationEnCours?->date_debut->format('d/m/Y'), $a->statut->value,
        ])->all();

        $journal->enregistrer('noyau.agent.exporter', 'agent', null, null,
            ['format' => $format, 'lignes' => count($lignes), 'filtres' => $request->only(['q', 'structure', 'grade', 'statut', 'avec_compte'])]);

        $nom = 'agents-deamb-'.Dates::aujourdhui().'.'.$format;

        return response($format === 'csv' ? Classeur::csv($entetes, $lignes) : Classeur::xlsx('Agents', $entetes, $lignes), 200, [
            'Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return Builder<Agent> */
    private function filtrer(Request $request, string $permission): Builder
    {
        $filtres = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'structure' => ['sometimes', 'uuid'],
            'grade' => ['sometimes', 'string', 'max:30'],
            'statut' => ['sometimes', Rule::enum(StatutAgent::class)],
            'avec_compte' => ['sometimes', 'in:true,false,1,0'],
        ]);

        $requete = Agent::query()
            ->dansStructures($this->autorisation->perimetre($this->moi($request), $permission))
            ->orderBy('nom')->orderBy('postnom')->orderBy('prenom');

        if (isset($filtres['q'])) {
            $q = $request->string('q')->trim()->toString();
            $chiffres = preg_replace('/\s+/', '', $q) ?? '';
            $requete->where(function (Builder $r) use ($q, $chiffres) {
                foreach (preg_split('/\s+/', $q) ?: [] as $mot) {
                    $r->where(fn (Builder $m) => $m->whereRaw('nom ILIKE ?', ["%{$mot}%"])
                        ->orWhereRaw('postnom ILIKE ?', ["%{$mot}%"])
                        ->orWhereRaw('prenom ILIKE ?', ["%{$mot}%"]));
                }
                if (preg_match('/^[0-9]{3,7}$/', $chiffres) === 1) {
                    $r->orWhere('matricule', 'like', "{$chiffres}%");
                }
            });
        }
        if (isset($filtres['structure'])) {
            $structure = Structure::query()->where('uuid', $filtres['structure'])->first();
            $requete->dansStructures($structure ? $this->arbre->couverture($structure->id) : []);
        }
        if (isset($filtres['grade'])) {
            $requete->where('grade_id', Agent::idDe('grade', $request->string('grade')->toString()) ?? 0);
        }
        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }
        if (isset($filtres['avec_compte'])) {
            $request->boolean('avec_compte') ? $requete->has('compte') : $requete->doesntHave('compte');
        }

        return $requete;
    }

    private function fiche(Request $request, Agent $agent, int $code = 200): JsonResponse
    {
        $agent->loadMissing([...self::RELATIONS, 'enfants', 'elementsEnCours', 'comptesBancaires']);
        $sensible = $this->autorisation->couvre($this->moi($request), 'noyau.agent.consulter_sensible',
            $agent->affectationEnCours?->structure_id);

        return VerrouOptimiste::avecEtag(response()->json((new AgentResource($agent, $sensible))->resolve($request), $code), $agent);
    }

    private function trouver(Request $request, string $uuid, string $permission): Agent
    {
        return Agent::query()->where('uuid', $uuid)
            ->dansStructures($this->autorisation->perimetre($this->moi($request), $permission))
            ->with(self::RELATIONS)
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
}
