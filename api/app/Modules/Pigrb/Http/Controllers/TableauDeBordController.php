<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\TableauDeBord\TableauDeBordPigrb;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tableau de bord du module PIGRB (étape 5h). */
class TableauDeBordController extends Controller
{
    public function __construct(private readonly TableauDeBordPigrb $tableau) {}

    /** GET /tableau-de-bord */
    public function __invoke(Request $request): JsonResponse
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        return response()->json($this->tableau->pour($moi));
    }
}
