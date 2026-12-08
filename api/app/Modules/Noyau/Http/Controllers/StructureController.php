<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Http\Resources\AgentResumeResource;
use App\Modules\Noyau\Http\Resources\StructureResumeResource;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Models\ValeurReferentiel;
use App\Modules\Noyau\Structures\ArbreStructures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StructureController extends Controller
{
    public function __construct(private readonly ArbreStructures $arbre) {}

    /** GET /structures : arbre DEAMB → divisions → bureaux, avec le responsable de chaque structure. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['inclure_inactives' => ['sometimes', 'in:true,false,1,0']]);
        $inclureInactives = $request->boolean('inclure_inactives');

        $structures = $this->arbre->toutes();
        $racine = $structures->first(fn (Structure $s) => $s->parent_id === null);
        abort_if($racine === null, 404);

        $responsables = $this->responsables();
        $construire = function (Structure $s) use (&$construire, $structures, $responsables, $inclureInactives, $request): array {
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
                'enfants' => $enfants,
            ];
        };

        return response()->json($construire($racine));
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
