<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Famille de risques (R1 à R7).
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property bool $actif
 * @property-read Collection<int, CategorieRisque> $categories
 */
class FamilleRisque extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.famille_risque';

    protected $guarded = ['id', 'version'];

    protected $casts = ['actif' => 'boolean'];

    /** @return HasMany<CategorieRisque, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(CategorieRisque::class, 'famille_id');
    }
}
