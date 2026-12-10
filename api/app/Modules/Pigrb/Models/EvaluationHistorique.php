<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une étape de la vie d'une évaluation : création, modification (avec les anciennes et nouvelles
 * valeurs), transition du circuit.
 *
 * @property int $id
 * @property int $evaluation_id
 * @property string $action
 * @property string|null $statut_avant
 * @property string $statut_apres
 * @property string|null $commentaire
 * @property array<string, array{avant: mixed, apres: mixed}>|null $modifications
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read CompteUtilisateur|null $acteur
 */
class EvaluationHistorique extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.evaluation_historique';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'modifications' => 'array',
        'cree_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function acteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }
}
