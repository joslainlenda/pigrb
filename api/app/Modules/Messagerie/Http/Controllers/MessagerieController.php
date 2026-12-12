<?php

namespace App\Modules\Messagerie\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Messagerie\Models\Conversation;
use App\Modules\Messagerie\Models\PieceJointe;
use App\Modules\Messagerie\Service\Messagerie;
use App\Modules\Messagerie\Service\Presentation;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\Probleme;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/** Messagerie interne (contrat messagerie.openapi.yaml) : réservée aux participants. */
class MessagerieController extends Controller
{
    public function __construct(
        private readonly Messagerie $messagerie,
        private readonly Presentation $presentation,
    ) {}

    /** GET /conversations?boite=toutes|non_lues|archivees&q= */
    public function index(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $filtres = $request->validate([
            'boite' => ['sometimes', Rule::in(['toutes', 'non_lues', 'archivees'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'par_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $boite = $filtres['boite'] ?? 'toutes';

        $requete = $this->messagerie->conversationsDe($moi)
            ->whereHas('participants', fn (Builder $p) => $p->where('compte_id', $moi->id)
                ->when($boite === 'archivees', fn (Builder $q) => $q->whereNotNull('archive_le'),
                    fn (Builder $q) => $q->whereNull('archive_le')));
        if ($boite === 'non_lues') {
            $requete = $this->messagerie->nonLues($requete, $moi);
        }
        $q = trim(is_string($filtres['q'] ?? null) ? $filtres['q'] : '');
        if ($q !== '') {
            $motif = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
            $requete->where(fn (Builder $r) => $r->where('sujet', 'ilike', $motif)
                ->orWhereHas('messages', fn (Builder $m) => $m->where('corps', 'ilike', $motif))
                ->orWhereHas('participants.compte.agent', fn (Builder $a) => $a->where('nom', 'ilike', $motif)
                    ->orWhere('postnom', 'ilike', $motif)->orWhere('prenom', 'ilike', $motif)));
        }

        $page = $requete->with(Presentation::RELATIONS)->orderByDesc('dernier_message_le')->orderByDesc('id')
            ->paginate($request->integer('par_page', 25), ['*'], 'page', $request->integer('page', 1));

        return response()->json([
            'donnees' => collect($page->items())->map(fn (Conversation $c) => $this->presentation->resume($c, $moi))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'par_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /non-lues : nombre de conversations non lues (pastille du menu). */
    public function nonLues(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $requete = $this->messagerie->conversationsDe($moi)
            ->whereHas('participants', fn (Builder $p) => $p->where('compte_id', $moi->id)->whereNull('archive_le'));

        return response()->json(['conversations' => $this->messagerie->nonLues($requete, $moi)->count()]);
    }

    /** POST /conversations (multipart si pièces jointes) */
    public function store(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $destinataires = $request->input('destinataires');
        $conversation = $this->messagerie->demarrer(
            $moi,
            is_array($destinataires) ? array_values(array_filter($destinataires, 'is_string')) : [],
            $request->string('sujet')->toString(),
            $request->string('corps')->toString(),
            $this->fichiers($request),
        );

        return $this->detail($moi, $conversation, 201);
    }

    /** GET /conversations/{uuid} : marque la conversation comme lue. */
    public function show(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $conversation = $this->trouver($moi, $uuid);
        $this->messagerie->marquerLu($moi, $conversation);

        return $this->detail($moi, $conversation);
    }

    /** POST /conversations/{uuid}/messages */
    public function repondre(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $conversation = $this->trouver($moi, $uuid);
        $this->messagerie->repondre($moi, $conversation, $request->string('corps')->toString(), $this->fichiers($request));

        return $this->detail($moi, $conversation, 201);
    }

    /** PUT /conversations/{uuid}/archive */
    public function archiver(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $request->validate(['archivee' => ['required', 'boolean']]);
        $conversation = $this->trouver($moi, $uuid);
        $this->messagerie->archiver($moi, $conversation, $request->boolean('archivee'));

        return $this->detail($moi, $conversation);
    }

    /** GET /destinataires?q= : comptes actifs à qui écrire (sauf soi). */
    public function destinataires(Request $request): JsonResponse
    {
        $moi = $this->moi($request);
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $q = trim($request->string('q')->toString());
        $motif = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';

        $comptes = CompteUtilisateur::query()
            ->where('statut', StatutCompte::Actif->value)
            ->where('id', '!=', $moi->id)
            ->where(fn (Builder $r) => $r->where('identifiant', 'ilike', $motif)
                ->orWhereHas('agent', fn (Builder $a) => $a->where('nom', 'ilike', $motif)
                    ->orWhere('postnom', 'ilike', $motif)->orWhere('prenom', 'ilike', $motif)))
            ->with(['agent.photo', 'agent.affectationEnCours.structure'])
            ->orderBy('identifiant')->limit(20)->get();

        return response()->json($comptes->map(fn (CompteUtilisateur $c) => $this->presentation->correspondant($c, $moi))->values()->all());
    }

    /** GET /pieces-jointes/{uuid}/lien : lien signé, pour un participant et un fichier sain. */
    public function lienPieceJointe(Request $request, string $uuid): JsonResponse
    {
        $moi = $this->moi($request);
        $piece = PieceJointe::query()->where('uuid', $uuid)
            ->whereHas('message.conversation.participants', fn (Builder $p) => $p->where('compte_id', $moi->id))
            ->with('document')->firstOrFail();
        $document = $piece->document;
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

    private function detail(CompteUtilisateur $moi, Conversation $conversation, int $statut = 200): JsonResponse
    {
        $conversation = Conversation::query()->with(Presentation::RELATIONS)->findOrFail($conversation->id);

        return response()->json($this->presentation->detail($conversation, $moi), $statut);
    }

    private function trouver(CompteUtilisateur $moi, string $uuid): Conversation
    {
        return $this->messagerie->conversationsDe($moi)->where('uuid', $uuid)->firstOrFail();
    }

    /** @return list<UploadedFile> */
    private function fichiers(Request $request): array
    {
        $fichiers = $request->file('pieces_jointes', []);

        return is_array($fichiers) ? array_values($fichiers) : [$fichiers];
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
