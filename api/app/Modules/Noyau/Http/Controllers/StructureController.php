<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Http\Resources\AgentResumeResource;
use App\Modules\Noyau\Http\Resources\StructureResumeResource;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Structures\ArbreStructures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class StructureController extends Controller
{
    /** Nombre d'agents présentés (photos empilées) par structure. */
    private const APERCU = 10;

    public function __construct(
        private readonly ArbreStructures $arbre,
        private readonly Autorisation $autorisation,
    ) {}

    /** GET /structures : arbre DEAMB → divisions → bureaux, avec le responsable et l'effectif de chaque structure. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['inclure_inactives' => ['sometimes', 'in:true,false,1,0']]);
        $inclureInactives = $request->boolean('inclure_inactives');

        $structures = $this->arbre->toutes();
        $racine = $structures->first(fn (Structure $s) => $s->parent_id === null);
        abort_if($racine === null, 404);

        $responsables = $this->responsables();
        $effectifs = $this->effectifs();
        $moi = $request->user();
        $apercus = $moi instanceof CompteUtilisateur ? $this->apercus($moi) : [];
        $construire = function (Structure $s) use (&$construire, $structures, $responsables, $effectifs, $apercus, $inclureInactives, $request): array {
            $enfants = $structures->where('parent_id', $s->id)
                ->filter(fn (Structure $e) => $inclureInactives || $e->estActive())
                ->sortBy('code')
                ->map(fn (Structure $e) => $construire($e))
                ->values()
                ->all();
            $responsable = $responsables[$s->id] ?? null;

            return (new StructureResumeResource($s))->resolve($request) + [
                'actif' => $s->estActive(),
                'valide_du' => $s->valide_du->toDateString(),
                'valide_au' => $s->valide_au?->toDateString(),
                'responsable' => $responsable ? (new AgentResumeResource($responsable))->resolve($request) : null,
                'effectif' => $effectifs[$s->id] ?? 0,
                'apercu_agents' => $apercus[$s->id] ?? [],
                'enfants' => $enfants,
            ];
        };

        return response()->json($construire($racine));
    }

    /**
     * Agents actifs affectés directement à chaque structure (affectation en cours).
     *
     * @return array<int, int> structure_id => nombre
     */
    private function effectifs(): array
    {
        $lignes = DB::table('noyau.agent_affectation as af')
            ->join('noyau.agent as a', 'a.id', '=', 'af.agent_id')
            ->whereNull('af.date_fin')
            ->where('a.statut', 'ACTIF')
            ->groupBy('af.structure_id')
            ->selectRaw('af.structure_id, count(*) AS nombre')
            ->pluck('nombre', 'structure_id');
        $effectifs = [];
        foreach ($lignes as $structure => $nombre) {
            $effectifs[(int) $structure] = is_numeric($nombre) ? (int) $nombre : 0;
        }

        return $effectifs;
    }

    /**
     * Les premiers agents actifs de chaque structure (ordre des grades, puis nom), avec un lien
     * signé vers leur photo si elle est saine. Seulement dans le périmètre noyau.agent.consulter.
     *
     * @return array<int, list<array{uuid: string, nom_complet: string, photo_url: string|null}>>
     */
    private function apercus(CompteUtilisateur $moi): array
    {
        $perimetre = $this->autorisation->perimetre($moi, 'noyau.agent.consulter');
        if ($perimetre === []) {
            return [];
        }

        $classement = DB::table('noyau.agent_affectation as af')
            ->join('noyau.agent as a', 'a.id', '=', 'af.agent_id')
            ->leftJoin('reference.grade as g', 'g.id', '=', 'a.grade_id')
            ->whereNull('af.date_fin')
            ->where('a.statut', 'ACTIF')
            ->whereIn('af.structure_id', $perimetre)
            ->selectRaw('af.structure_id, a.id AS agent_id, row_number() OVER (PARTITION BY af.structure_id ORDER BY g.ordre NULLS LAST, a.nom, a.prenom, a.id) AS rang');
        $lignes = DB::query()->fromSub($classement, 't')
            ->where('rang', '<=', self::APERCU)
            ->orderBy('structure_id')->orderBy('rang')
            ->get(['structure_id', 'agent_id']);

        $ids = [];
        foreach ($lignes as $ligne) {
            $ids[] = is_numeric($ligne->agent_id) ? (int) $ligne->agent_id : 0;
        }
        $agents = Agent::query()->whereIn('id', $ids)->with('photo')->get()->keyBy('id');

        $minutes = config('noyau.documents.minutes_lien');
        $expire = now()->addMinutes(is_numeric($minutes) ? (int) $minutes : 5);
        $resultat = [];
        foreach ($lignes as $ligne) {
            $agent = $agents->get(is_numeric($ligne->agent_id) ? (int) $ligne->agent_id : 0);
            if (! $agent instanceof Agent) {
                continue;
            }
            $photo = $agent->photo;
            $resultat[is_numeric($ligne->structure_id) ? (int) $ligne->structure_id : 0][] = [
                'uuid' => $agent->uuid,
                'nom_complet' => $agent->nomComplet(),
                'photo_url' => $photo !== null && $photo->statut_analyse === 'SAIN'
                    ? URL::temporarySignedRoute('noyau.documents.fichier', $expire, ['uuid' => $photo->uuid], absolute: false)
                    : null,
            ];
        }

        return $resultat;
    }

    /**
     * Responsable = agent actif affecté à la structure avec le grade correspondant
     * (DIRECTEUR pour la DEAMB, CD pour une division, CB pour un bureau).
     *
     * @return array<int, Agent>
     */
    private function responsables(): array
    {
        $grades = array_flip(ValeurReferentiel::codes('grade'));
        $agents = Agent::query()
            ->where('statut', 'ACTIF')
            ->whereIn('grade_id', array_filter([$grades['DIRECTEUR'] ?? null, $grades['CD'] ?? null, $grades['CB'] ?? null]))
            ->whereHas('affectationEnCours')
            ->with(['affectationEnCours.structure', 'compte'])
            ->orderBy('id')
            ->get();

        $resultat = [];
        foreach ($agents as $agent) {
            $structure = $agent->affectationEnCours?->structure;
            if ($structure !== null && ! isset($resultat[$structure->id])
                && $agent->codeGrade() === $structure->type->gradeResponsable()) {
                $resultat[$structure->id] = $agent;
            }
        }

        return $resultat;
    }
}
