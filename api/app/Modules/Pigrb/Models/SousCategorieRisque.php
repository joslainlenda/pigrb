<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $categorie_id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property bool $actif
 * @property-read CategorieRisque $categorie
 */
class SousCategorieRisque extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.sous_categorie_risque';

    protected $guarded = ['id', 'version'];

    protected $casts = ['actif' => 'boolean'];

    /** @return BelongsTo<CategorieRisque, $this> */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieRisque::class, 'categorie_id');
    }
}
