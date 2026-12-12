<?php

namespace App\Modules\Messagerie\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participant d'une conversation, avec son propre état de lecture et d'archivage.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $compte_id
 * @property int|null $dernier_lu_id
 * @property CarbonImmutable|null $archive_le
 * @property-read Conversation $conversation
 * @property-read CompteUtilisateur $compte
 */
class Participant extends Model
{
    use AvecColonnesAudit;

    protected $table = 'messagerie.participant';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'archive_le' => 'immutable_datetime',
        'dernier_lu_id' => 'integer',
    ];

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'compte_id');
    }
}
