<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Modules\Pigrb\Models\MethodeEvaluation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Versions des paramètres méthodologiques. Une version publiée ne se modifie pas ; sa date
 * d'effet ne peut pas être passée, pour ne pas réécrire les évaluations antérieures.
 */
class MethodeController extends Controller
{
    /** GET /methodes : de la plus récente à la plus ancienne, avec la version en vigueur. */
    public function index(): JsonResponse
    {
        $enVigueur = MethodeEvaluation::enVigueur();

        return response()->json(MethodeEvaluation::query()->orderByDesc('date_effet')->orderByDesc('id')->get()
            ->map(fn (MethodeEvaluation $m) => $this->presenter($m, $m->id === $enVigueur?->id)));
    }

    /** POST /methodes */
    public function store(Request $request, Journal $journal): JsonResponse
    {
        $donnees = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,30}$/', Rule::unique(MethodeEvaluation::class, 'code')],
            'libelle' => ['required', 'string', 'max:200'],
            'statut' => ['required', Rule::in(['PROVISOIRE', 'VALIDE'])],
            'date_effet' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Dates::aujourdhui()],
            'commentaire' => ['nullable', 'string', 'max:5000'],
            'regles' => ['required', 'array'],
        ], ['date_effet.after_or_equal' => 'La date d\'effet ne peut pas être passée.']);

        $regles = is_array($donnees['regles']) ? $donnees['regles'] : [];
        $methode = MethodeEvaluation::query()->create([
            'uuid' => (string) Str::uuid(),
            'code' => $donnees['code'],
            'libelle' => $donnees['libelle'],
            'statut' => $donnees['statut'],
            'date_effet' => $donnees['date_effet'],
            'commentaire' => $donnees['commentaire'] ?? null,
            'regles' => Methode::valider(array_filter($regles, 'is_string', ARRAY_FILTER_USE_KEY)),
        ]);
        $journal->enregistrer('pigrb.methode.creer', 'parametre_methode', $methode->uuid, null,
            ['code' => $methode->code, 'statut' => $methode->statut, 'date_effet' => $donnees['date_effet'], 'regles' => $methode->regles]);

        return response()->json($this->presenter($methode->refresh(), $methode->id === MethodeEvaluation::enVigueur()?->id), 201);
    }

    /** @return array<string, mixed> */
    private function presenter(MethodeEvaluation $m, bool $enVigueur): array
    {
        return [
            'uuid' => $m->uuid,
            'code' => $m->code,
            'libelle' => $m->libelle,
            'statut' => $m->statut,
            'date_effet' => $m->date_effet->toDateString(),
            'en_vigueur' => $enVigueur,
            'regles' => $m->regles,
            'commentaire' => $m->commentaire,
            'cree_le' => $m->cree_le->utc()->toIso8601ZuluString(),
        ];
    }
}
