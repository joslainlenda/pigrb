<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Arbitrage : observation retenue pour une variable et une période, avec sa justification
 * (étape 5e). cree_par / modifie_par : l'analyste qui a arbitré.
 *
 * @property int $id
 * @property string $uuid
 * @property int $variable_id
 * @property string $periode
 * @property int $observation_id
 * @property string $justification
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int|null $modifie_par
 * @property int $version
 * @property-read Observation $observation
 * @property-read CompteUtilisateur|null $auteur
 * @property-read CompteUtilisateur|null $modificateur
 */
class DonneeRetenue extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.donnee_retenue';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Observation, $this> */
    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class, 'observation_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function modificateur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'modifie_par');
    }
}
