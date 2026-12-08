<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Audit\Journal;
use App\Modules\Noyau\Http\Resources\EvenementAuditResource;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\EvenementAudit;
use App\Modules\Noyau\Support\Dates;
use App\Modules\Noyau\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function evenements(Request $request): JsonResponse
    {
        $filtres = $request->validate([
            'compte' => ['sometimes', 'uuid'],
            'action' => ['sometimes', 'string', 'max:100'],
            'objet_type' => ['sometimes', 'string', 'max:60'],
            'objet_uuid' => ['sometimes', 'uuid'],
            'du' => ['sometimes', 'date_format:Y-m-d'],
            'au' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:du'],
        ]);

        $requete = EvenementAudit::query()->with('compte')->orderByDesc('id');

        if (isset($filtres['compte'])) {
            $requete->where('compte_id', CompteUtilisateur::query()->where('uuid', $filtres['compte'])->value('id') ?? 0);
        }
        foreach (['action', 'objet_type', 'objet_uuid'] as $champ) {
            if (isset($filtres[$champ])) {
                $requete->where($champ, $filtres[$champ]);
            }
        }
        if (isset($filtres['du'])) {
            $requete->where('horodatage', '>=', CarbonImmutable::parse($request->string('du')->toString(), Dates::FUSEAU)->startOfDay()->utc());
        }
        if (isset($filtres['au'])) {
            $requete->where('horodatage', '<', CarbonImmutable::parse($request->string('au')->toString(), Dates::FUSEAU)->addDay()->startOfDay()->utc());
        }

        return Pagination::reponse($request, $requete, EvenementAuditResource::class);
    }

    public function integrite(Request $request, Journal $journal): JsonResponse
    {
        $request->validate([
            'du' => ['required', 'date_format:Y-m-d'],
            'au' => ['required', 'date_format:Y-m-d', 'after_or_equal:du'],
        ]);

        return response()->json($journal->verifier($request->string('du')->toString(), $request->string('au')->toString()));
    }
}
