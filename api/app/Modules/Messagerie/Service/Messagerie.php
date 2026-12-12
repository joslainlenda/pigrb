<?php

namespace App\Modules\Messagerie\Service;

use App\Modules\Messagerie\Models\Conversation;
use App\Modules\Messagerie\Models\Message;
use App\Modules\Messagerie\Models\Participant;
use App\Modules\Noyau\Demandes\DepotDocuments;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Modules\Noyau\Models\CompteUtilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Messagerie interne : tout compte actif écrit à d'autres comptes actifs. Seuls les participants
 * voient une conversation ; aucun rôle, pas même l'administration, n'y a accès. Le contenu des
 * messages n'est pas inscrit au journal d'audit.
 */
final class Messagerie
{
    public const DESTINATAIRES_MAX = 50;

    public const PIECES_MAX = 5;

    public const TAILLE_MAX_KO = 10240;

    public const CORPS_MAX = 20000;

    public function __construct(private readonly DepotDocuments $depot) {}

    /**
     * @param  list<string>  $destinataires  uuid des comptes
     * @param  list<UploadedFile>  $fichiers
     */
    public function demarrer(CompteUtilisateur $moi, array $destinataires, string $sujet, string $corps, array $fichiers): Conversation
    {
        $this->valider(['sujet' => $sujet, 'corps' => $corps, 'destinataires' => $destinataires, 'pieces_jointes' => $fichiers], true);

        $comptes = CompteUtilisateur::query()
            ->whereIn('uuid', $destinataires)
            ->where('statut', StatutCompte::Actif->value)
            ->where('id', '!=', $moi->id)
            ->pluck('id');
        if ($comptes->count() !== count(array_unique(array_diff($destinataires, [$moi->uuid])))
            || $comptes->isEmpty()) {
            throw ValidationException::withMessages(['destinataires' => 'Choisissez un ou plusieurs comptes actifs, autres que le vôtre.']);
        }

        return DB::transaction(function () use ($moi, $comptes, $sujet, $corps, $fichiers): Conversation {
            $conversation = Conversation::query()->create([
                'uuid' => (string) Str::uuid(),
                'sujet' => trim($sujet),
            ]);
            foreach ($comptes->push($moi->id)->unique() as $id) {
                $conversation->participants()->create(['compte_id' => $id]);
            }
            $this->ajouterMessage($moi, $conversation, $corps, $fichiers);

            return $conversation;
        });
    }

    /** @param  list<UploadedFile>  $fichiers */
    public function repondre(CompteUtilisateur $moi, Conversation $conversation, string $corps, array $fichiers): Message
    {
        $this->valider(['corps' => $corps, 'pieces_jointes' => $fichiers], false);

        return DB::transaction(fn (): Message => $this->ajouterMessage($moi, $conversation, $corps, $fichiers));
    }

    /** Tout est lu jusqu'au dernier message. */
    public function marquerLu(CompteUtilisateur $moi, Conversation $conversation): void
    {
        $dernier = Message::query()->where('conversation_id', $conversation->id)->max('id');
        Participant::query()->where('conversation_id', $conversation->id)->where('compte_id', $moi->id)
            ->where(fn (Builder $q) => $q->whereNull('dernier_lu_id')->orWhere('dernier_lu_id', '<', $dernier))
            ->update(['dernier_lu_id' => $dernier]);
    }

    public function archiver(CompteUtilisateur $moi, Conversation $conversation, bool $archive): void
    {
        Participant::query()->where('conversation_id', $conversation->id)->where('compte_id', $moi->id)
            ->update(['archive_le' => $archive ? now() : null]);
    }

    /**
     * Conversations dont le compte est participant.
     *
     * @return Builder<Conversation>
     */
    public function conversationsDe(CompteUtilisateur $moi): Builder
    {
        return Conversation::query()->whereHas('participants', fn (Builder $p) => $p->where('compte_id', $moi->id));
    }

    /**
     * Restreint aux conversations qui ont des messages non lus du compte (écrits par d'autres).
     *
     * @param  Builder<Conversation>  $requete
     * @return Builder<Conversation>
     */
    public function nonLues(Builder $requete, CompteUtilisateur $moi): Builder
    {
        return $requete->whereExists(fn (QueryBuilder $q) => $q->from('messagerie.participant as p')
            ->join('messagerie.message as m', 'm.conversation_id', '=', 'p.conversation_id')
            ->whereColumn('p.conversation_id', 'messagerie.conversation.id')
            ->where('p.compte_id', $moi->id)
            ->where('m.auteur_id', '!=', $moi->id)
            ->whereRaw('m.id > coalesce(p.dernier_lu_id, 0)'));
    }

    /** Nombre de messages non lus du compte dans une conversation. */
    public function nonLusDans(Conversation $conversation, CompteUtilisateur $moi): int
    {
        $participant = $conversation->participants->firstWhere('compte_id', $moi->id);

        return Message::query()->where('conversation_id', $conversation->id)
            ->where('auteur_id', '!=', $moi->id)
            ->where('id', '>', $participant->dernier_lu_id ?? 0)
            ->count();
    }

    /** @param  list<UploadedFile>  $fichiers */
    private function ajouterMessage(CompteUtilisateur $moi, Conversation $conversation, string $corps, array $fichiers): Message
    {
        $message = $conversation->messages()->create([
            'uuid' => (string) Str::uuid(),
            'auteur_id' => $moi->id,
            'corps' => trim($corps),
        ]);
        foreach ($fichiers as $fichier) {
            $document = $this->depot->deposer($fichier, 'messagerie');
            $message->piecesJointes()->create(['uuid' => (string) Str::uuid(), 'document_id' => $document->id]);
        }
        $conversation->update(['dernier_message_le' => now()]);

        // L'auteur a lu son propre message ; les autres retrouvent la conversation si elle était archivée.
        Participant::query()->where('conversation_id', $conversation->id)->where('compte_id', $moi->id)
            ->update(['dernier_lu_id' => $message->id, 'archive_le' => null]);
        Participant::query()->where('conversation_id', $conversation->id)->where('compte_id', '!=', $moi->id)
            ->whereNotNull('archive_le')->update(['archive_le' => null]);

        return $message;
    }

    /** @param  array<string, mixed>  $donnees */
    private function valider(array $donnees, bool $nouvelle): void
    {
        $regles = [
            'corps' => ['required', 'string', 'max:'.self::CORPS_MAX],
            'pieces_jointes' => ['array', 'max:'.self::PIECES_MAX],
            'pieces_jointes.*' => ['file', 'max:'.self::TAILLE_MAX_KO, 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,csv,txt,jpg,jpeg,png'],
        ];
        if ($nouvelle) {
            $regles += [
                'sujet' => ['required', 'string', 'max:200'],
                'destinataires' => ['required', 'array', 'min:1', 'max:'.self::DESTINATAIRES_MAX],
                'destinataires.*' => ['uuid'],
            ];
        }

        Validator::make($donnees, $regles, [
            'sujet.required' => 'Indiquez l\'objet du message.',
            'corps.required' => 'Écrivez le message.',
            'destinataires.required' => 'Choisissez au moins un destinataire.',
            'destinataires.max' => 'Au plus '.self::DESTINATAIRES_MAX.' destinataires.',
            'pieces_jointes.max' => 'Au plus '.self::PIECES_MAX.' pièces jointes.',
            'pieces_jointes.*.mimes' => 'Pièce jointe refusée : PDF, Word, Excel, PowerPoint, CSV, texte ou image (JPEG, PNG) seulement.',
            'pieces_jointes.*.max' => 'Une pièce jointe dépasse 10 Mo.',
        ])->validate();
    }
}
