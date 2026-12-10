<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;

/**
 * Impact budgétaire d'une évaluation. Montant et PIB en milliards de CDF ; impact en % du PIB
 * et niveau calculés par Evaluation\CalculRisque.
 *
 * @property int $id
 * @property int $evaluation_id
 * @property int $ordre
 * @property string $nature
 * @property string|null $secteur
 * @property string|null $variable
 * @property float|null $montant
 * @property float|null $pib
 * @property string|null $periode_pib
 * @property float|null $impact_pib
 * @property int|null $niveau
 * @property string $sens
 * @property string|null $delai
 * @property string|null $transmission
 * @property string|null $hypotheses
 */
class EvaluationImpact extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.evaluation_impact';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'montant' => 'float',
        'pib' => 'float',
        'impact_pib' => 'float',
    ];
}
