<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un rôle attribué à un compte, sur un périmètre (structure) et pour une période.
 *
 * @property int $id
 * @property string $uuid
 * @property int $compte_id
 * @property int $role_id
 * @property int $structure_id
 * @property bool $inclut_sous_structures
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property string|null $motif
 * @property string|null $motif_fin
 * @property int|null $attribue_par
 * @property-read Role $role
 * @property-read Structure $structure
 * @property-read CompteUtilisateur $compte
 * @property-read CompteUtilisateur|null $attribuePar
 */
class AttributionRole extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.attribution_role';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'inclut_sous_structures' => 'boolean',
        'date_debut' => 'immutable_date',
        'date_fin' => 'immutable_date',
    ];

    /**
     * Attributions en vigueur à une date (AAAA-MM-JJ).
     *
     * @param  Builder<AttributionRole>  $requete
     */
    public function scopeEnVigueur(Builder $requete, string $date): void
    {
        $requete->where('date_debut', '<=', $date)
            ->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date));
    }

    /**
     * Attributions non terminées à une date : en vigueur ou à venir.
     *
     * @param  Builder<AttributionRole>  $requete
     */
    public function scopeNonTerminees(Builder $requete, string $date): void
    {
        $requete->where(fn (Builder $q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $date));
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return BelongsTo<Structure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(Structure::class, 'structure_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'compte_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function attribuePar(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'attribue_par');
    }
}
