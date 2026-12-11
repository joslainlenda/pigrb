<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $type
 * @property string $libelle
 * @property string|null $description
 * @property string|null $classe_code
 * @property float|null $seuil
 * @property int|null $delai_jours
 * @property string $niveau
 * @property bool $actif
 * @property int $ordre
 * @property CarbonImmutable $cree_le
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 */
class RegleAlerte extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.regle_alerte';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'seuil' => 'float',
        'delai_jours' => 'integer',
        'actif' => 'boolean',
        'ordre' => 'integer',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];
}
