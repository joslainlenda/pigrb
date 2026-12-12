<?php

namespace App\Modules\Messagerie\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Conversation de la messagerie interne.
 *
 * @property int $id
 * @property string $uuid
 * @property string $sujet
 * @property CarbonImmutable $dernier_message_le
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read Collection<int, Participant> $participants
 * @property-read Collection<int, Message> $messages
 * @property-read Message|null $dernierMessage
 */
class Conversation extends Model
{
    use AvecColonnesAudit;

    protected $table = 'messagerie.conversation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'dernier_message_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
    ];

    /** @return HasMany<Participant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class, 'conversation_id');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    /** @return HasOne<Message, $this> */
    public function dernierMessage(): HasOne
    {
        return $this->hasOne(Message::class, 'conversation_id')->latestOfMany();
    }
}
