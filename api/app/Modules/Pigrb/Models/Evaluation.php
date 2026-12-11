<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Enums\StatutEvaluation;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Évaluation versionnée d'un risque du registre : brute, résiduelle, pertes. Les colonnes
 * calculées viennent toutes du service Evaluation\CalculRisque ; « calculs » en garde la trace
 * (valeur, statut, raison, formule).
 *
 * @property int $id
 * @property string $uuid
 * @property int $fiche_id
 * @property int $numero
 * @property string $type
 * @property string $periode
 * @property CarbonImmutable $date_evaluation
 * @property string|null $evenement_declencheur
 * @property int $methode_id
 * @property float|null $probabilite
 * @property string|null $methode_estimation
 * @property string|null $source_probabilite
 * @property string|null $niveau_confiance
 * @property string|null $justification
 * @property string|null $commentaire
 * @property string|null $evenement_attendu
 * @property string|null $periode_historique
 * @property string|null $justification_perte
 * @property string|null $limites_calcul
 * @property string|null $commentaire_residuel
 * @property int|null $niveau_probabilite
 * @property int|null $niveau_impact
 * @property int|null $score
 * @property string|null $classe
 * @property bool $alerte_exceptionnelle
 * @property float|null $perte_potentielle
 * @property float|null $perte_attendue
 * @property float|null $probabilite_residuelle
 * @property string|null $justification_probabilite_residuelle
 * @property float|null $montant_residuel
 * @property string|null $justification_impact_residuel
 * @property float|null $impact_pib_residuel
 * @property int|null $niveau_probabilite_residuel
 * @property int|null $niveau_impact_residuel
 * @property int|null $score_residuel
 * @property string|null $classe_residuelle
 * @property float|null $perte_attendue_residuelle
 * @property float|null $variation_criticite
 * @property string $unite_montant
 * @property array<string, mixed> $calculs
 * @property StatutEvaluation $statut
 * @property int|null $validee_par
 * @property CarbonImmutable|null $validee_le
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read FicheRisque $fiche
 * @property-read MethodeEvaluation $methode
 * @property-read CompteUtilisateur|null $auteur
 * @property-read CompteUtilisateur|null $validateur
 * @property-read Collection<int, EvaluationImpact> $impacts
 * @property-read Collection<int, EvaluationMesure> $mesures
 * @property-read Collection<int, FicheSource> $sources
 * @property-read Collection<int, EvaluationHistorique> $historique
 */
class Evaluation extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.evaluation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_evaluation' => 'immutable_date',
        'probabilite' => 'float',
        'perte_potentielle' => 'float',
        'perte_attendue' => 'float',
        'probabilite_residuelle' => 'float',
        'montant_residuel' => 'float',
        'impact_pib_residuel' => 'float',
        'perte_attendue_residuelle' => 'float',
        'variation_criticite' => 'float',
        'alerte_exceptionnelle' => 'boolean',
        'calculs' => 'array',
        'statut' => StatutEvaluation::class,
        'validee_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<FicheRisque, $this> */
    public function fiche(): BelongsTo
    {
        return $this->belongsTo(FicheRisque::class, 'fiche_id');
    }

    /** @return BelongsTo<MethodeEvaluation, $this> */
    public function methode(): BelongsTo
    {
        return $this->belongsTo(MethodeEvaluation::class, 'methode_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function validateur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'validee_par');
    }

    /** @return HasMany<EvaluationImpact, $this> */
    public function impacts(): HasMany
    {
        return $this->hasMany(EvaluationImpact::class, 'evaluation_id')->orderBy('ordre');
    }

    /** @return HasMany<EvaluationMesure, $this> */
    public function mesures(): HasMany
    {
        return $this->hasMany(EvaluationMesure::class, 'evaluation_id')->orderBy('ordre');
    }

    /** @return BelongsToMany<FicheSource, $this> */
    public function sources(): BelongsToMany
    {
        return $this->belongsToMany(FicheSource::class, 'pigrb.evaluation_source', 'evaluation_id', 'fiche_source_id');
    }

    /** @return HasMany<EvaluationHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(EvaluationHistorique::class, 'evaluation_id');
    }
}
