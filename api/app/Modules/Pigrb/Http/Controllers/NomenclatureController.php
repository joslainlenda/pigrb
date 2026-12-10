<?php

namespace App\Modules\Pigrb\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pigrb\Models\CategorieRisque;
use App\Modules\Pigrb\Models\FamilleRisque;
use App\Modules\Pigrb\Models\NatureRisque;
use App\Modules\Pigrb\Models\SousCategorieRisque;
use Illuminate\Http\JsonResponse;

/**
 * Nomenclature des risques en arbre (familles → catégories → sous-catégories) et natures par axe,
 * pour les formulaires et les filtres. Valeurs actives seulement.
 */
class NomenclatureController extends Controller
{
    /** GET /nomenclature */
    public function index(): JsonResponse
    {
        $familles = FamilleRisque::query()->where('actif', true)->orderBy('ordre')
            ->with(['categories' => fn ($q) => $q->where('actif', true)->orderBy('ordre')
                ->with(['sousCategories' => fn ($s) => $s->where('actif', true)->orderBy('ordre')])])
            ->get();

        $natures = NatureRisque::query()->where('actif', true)->orderBy('ordre')->get();

        return response()->json([
            'familles' => $familles->map(fn (FamilleRisque $f) => [
                'code' => $f->code,
                'libelle' => $f->libelle,
                'categories' => $f->categories->map(fn (CategorieRisque $c) => [
                    'code' => $c->code,
                    'libelle' => $c->libelle,
                    'sous_categories' => $c->sousCategories->map(fn (SousCategorieRisque $s) => [
                        'code' => $s->code,
                        'libelle' => $s->libelle,
                    ])->values(),
                ])->values(),
            ])->values(),
            'natures' => collect(NatureRisque::AXES)->mapWithKeys(fn (string $axe) => [
                strtolower($axe) => $natures->where('axe', $axe)
                    ->map(fn (NatureRisque $n) => ['code' => $n->code, 'libelle' => $n->libelle])->values(),
            ]),
        ]);
    }
}
