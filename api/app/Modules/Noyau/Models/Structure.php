<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\TypeStructure;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $uuid
 * @property TypeStructure $type
 * @property string $code
 * @property string $libelle
 * @property int|null $parent_id
 * @property CarbonImmutable $valide_du
 * @property CarbonImmutable|null $valide_au
 * @property int $version
 */
class Structure extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.structure';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'type' => TypeStructure::class,
        'valide_du' => 'immutable_date',
        'valide_au' => 'immutable_date',
    ];

    public function estActive(): bool
    {
        return $this->valide_au === null || $this->valide_au->toDateString() >= now('Africa/Kinshasa')->toDateString();
    }

    /** @return BelongsTo<Structure, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Structure::class, 'parent_id');
    }

    /** @return HasMany<Structure, $this> */
    public function enfants(): HasMany
    {
        return $this->hasMany(Structure::class, 'parent_id');
    }
}
