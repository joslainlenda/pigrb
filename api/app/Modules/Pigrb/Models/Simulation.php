<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Simulation ou test de résistance (étape 5f) : chocs appliqués à des valeurs de référence au
 * travers d'un modèle, BROUILLON → SOUMISE → VALIDEE | REJETEE, REJETEE → BROUILLON. Chaque
 * exécution fige une version ; la validation porte sur la dernière version exécutée.
 *
 * @property int $id
 * @property string $uuid
 * @property string $reference
 * @property string $intitule
 * @property string|null $description
 * @property string $type
 * @property int $modele_id
 * @property int $annee_debut
 * @property int $annee_fin
 * @property string $statut
 * @property bool $a_executer
 * @property CarbonImmutable|null $soumise_le
 * @property int|null $decide_par
 * @property CarbonImmutable|null $decide_le
 * @property string|null $motif
 * @property int|null $version_validee_id
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read ModeleSimulation $modele
 * @property-read CompteUtilisateur|null $auteur
 * @property-read CompteUtilisateur|null $decideur
 * @property-read Collection<int, SimulationChoc> $chocs
 * @property-read Collection<int, SimulationHypothese> $hypotheses
 * @property-read Collection<int, SimulationVersion> $versions
 * @property-read Collection<int, SimulationHistorique> $historique
 * @property-read Collection<int, FicheRisque> $risques
 * @property-read SimulationVersion|null $versionValidee
 */
class Simulation extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['BROUILLON', 'SOUMISE', 'VALIDEE', 'REJETEE'];

    public const TYPES = ['SCENARIO' => 'Scénario', 'TEST_RESISTANCE' => 'Test de résistance'];

    protected $table = 'pigrb.simulation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'annee_debut' => 'integer',
        'annee_fin' => 'integer',
        'a_executer' => 'boolean',
        'soumise_le' => 'immutable_datetime',
        'decide_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<ModeleSimulation, $this> */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleSimulation::class, 'modele_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'decide_par');
    }

    /** @return HasMany<SimulationChoc, $this> */
    public function chocs(): HasMany
    {
        return $this->hasMany(SimulationChoc::class, 'simulation_id')->orderBy('id');
    }

    /** @return HasMany<SimulationHypothese, $this> */
    public function hypotheses(): HasMany
    {
        return $this->hasMany(SimulationHypothese::class, 'simulation_id')->orderBy('variable_id')->orderBy('annee');
    }

    /** @return HasMany<SimulationVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(SimulationVersion::class, 'simulation_id')->orderByDesc('numero');
    }

    /** @return HasMany<SimulationHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(SimulationHistorique::class, 'simulation_id')->orderByDesc('id');
    }

    /** @return BelongsToMany<FicheRisque, $this> */
    public function risques(): BelongsToMany
    {
        return $this->belongsToMany(FicheRisque::class, 'pigrb.simulation_risque', 'simulation_id', 'fiche_id')->orderBy('reference');
    }

    /** @return BelongsTo<SimulationVersion, $this> */
    public function versionValidee(): BelongsTo
    {
        return $this->belongsTo(SimulationVersion::class, 'version_validee_id');
    }
}
