<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Critère de sélection des risques pour la DRB (étape 5h) : un type fixe, un paramètre réglable.
 *
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $type
 * @property string $libelle
 * @property string|null $description
 * @property string|null $classe_code
 * @property float|null $seuil
 * @property bool $actif
 * @property int $ordre
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 */
class CritereDrb extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.critere_drb';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
        'seuil' => 'float',
        'actif' => 'boolean',
    ];
}
