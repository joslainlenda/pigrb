<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Variable du catalogue des données économiques (étape 5e).
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string $unite
 * @property string $domaine
 * @property string|null $description
 * @property bool $actif
 * @property int $ordre
 * @property CarbonImmutable $cree_le
 * @property int $version
 */
class VariableEconomique extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.variable_economique';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'actif' => 'boolean',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];
}
