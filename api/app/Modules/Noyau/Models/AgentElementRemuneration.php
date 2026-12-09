<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * « Perçu ou non » d'un élément de rémunération sur une période (jamais de montant).
 *
 * @property int $id
 * @property int $agent_id
 * @property int $type_id
 * @property bool $percu
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 */
class AgentElementRemuneration extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.agent_element_remuneration';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'percu' => 'boolean',
        'date_debut' => 'immutable_date',
        'date_fin' => 'immutable_date',
    ];
}
