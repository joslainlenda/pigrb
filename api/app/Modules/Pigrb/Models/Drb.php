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
 * Déclaration sur les risques budgétaires d'un exercice (étape 5h).
 *
 * @property int $id
 * @property string $uuid
 * @property string $reference
 * @property int $exercice
 * @property string $intitule
 * @property string|null $synthese
 * @property string $statut
 * @property string|null $motif
 * @property array<string, mixed>|null $contenu
 * @property int $numero_production
 * @property bool $a_produire
 * @property CarbonImmutable|null $produite_le
 * @property int|null $produite_par
 * @property CarbonImmutable|null $soumise_le
 * @property int|null $soumise_par
 * @property CarbonImmutable|null $decidee_le
 * @property int|null $decidee_par
 * @property CarbonImmutable|null $diffusee_le
 * @property int|null $diffusee_par
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read CompteUtilisateur|null $auteur
 * @property-read CompteUtilisateur|null $producteur
 * @property-read CompteUtilisateur|null $decideur
 * @property-read CompteUtilisateur|null $diffuseur
 * @property-read Collection<int, DrbRisque> $risques
 * @property-read Collection<int, DrbHistorique> $historique
 */
class Drb extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['BROUILLON', 'SOUMISE', 'VALIDEE', 'REJETEE', 'DIFFUSEE'];

    protected $table = 'pigrb.drb';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
        'produite_le' => 'immutable_datetime',
        'soumise_le' => 'immutable_datetime',
        'decidee_le' => 'immutable_datetime',
        'diffusee_le' => 'immutable_datetime',
        'contenu' => 'array',
        'a_produire' => 'boolean',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function producteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'produite_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'decidee_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function diffuseur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'diffusee_par');
    }

    /** @return HasMany<DrbRisque, $this> */
    public function risques(): HasMany
    {
        return $this->hasMany(DrbRisque::class, 'drb_id');
    }

    /** @return HasMany<DrbHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(DrbHistorique::class, 'drb_id')->orderByDesc('id');
    }
}
