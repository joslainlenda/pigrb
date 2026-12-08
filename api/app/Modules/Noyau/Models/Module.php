<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property bool $actif
 */
class Module extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.module';

    protected $guarded = ['id', 'version'];

    protected $casts = ['actif' => 'boolean'];
}
