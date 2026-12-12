<?php

namespace App\Modules\Pigrb\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Résultat d'une version de simulation pour une variable et une année (ajout seul).
 *
 * @property int $id
 * @property int $version_id
 * @property int $variable_id
 * @property int $annee
 * @property string|null $valeur_reference
 * @property string|null $valeur_simulee
 * @property string|null $ecart
 * @property string|null $ecart_pourcent
 * @property string $statut
 * @property string|null $raison
 * @property list<array{source: string, type: string, retard: int, effet: float}> $contributions
 * @property-read VariableEconomique $variable
 */
class SimulationResultat extends Model
{
    public $timestamps = false;

    protected $table = 'pigrb.simulation_resultat';

    protected $guarded = ['id'];

    protected $casts = [
        'annee' => 'integer',
        'contributions' => 'array',
    ];

    /** @return BelongsTo<VariableEconomique, $this> */
    public function variable(): BelongsTo
    {
        return $this->belongsTo(VariableEconomique::class, 'variable_id');
    }
}
