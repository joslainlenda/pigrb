<?php

namespace App\Modules\Messagerie\Models;

use App\Modules\Noyau\Models\Document;
use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce jointe d'un message (document passé à l'antivirus, servi par lien signé une fois sain).
 *
 * @property int $id
 * @property string $uuid
 * @property int $message_id
 * @property int $document_id
 * @property-read Message $message
 * @property-read Document $document
 */
class PieceJointe extends Model
{
    use AvecColonnesAudit;

    protected $table = 'messagerie.piece_jointe';

    protected $guarded = ['id', 'version'];

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
