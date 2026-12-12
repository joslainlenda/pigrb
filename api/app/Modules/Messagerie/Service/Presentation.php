<?php

namespace App\Modules\Messagerie\Service;

use App\Modules\Messagerie\Models\Conversation;
use App\Modules\Messagerie\Models\Message;
use App\Modules\Messagerie\Models\Participant;
use App\Modules\Messagerie\Models\PieceJointe;
use App\Modules\Noyau\Models\CompteUtilisateur;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Schémas ConversationResume, Conversation, Message et Correspondant du contrat messagerie. */
final class Presentation
{
    /** Relations à charger pour présenter une conversation. */
    public const RELATIONS = [
        'participants.compte.agent.photo',
        'participants.compte.agent.affectationEnCours.structure',
        'dernierMessage.auteur.agent',
        'dernierMessage.piecesJointes',
    ];

    private ?CarbonImmutable $expire = null;

    public function __construct(private readonly Messagerie $messagerie) {}

    /** @return array<string, mixed> */
    public function resume(Conversation $conversation, CompteUtilisateur $moi): array
    {
        $dernier = $conversation->dernierMessage;
        $moiParticipant = $this->participant($conversation, $moi);

        return [
            'uuid' => $conversation->uuid,
            'sujet' => $conversation->sujet,
            'correspondants' => $conversation->participants
                ->reject(fn (Participant $p) => $p->compte_id === $moi->id)
                ->map(fn (Participant $p) => $this->correspondant($p->compte, $moi))->values()->all(),
            'dernier_message' => $dernier === null ? null : [
                'extrait' => Str::limit(preg_replace('/\s+/', ' ', $dernier->corps) ?? '', 140),
                'auteur' => $dernier->auteur_id === $moi->id ? 'Vous' : $dernier->auteur->agent->nomComplet(),
                'cree_le' => $dernier->cree_le->utc()->toIso8601ZuluString(),
                'pieces_jointes' => $dernier->piecesJointes->count(),
            ],
            'dernier_message_le' => $conversation->dernier_message_le->utc()->toIso8601ZuluString(),
            'non_lus' => $this->messagerie->nonLusDans($conversation, $moi),
            'archivee' => $moiParticipant?->archive_le !== null,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Conversation $conversation, CompteUtilisateur $moi): array
    {
        $messages = $conversation->messages()->with(['auteur.agent.photo', 'auteur.agent.affectationEnCours.structure', 'piecesJointes.document'])
            ->orderBy('id')->get();
        $dernierId = $messages->last()?->id;

        return [
            ...$this->resume($conversation, $moi),
            'participants' => $conversation->participants->map(fn (Participant $p) => [
                ...$this->correspondant($p->compte, $moi),
                'a_tout_lu' => $dernierId !== null && ($p->dernier_lu_id ?? 0) >= $dernierId,
            ])->values()->all(),
            'messages' => $messages->map(fn (Message $m) => $this->message($m, $moi))->values()->all(),
            'cree_le' => $conversation->cree_le->utc()->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public function message(Message $message, CompteUtilisateur $moi): array
    {
        return [
            'uuid' => $message->uuid,
            'auteur' => $this->correspondant($message->auteur, $moi),
            'corps' => $message->corps,
            'cree_le' => $message->cree_le->utc()->toIso8601ZuluString(),
            'pieces_jointes' => $message->piecesJointes->map(fn (PieceJointe $p) => [
                'uuid' => $p->uuid,
                'nom' => $p->document->nom_original,
                'type_mime' => $p->document->type_mime,
                'taille' => $p->document->taille,
                'statut_analyse' => $p->document->statut_analyse,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function correspondant(CompteUtilisateur $compte, CompteUtilisateur $moi): array
    {
        $agent = $compte->agent;
        $photo = $agent->photo;

        return [
            'uuid' => $compte->uuid,
            'identifiant' => $compte->identifiant,
            'nom_complet' => $agent->nomComplet(),
            'structure' => $agent->affectationEnCours?->structure?->code,
            'photo_url' => $photo !== null && $photo->statut_analyse === 'SAIN'
                ? URL::temporarySignedRoute('noyau.documents.fichier', $this->expire(), ['uuid' => $photo->uuid], absolute: false)
                : null,
            'moi' => $compte->id === $moi->id,
            'actif' => $compte->statut->value === 'ACTIF',
        ];
    }

    private function participant(Conversation $conversation, CompteUtilisateur $moi): ?Participant
    {
        return $conversation->participants->firstWhere('compte_id', $moi->id);
    }

    private function expire(): CarbonImmutable
    {
        $minutes = config('noyau.documents.minutes_lien');

        return $this->expire ??= CarbonImmutable::now()->addMinutes(is_numeric($minutes) ? (int) $minutes : 5);
    }
}
