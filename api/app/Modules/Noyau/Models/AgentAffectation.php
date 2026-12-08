<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agent_id
 * @property int $structure_id
 * @property string|null $reference_commission
 * @property CarbonImmutable|null $date_commission
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property-read Structure $structure
 */
class AgentAffectation extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.agent_affectation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_commission' => 'immutable_date',
        'date_debut' => 'immutable_date',
        'date_fin' => 'immutable_date',
    ];

    /** @return BelongsTo<Structure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(Structure::class, 'structure_id');
    }
}
