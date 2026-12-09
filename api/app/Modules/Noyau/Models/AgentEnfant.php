<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $agent_id
 * @property string $nom_complet
 * @property CarbonImmutable|null $date_naissance
 */
class AgentEnfant extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.agent_enfant';

    protected $guarded = ['id', 'version'];

    protected $casts = ['date_naissance' => 'immutable_date'];
}
