<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Http\Resources\ValeurReferentielResource;
use App\Modules\Noyau\Models\ValeurReferentiel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferentielController extends Controller
{
    /**
     * Valeurs d'un référentiel, actives et désactivées, dans l'ordre d'affichage.
     * Le contrat attend un tableau nu, sans enveloppe « data ».
     */
    public function index(Request $request, string $table): JsonResponse
    {
        $valeurs = ValeurReferentiel::de($table)
            ->orderBy('ordre')
            ->orderBy('libelle')
            ->get();

        return response()->json(
            ValeurReferentielResource::collection($valeurs)->resolve($request)
        );
    }
}
