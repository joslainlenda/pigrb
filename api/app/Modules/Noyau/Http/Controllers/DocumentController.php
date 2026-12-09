<?php

namespace App\Modules\Noyau\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Models\Document;
use App\Support\Probleme;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photos et pièces : jamais servies directement. Un gestionnaire du périmètre obtient un lien
 * signé de 5 minutes, et seulement pour un fichier déclaré SAIN par l'antivirus.
 */
class DocumentController extends Controller
{
    public function __construct(private readonly Autorisation $autorisation) {}

    /** GET /documents/{uuid}/lien */
    public function lien(Request $request, string $uuid): JsonResponse
    {
        $moi = $request->user();
        if (! $moi instanceof CompteUtilisateur) {
            throw new AuthorizationException;
        }

        // Pièce d'une demande du périmètre, ou photo d'un agent du périmètre.
        $document = Document::query()->where('uuid', $uuid)->firstOrFail();
        $visible = DemandeEnregistrement::query()
            ->whereIn('bureau_id', $this->autorisation->perimetre($moi, 'noyau.demande.consulter'))
            ->whereHas('pieces', fn (Builder $p) => $p->where('document_id', $document->id))
            ->exists()
            || Agent::query()->where('photo_document_id', $document->id)
                ->dansStructures($this->autorisation->perimetre($moi, 'noyau.agent.consulter'))
                ->exists();
        if (! $visible) {
            throw new ModelNotFoundException;
        }

        if ($document->statut_analyse !== 'SAIN') {
            return Probleme::reponse(409, 'document-en-quarantaine', 'Conflit avec l\'état actuel',
                $document->statut_analyse === 'INFECTE'
                    ? 'Ce fichier a été détecté comme infecté et supprimé.'
                    : 'Ce fichier est en cours d\'analyse antivirus. Réessayez dans quelques minutes.');
        }

        $minutes = config('noyau.documents.minutes_lien');
        $expire = now()->addMinutes(is_numeric($minutes) ? (int) $minutes : 5);

        return response()->json([
            'url' => URL::temporarySignedRoute('noyau.documents.fichier', $expire, ['uuid' => $document->uuid], absolute: false),
            'expire_le' => $expire->utc()->toIso8601ZuluString(),
        ]);
    }

    /** GET /documents/{uuid}/fichier?signature=… : le lien signé lui-même (sans session). */
    public function fichier(string $uuid): Response
    {
        $document = Document::query()->where('uuid', $uuid)->where('statut_analyse', 'SAIN')->firstOrFail();
        $disque = Storage::disk($document->disque);
        if (! $disque->exists($document->chemin)) {
            throw new ModelNotFoundException;
        }

        return $disque->response($document->chemin, null, [
            'Content-Type' => $document->type_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ], 'inline');
    }
}
