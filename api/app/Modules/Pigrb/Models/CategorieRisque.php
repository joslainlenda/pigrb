<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $famille_id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property bool $actif
 * @property-read FamilleRisque $famille
 * @property-read Collection<int, SousCategorieRisque> $sousCategories
 */
class CategorieRisque extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.categorie_risque';

    protected $guarded = ['id', 'version'];

    protected $casts = ['actif' => 'boolean'];

    /** @return BelongsTo<FamilleRisque, $this> */
    public function famille(): BelongsTo
    {
        return $this->belongsTo(FamilleRisque::class, 'famille_id');
    }

    /** @return HasMany<SousCategorieRisque, $this> */
    public function sousCategories(): HasMany
    {
        return $this->hasMany(SousCategorieRisque::class, 'categorie_id');
    }
}
