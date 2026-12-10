<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Noyau\Support\Statistiques;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StatistiqueController extends Controller
{
    /** GET /statistiques[?structure=uuid] : compteurs des rubriques que le compte peut consulter, dans son périmètre. */
    public function index(Request $request, Statistiques $statistiques): JsonResponse
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        $request->validate(['structure' => ['sometimes', 'uuid']]);
        $filtre = null;
        if ($request->filled('structure')) {
            $filtre = Structure::query()->where('uuid', $request->string('structure')->toString())->firstOrFail();
        }

        return response()->json($statistiques->pour($moi, $filtre));
    }
}
