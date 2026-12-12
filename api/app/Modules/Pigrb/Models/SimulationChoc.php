<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Choc d'une simulation : variable, mode (absolu ou relatif), valeur, profil et années.
 *
 * @property int $id
 * @property string $uuid
 * @property int $simulation_id
 * @property int $variable_id
 * @property string $mode
 * @property string $valeur
 * @property string $profil
 * @property int $annee_debut
 * @property int|null $annee_fin
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property-read VariableEconomique $variable
 */
class SimulationChoc extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.simulation_choc';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'annee_debut' => 'integer',
        'annee_fin' => 'integer',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<VariableEconomique, $this> */
    public function variable(): BelongsTo
    {
        return $this->belongsTo(VariableEconomique::class, 'variable_id');
    }
}
