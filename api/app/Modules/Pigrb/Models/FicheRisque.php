<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\Agent;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Structure;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Enums\StatutRisque;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fiche du registre des risques budgétaires (RRB). Un risque n'est jamais supprimé du
 * registre : il est clôturé ou rendu inactif.
 *
 * @property int $id
 * @property string $uuid
 * @property string $reference
 * @property string $intitule
 * @property string $description
 * @property CarbonImmutable $date_identification
 * @property int|null $responsable_agent_id
 * @property int $structure_id
 * @property string|null $origine_identification
 * @property int $famille_id
 * @property int $categorie_id
 * @property int|null $sous_categorie_id
 * @property int $nature_origine_id
 * @property int|null $nature_mode_id
 * @property int|null $nature_caractere_id
 * @property int $horizon_temporel
 * @property CarbonImmutable|null $date_debut_exposition
 * @property CarbonImmutable|null $date_fin_exposition
 * @property string|null $periode_reference
 * @property string|null $tendance
 * @property StatutRisque $statut_risque
 * @property StatutCircuit $statut_circuit
 * @property string|null $facteurs_declencheurs
 * @property string|null $canaux_transmission
 * @property int|null $valide_technique_par
 * @property int|null $valide_par
 * @property string|null $id_ancien
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read Structure $structure
 * @property-read Agent|null $responsable
 * @property-read FamilleRisque $famille
 * @property-read CategorieRisque $categorie
 * @property-read SousCategorieRisque|null $sousCategorie
 * @property-read NatureRisque $natureOrigine
 * @property-read NatureRisque|null $natureMode
 * @property-read NatureRisque|null $natureCaractere
 * @property-read CompteUtilisateur|null $auteur
 * @property-read Collection<int, FicheSource> $sources
 * @property-read Collection<int, FicheCommentaire> $commentaires
 * @property-read Collection<int, FicheHistorique> $historique
 * @property-read Collection<int, Evaluation> $evaluations
 */
class FicheRisque extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.fiche_risque';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_identification' => 'immutable_date',
        'date_debut_exposition' => 'immutable_date',
        'date_fin_exposition' => 'immutable_date',
        'statut_risque' => StatutRisque::class,
        'statut_circuit' => StatutCircuit::class,
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Structure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(Structure::class, 'structure_id');
    }

    /** @return BelongsTo<Agent, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'responsable_agent_id');
    }

    /** @return BelongsTo<FamilleRisque, $this> */
    public function famille(): BelongsTo
    {
        return $this->belongsTo(FamilleRisque::class, 'famille_id');
    }

    /** @return BelongsTo<CategorieRisque, $this> */
    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieRisque::class, 'categorie_id');
    }

    /** @return BelongsTo<SousCategorieRisque, $this> */
    public function sousCategorie(): BelongsTo
    {
        return $this->belongsTo(SousCategorieRisque::class, 'sous_categorie_id');
    }

    /** @return BelongsTo<NatureRisque, $this> */
    public function natureOrigine(): BelongsTo
    {
        return $this->belongsTo(NatureRisque::class, 'nature_origine_id');
    }

    /** @return BelongsTo<NatureRisque, $this> */
    public function natureMode(): BelongsTo
    {
        return $this->belongsTo(NatureRisque::class, 'nature_mode_id');
    }

    /** @return BelongsTo<NatureRisque, $this> */
    public function natureCaractere(): BelongsTo
    {
        return $this->belongsTo(NatureRisque::class, 'nature_caractere_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return HasMany<FicheSource, $this> */
    public function sources(): HasMany
    {
        return $this->hasMany(FicheSource::class, 'fiche_id');
    }

    /** @return HasMany<FicheCommentaire, $this> */
    public function commentaires(): HasMany
    {
        return $this->hasMany(FicheCommentaire::class, 'fiche_id');
    }

    /** @return HasMany<MesureAttenuation, $this> */
    public function mesures(): HasMany
    {
        return $this->hasMany(MesureAttenuation::class, 'fiche_id')->orderBy('numero');
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'fiche_id');
    }

    /** @return HasMany<FicheHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(FicheHistorique::class, 'fiche_id');
    }
}
