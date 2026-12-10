<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Attributions;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Http\Resources\AttributionResource;
use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Support\Dates;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttributionController extends Controller
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly Attributions $attributions,
    ) {}

    /** GET /comptes/{uuid}/attributions : en cours et passées, la plus récente d'abord. */
    public function index(Request $request, string $uuid): JsonResponse
    {
        $compte = $this->compte($request, $uuid, 'noyau.compte.consulter');

        $liste = AttributionRole::query()
            ->where('compte_id', $compte->id)
            ->with(['role', 'structure', 'attribuePar.agent'])
            ->orderByDesc('date_debut')->orderByDesc('id')
            ->get();

        return response()->json(AttributionResource::collection($liste)->resolve($request));
    }

    public function store(Request $request, string $uuid): JsonResponse
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();
        $compte = $this->compte($request, $uuid, 'noyau.role.attribuer');

        /** @var array{role_code: string, perimetre_uuid: string, inclut_sous_structures?: bool, date_debut: string, date_fin?: string|null, motif?: string|null} $saisie */
        $saisie = $request->validate(CompteController::reglesAttribution());
        $attribution = $this->attributions->attribuer($moi, $compte, $saisie);
        $attribution->load(['role', 'structure', 'attribuePar.agent']);

        return response()->json((new AttributionResource($attribution))->resolve($request), 201);
    }

    /**
     * PUT /attributions/{uuid}/fin. Pour une fin immédiate, indiquer la veille (la date de fin est incluse).
     * Une fin à la veille du début annule l'attribution : c'est le cas d'un rôle attribué le jour même.
     */
    public function fin(Request $request, string $uuid): JsonResponse
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();
        $request->validate([
            'date_fin' => ['required', 'date_format:Y-m-d'],
            'motif' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $attribution = AttributionRole::query()
            ->where('uuid', $uuid)
            ->whereHas('compte.agent', fn (Builder $a) => $a->dansStructures($this->autorisation->perimetre($moi, 'noyau.role.attribuer')))
            ->with(['role', 'structure', 'attribuePar.agent'])
            ->firstOrFail();

        if ($attribution->compte_id === $moi->id) {
            throw new AuthorizationException('Aucune action n\'est permise sur ses propres rôles.');
        }

        $minimum = max($attribution->date_debut->subDay()->toDateString(), now(Dates::FUSEAU)->subDay()->toDateString());
        if ($request->string('date_fin')->toString() < $minimum) {
            throw ValidationException::withMessages(['date_fin' => "La date de fin ne peut pas précéder le {$minimum}."]);
        }
        if ($attribution->date_fin !== null && $attribution->date_fin->toDateString() < Dates::aujourdhui()) {
            throw ValidationException::withMessages(['date_fin' => 'Cette attribution est déjà terminée.']);
        }

        $this->attributions->terminer($attribution, $request->string('date_fin')->toString(), $request->string('motif')->toString());

        return response()->json((new AttributionResource($attribution->refresh()))->resolve($request));
    }

    private function compte(Request $request, string $uuid, string $permission): CompteUtilisateur
    {
        /** @var CompteUtilisateur $moi */
        $moi = $request->user();

        return CompteUtilisateur::query()
            ->where('uuid', $uuid)
            ->whereHas('agent', fn (Builder $a) => $a->dansStructures($this->autorisation->perimetre($moi, $permission)))
            ->firstOrFail();
    }
}
