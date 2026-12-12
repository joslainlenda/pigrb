<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Coefficient de transmission d'une variable source vers une variable cible (étape 5f).
 *
 * @property int $id
 * @property string $uuid
 * @property int $modele_id
 * @property int $variable_source_id
 * @property int $variable_cible_id
 * @property string $type
 * @property string $valeur
 * @property int $retard
 * @property string|null $justification
 * @property string|null $source
 * @property string $statut
 * @property CarbonImmutable $cree_le
 * @property int $version
 * @property-read VariableEconomique $variableSource
 * @property-read VariableEconomique $variableCible
 */
class Coefficient extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['PROVISOIRE', 'VALIDE'];

    protected $table = 'pigrb.coefficient';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'retard' => 'integer',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<VariableEconomique, $this> */
    public function variableSource(): BelongsTo
    {
        return $this->belongsTo(VariableEconomique::class, 'variable_source_id');
    }

    /** @return BelongsTo<VariableEconomique, $this> */
    public function variableCible(): BelongsTo
    {
        return $this->belongsTo(VariableEconomique::class, 'variable_cible_id');
    }
}
