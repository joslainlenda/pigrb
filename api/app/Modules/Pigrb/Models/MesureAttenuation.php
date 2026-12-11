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
 * Mesure d'atténuation d'un risque (étape 5c). Coûts en milliards de CDF ; le coût exécuté et
 * l'avancement sont les valeurs du dernier point de suivi.
 *
 * @property int $id
 * @property string $uuid
 * @property int $fiche_id
 * @property int $numero
 * @property string $intitule
 * @property string|null $objectif
 * @property string $description
 * @property string|null $responsable
 * @property string|null $institution
 * @property CarbonImmutable|null $date_debut
 * @property CarbonImmutable|null $date_fin_prevue
 * @property CarbonImmutable|null $date_fin_reelle
 * @property float|null $cout_estime
 * @property float|null $cout_execute
 * @property string $unite_montant
 * @property string|null $periode_cout
 * @property string|null $source_cout
 * @property string|null $indicateur
 * @property float|null $avancement
 * @property string $statut
 * @property string|null $resultats
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read FicheRisque $fiche
 * @property-read CompteUtilisateur|null $auteur
 * @property-read Collection<int, MesureSuivi> $suivis
 * @property-read Collection<int, MesureJustificatif> $justificatifs
 */
class MesureAttenuation extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['PLANIFIEE', 'EN_COURS', 'REALISEE', 'SUSPENDUE', 'ABANDONNEE'];

    protected $table = 'pigrb.mesure_attenuation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'date_debut' => 'immutable_date',
        'date_fin_prevue' => 'immutable_date',
        'date_fin_reelle' => 'immutable_date',
        'cout_estime' => 'float',
        'cout_execute' => 'float',
        'avancement' => 'float',
    ];

    /** Référence lisible : référence de la fiche suivie du rang, par exemple RB-2026-0007-M02. */
    public function reference(): string
    {
        return $this->fiche->reference.'-M'.str_pad((string) $this->numero, 2, '0', STR_PAD_LEFT);
    }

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

    /** @return HasMany<MesureSuivi, $this> */
    public function suivis(): HasMany
    {
        return $this->hasMany(MesureSuivi::class, 'mesure_id');
    }

    /** @return HasMany<MesureJustificatif, $this> */
    public function justificatifs(): HasMany
    {
        return $this->hasMany(MesureJustificatif::class, 'mesure_id');
    }
}
