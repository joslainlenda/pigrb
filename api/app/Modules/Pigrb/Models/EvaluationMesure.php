<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mesure d'atténuation prise en compte par une évaluation. Coûts en milliards de CDF.
 * Rattachée à l'évaluation (figée avec elle une fois validée) ; le suivi d'exécution au niveau
 * du risque relève de l'étape 5c.
 *
 * @property int $id
 * @property int $evaluation_id
 * @property int $ordre
 * @property int|null $mesure_id
 * @property string $intitule
 * @property string|null $objectif
 * @property string $description
 * @property string|null $responsable
 * @property string|null $institution
 * @property float|null $cout_estime
 * @property float|null $cout_reel
 * @property string $statut
 * @property CarbonImmutable|null $date_debut
 * @property CarbonImmutable|null $date_fin_prevue
 * @property string|null $resultat
 * @property string|null $indicateur
 * @property-read MesureAttenuation|null $mesure
 */
class EvaluationMesure extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.evaluation_mesure';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cout_estime' => 'float',
        'cout_reel' => 'float',
        'date_debut' => 'immutable_date',
        'date_fin_prevue' => 'immutable_date',
    ];

    /** @return BelongsTo<MesureAttenuation, $this> */
    public function mesure(): BelongsTo
    {
        return $this->belongsTo(MesureAttenuation::class, 'mesure_id');
    }
}
