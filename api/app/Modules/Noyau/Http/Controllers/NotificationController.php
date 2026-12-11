<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Notifications du compte connecté : les 50 plus récentes, et leur lecture. */
class NotificationController extends Controller
{
    public const LIMITE = 50;

    /** GET /notifications[?non_lues=true] */
    public function index(Request $request): JsonResponse
    {
        $requete = Notification::query()->where('compte_id', $this->moi($request)->id)
            ->orderByDesc('cree_le')->orderByDesc('id')->limit(self::LIMITE);
        if ($request->boolean('non_lues')) {
            $requete->whereNull('lue_le');
        }

        return response()->json($requete->get()->map(fn (Notification $n) => [
            'uuid' => $n->uuid,
            'type' => $n->type,
            'titre' => $n->titre,
            'contenu' => $n->contenu,
            'lien' => $n->lien,
            'cree_le' => $n->cree_le->utc()->toIso8601ZuluString(),
            'lue_le' => $n->lue_le?->utc()->toIso8601ZuluString(),
        ])->values()->all());
    }

    /** PUT /notifications/{uuid}/lue : seulement les siennes (404 sinon). */
    public function lue(Request $request, string $uuid): JsonResponse
    {
        $notification = Notification::query()->where('compte_id', $this->moi($request)->id)->where('uuid', $uuid)->firstOrFail();
        if ($notification->lue_le === null) {
            $notification->update(['lue_le' => now()]);
        }

        return response()->json(null, 204);
    }

    /** PUT /notifications/lues : toutes les siennes. */
    public function toutesLues(Request $request): JsonResponse
    {
        Notification::query()->where('compte_id', $this->moi($request)->id)->whereNull('lue_le')
            ->update(['lue_le' => now(), 'modifie_le' => now(), 'version' => DB::raw('version + 1')]);

        return response()->json(null, 204);
    }

    private function moi(Request $request): CompteUtilisateur
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        return $moi;
    }
}
