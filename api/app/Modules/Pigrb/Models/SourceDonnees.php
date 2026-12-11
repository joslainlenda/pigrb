<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Source de données économiques (institution productrice), étape 5e.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string $type
 * @property string|null $url
 * @property bool $actif
 * @property int $ordre
 * @property CarbonImmutable $cree_le
 * @property int $version
 */
class SourceDonnees extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.source_donnees';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'actif' => 'boolean',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];
}
