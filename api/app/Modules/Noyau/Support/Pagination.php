<?php

namespace App\Modules\Noyau\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Listes paginées du contrat : paramètres page et par_page (max 100), réponse {donnees, meta}.
 */
final class Pagination
{
    /**
     * @template TModele of Model
     *
     * @param  Builder<TModele>  $requete
     * @param  class-string<JsonResource>  $ressource
     */
    public static function reponse(Request $request, Builder $requete, string $ressource): JsonResponse
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'par_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $parPage = $request->integer('par_page', 25);
        $page = $request->integer('page', 1);

        /** @var LengthAwarePaginator<int, TModele> $resultat */
        $resultat = $requete->paginate($parPage, ['*'], 'page', $page);

        return response()->json([
            'donnees' => $ressource::collection($resultat->items())->resolve($request),
            'meta' => [
                'page' => $resultat->currentPage(),
                'par_page' => $resultat->perPage(),
                'total' => $resultat->total(),
            ],
        ]);
    }
}
