<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle de transmission (étape 5f) : coefficients reliant des variables économiques et règle
 * d'agrégation des effets. Un modèle archivé n'est plus proposé pour une nouvelle simulation.
 *
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $libelle
 * @property string|null $description
 * @property string $agregation
 * @property string $statut
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int|null $modifie_par
 * @property int $version
 * @property-read Collection<int, Coefficient> $coefficients
 * @property-read CompteUtilisateur|null $auteur
 * @property-read CompteUtilisateur|null $modificateur
 */
class ModeleSimulation extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['ACTIF', 'ARCHIVE'];

    protected $table = 'pigrb.modele_simulation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return HasMany<Coefficient, $this> */
    public function coefficients(): HasMany
    {
        return $this->hasMany(Coefficient::class, 'modele_id')->orderBy('id');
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
