<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Arrêté de transfert d'un agent.
 *
 * @property int $id
 * @property string $uuid
 * @property int $agent_id
 * @property string $reference_arrete
 * @property CarbonImmutable|null $date_arrete
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 */
class AgentTransfert extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.agent_transfert';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_arrete' => 'immutable_date',
        'cree_le' => 'immutable_datetime',
    ];
}
