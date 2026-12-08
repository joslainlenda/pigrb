<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Http\Resources\AgentResource;
use App\Modules\Noyau\Http\Resources\AgentResumeResource;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Modules\Noyau\Support\Pagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fiche agent simplifiée : consultation limitée au périmètre du demandeur.
 * La saisie et les données sensibles viendront avec le module 3.
 */
class AgentController extends Controller
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly ArbreStructures $arbre,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'structure' => ['sometimes', 'uuid'],
            'grade' => ['sometimes', 'string', 'max:30'],
            'statut' => ['sometimes', Rule::enum(StatutAgent::class)],
            'avec_compte' => ['sometimes', 'in:true,false,1,0'],
        ]);

        /** @var CompteUtilisateur $moi */
        $moi = $request->user();
        $perimetre = $this->autorisation->perimetre($moi, 'noyau.agent.consulter');

        $requete = Agent::query()
            ->dansStructures($perimetre)
            ->with(['affectationEnCours.structure', 'compte'])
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
            $requete->where('grade_id', array_flip(ValeurReferentiel::codes('grade'))[$request->string('grade')->toString()] ?? 0);
        }

        if (isset($filtres['statut'])) {
            $requete->where('statut', $filtres['statut']);
        }

        if (isset($filtres['avec_compte'])) {
            $request->boolean('avec_compte') ? $requete->has('compte') : $requete->doesntHave('compte');
        }

        return Pagination::reponse($request, $requete, AgentResumeResource::class);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();

        $agent = Agent::query()
            ->where('uuid', $uuid)
            ->dansStructures($this->autorisation->perimetre($moi, 'noyau.agent.consulter'))
            ->with(['affectationEnCours.structure', 'compte'])
            ->firstOrFail();

        return response()->json((new AgentResource($agent))->resolve($request))
            ->setEtag((string) $agent->version);
    }
}
