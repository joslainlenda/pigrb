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
 * Passif éventuel de l'État (étape 5g) : engagement dont la charge dépend d'un événement futur.
 * Montants en milliards de CDF ; le montant appelé ne change que par l'action « appeler ».
 *
 * @property int $id
 * @property string $uuid
 * @property string $reference
 * @property string $intitule
 * @property string $nature
 * @property string $description
 * @property string $beneficiaire
 * @property string|null $institution
 * @property string|null $fondement
 * @property CarbonImmutable|null $date_octroi
 * @property CarbonImmutable|null $date_echeance
 * @property float $montant_maximal
 * @property float $montant_appele
 * @property string $unite_montant
 * @property float|null $probabilite_appel
 * @property string|null $justification_probabilite
 * @property string|null $source
 * @property string|null $periode_reference
 * @property int|null $fiche_id
 * @property string $statut
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int|null $modifie_par
 * @property int $version
 * @property-read FicheRisque|null $fiche
 * @property-read CompteUtilisateur|null $auteur
 * @property-read Collection<int, PassifHistorique> $historique
 */
class PassifEventuel extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['ACTIF', 'APPELE', 'ETEINT'];

    protected $table = 'pigrb.passif_eventuel';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
        'date_octroi' => 'immutable_date',
        'date_echeance' => 'immutable_date',
        'montant_maximal' => 'float',
        'montant_appele' => 'float',
        'probabilite_appel' => 'float',
    ];

    /** @return BelongsTo<FicheRisque, $this> */
    public function fiche(): BelongsTo
    {
        return $this->belongsTo(FicheRisque::class, 'fiche_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return HasMany<PassifHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(PassifHistorique::class, 'passif_id')->orderByDesc('id');
    }
}
