<?php

namespace App\Modules\Messagerie\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Message d'une conversation : en ajout seul.
 *
 * @property int $id
 * @property string $uuid
 * @property int $conversation_id
 * @property int $auteur_id
 * @property string $corps
 * @property CarbonImmutable $cree_le
 * @property-read Conversation $conversation
 * @property-read CompteUtilisateur $auteur
 * @property-read Collection<int, PieceJointe> $piecesJointes
 */
class Message extends Model
{
    use AvecColonnesAudit;

    protected $table = 'messagerie.message';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'auteur_id');
    }

    /** @return HasMany<PieceJointe, $this> */
    public function piecesJointes(): HasMany
    {
        return $this->hasMany(PieceJointe::class, 'message_id');
    }
}
