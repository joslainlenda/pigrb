<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Version figée d'une simulation, produite par une exécution (ajout seul) : copie des paramètres,
 * résultats et indicateurs.
 *
 * @property int $id
 * @property string $uuid
 * @property int $simulation_id
 * @property int $numero
 * @property array<string, mixed> $parametres
 * @property array<string, mixed> $indicateurs
 * @property int $non_calculables
 * @property CarbonImmutable $executee_le
 * @property int|null $executee_par
 * @property-read Collection<int, SimulationResultat> $resultats
 * @property-read CompteUtilisateur|null $executant
 */
class SimulationVersion extends Model
{
    public $timestamps = false;

    protected $table = 'pigrb.simulation_version';

    protected $guarded = ['id'];

    protected $casts = [
        'numero' => 'integer',
        'parametres' => 'array',
        'indicateurs' => 'array',
        'non_calculables' => 'integer',
        'executee_le' => 'immutable_datetime',
    ];

    /** @return HasMany<SimulationResultat, $this> */
    public function resultats(): HasMany
    {
        return $this->hasMany(SimulationResultat::class, 'version_id')->orderBy('id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function executant(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'executee_par');
    }
}
