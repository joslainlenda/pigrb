<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;

/**
 * Nature du risque sur un des trois axes : ORIGINE, MODE ou CARACTERE.
 *
 * @property int $id
 * @property string $axe
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property bool $actif
 */
class NatureRisque extends Model
{
    use AvecColonnesAudit;

    public const AXES = ['ORIGINE', 'MODE', 'CARACTERE'];

    protected $table = 'pigrb.nature_risque';

    protected $guarded = ['id', 'version'];

    protected $casts = ['actif' => 'boolean'];
}
