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
 * @property int $id
 * @property string $uuid
 * @property int $regle_id
 * @property string $cle
 * @property int $fiche_id
 * @property int|null $evaluation_id
 * @property int|null $mesure_id
 * @property string $niveau
 * @property string $titre
 * @property string $message
 * @property float|null $valeur_observee
 * @property float|null $valeur_seuil
 * @property string|null $unite
 * @property string $statut
 * @property CarbonImmutable $detectee_le
 * @property int|null $prise_en_charge_par
 * @property CarbonImmutable|null $prise_en_charge_le
 * @property int|null $cloturee_par
 * @property CarbonImmutable|null $cloturee_le
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property int $version
 * @property-read RegleAlerte $regle
 * @property-read FicheRisque $fiche
 * @property-read Evaluation|null $evaluation
 * @property-read MesureAttenuation|null $mesure
 * @property-read CompteUtilisateur|null $preneur
 * @property-read CompteUtilisateur|null $clotureur
 * @property-read Collection<int, AlerteHistorique> $historique
 */
class Alerte extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['NOUVELLE', 'PRISE_EN_CHARGE', 'RESOLUE', 'IGNOREE', 'LEVEE'];

    /** Statuts d'une alerte encore à traiter. */
    public const OUVERTES = ['NOUVELLE', 'PRISE_EN_CHARGE'];

    public const NIVEAUX = ['INFORMATION', 'ATTENTION', 'CRITIQUE'];

    protected $table = 'pigrb.alerte';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'valeur_observee' => 'float',
        'valeur_seuil' => 'float',
        'detectee_le' => 'immutable_datetime',
        'prise_en_charge_le' => 'immutable_datetime',
        'cloturee_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<RegleAlerte, $this> */
    public function regle(): BelongsTo
    {
        return $this->belongsTo(RegleAlerte::class, 'regle_id');
    }

    /** @return BelongsTo<FicheRisque, $this> */
    public function fiche(): BelongsTo
    {
        return $this->belongsTo(FicheRisque::class, 'fiche_id');
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class, 'evaluation_id');
    }

    /** @return BelongsTo<MesureAttenuation, $this> */
    public function mesure(): BelongsTo
    {
        return $this->belongsTo(MesureAttenuation::class, 'mesure_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function preneur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'prise_en_charge_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function clotureur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cloturee_par');
    }

    /** @return HasMany<AlerteHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(AlerteHistorique::class, 'alerte_id')->orderByDesc('id');
    }
}
