<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Evaluation\Cartographie;
use App\Modules\Pigrb\Evaluation\SaisieEvaluation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** GET /cartographie : matrice, répartitions et classement des risques évalués. */
class CartographieController extends Controller
{
    public function __invoke(Request $request, Cartographie $cartographie): JsonResponse
    {
        $filtres = $request->validate([
            'famille' => ['sometimes', 'string', 'max:30'],
            'structure' => ['sometimes', 'uuid'],
            'horizon' => ['sometimes', 'integer', Rule::in([1, 3, 5])],
            'periode' => ['sometimes', 'string', 'regex:'.SaisieEvaluation::FORMAT_PERIODE],
            'classe' => ['sometimes', 'string', 'regex:/^[A-Z0-9_]{1,30}$/'],
            'probabilite' => ['sometimes', 'integer', 'between:1,5'],
            'impact' => ['sometimes', 'integer', 'between:1,5'],
        ]);
        foreach (['horizon', 'probabilite', 'impact'] as $entier) {
            if (isset($filtres[$entier])) {
                $filtres[$entier] = $request->integer($entier);
            }
        }
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        /** @var array{famille?: string, structure?: string, horizon?: int, periode?: string, classe?: string, probabilite?: int, impact?: int} $filtres */
        return response()->json($cartographie->pour($moi, $filtres));
    }
}
