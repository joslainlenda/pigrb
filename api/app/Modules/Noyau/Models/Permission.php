<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $code
 * @property int $module_id
 * @property string $libelle
 * @property bool $sensible
 * @property bool $limitee_au_perimetre
 * @property-read Module $module
 */
class Permission extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.permission';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'sensible' => 'boolean',
        'limitee_au_perimetre' => 'boolean',
    ];

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }
}
