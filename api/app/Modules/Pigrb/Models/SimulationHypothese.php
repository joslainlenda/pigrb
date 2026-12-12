<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hypothèse d'une simulation : valeur de référence saisie pour une variable et une année, qui
 * prime sur la donnée retenue (ou la remplace quand il n'y en a pas, par exemple une projection).
 *
 * @property int $id
 * @property string $uuid
 * @property int $simulation_id
 * @property int $variable_id
 * @property int $annee
 * @property string $valeur
 * @property string|null $justification
 * @property CarbonImmutable $cree_le
 * @property-read VariableEconomique $variable
 */
class SimulationHypothese extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.simulation_hypothese';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'annee' => 'integer',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<VariableEconomique, $this> */
    public function variable(): BelongsTo
    {
        return $this->belongsTo(VariableEconomique::class, 'variable_id');
    }
}
