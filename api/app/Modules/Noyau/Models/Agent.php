<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fiche agent simplifiée.
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $matricule
 * @property string $matricule_statut
 * @property string $nom
 * @property string $postnom
 * @property string $prenom
 * @property string $sexe
 * @property CarbonImmutable|null $date_naissance
 * @property string|null $ville_naissance
 * @property string|null $pays_naissance
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $adresse
 * @property int|null $grade_id
 * @property StatutAgent $statut
 * @property CarbonImmutable|null $statut_date
 * @property int $version
 * @property CarbonImmutable|null $date_arrete_admission
 * @property int|null $grade_engagement_id
 * @property string|null $reference_arrete_admission
 * @property string|null $reference_avancement_grade
 * @property int|null $niveau_etudes_id
 * @property string|null $domaine_etudes
 * @property string|null $formation_complementaire
 * @property bool $besoin_formation
 * @property string|null $domaine_formation_souhaite
 * @property int|null $position_administrative_id
 * @property int|null $etat_civil_id
 * @property string|null $nom_conjoint
 * @property string|null $contact_famille
 * @property int $nombre_enfants
 * @property int|null $photo_document_id
 * @property-read AgentAffectation|null $affectationEnCours
 * @property-read Collection<int, AgentEnfant> $enfants
 * @property-read Collection<int, AgentElementRemuneration> $elementsEnCours
 * @property-read Collection<int, AgentCompteBancaire> $comptesBancaires
 * @property-read Document|null $photo
 * @property-read CompteUtilisateur|null $compte
 */
class Agent extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.agent';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'statut' => StatutAgent::class,
        'date_naissance' => 'immutable_date',
        'statut_date' => 'immutable_date',
        'date_arrete_admission' => 'immutable_date',
        'besoin_formation' => 'boolean',
        'nombre_enfants' => 'integer',
    ];

    public function nomComplet(): string
    {
        return trim("{$this->nom} {$this->postnom} {$this->prenom}");
    }

    public function codeGrade(): ?string
    {
        return self::code('grade', $this->grade_id);
    }

    /** Code d'une valeur de référentiel à partir de son id (nul si absent). */
    public static function code(string $table, ?int $id): ?string
    {
        return $id === null ? null : (ValeurReferentiel::codes($table)[$id] ?? null);
    }

    /** Id d'une valeur de référentiel à partir de son code (nul si absent ou inconnu). */
    public static function idDe(string $table, mixed $code): ?int
    {
        if (! is_string($code) || $code === '') {
            return null;
        }
        $id = array_search($code, ValeurReferentiel::codes($table), true);

        return is_int($id) ? $id : null;
    }

    /** @return HasMany<AgentEnfant, $this> */
    public function enfants(): HasMany
    {
        return $this->hasMany(AgentEnfant::class, 'agent_id')->orderBy('date_naissance')->orderBy('id');
    }

    /** @return HasMany<AgentElementRemuneration, $this> */
    public function elementsEnCours(): HasMany
    {
        return $this->hasMany(AgentElementRemuneration::class, 'agent_id')->whereNull('date_fin');
    }

    /**
     * Comptes ouverts, le principal d'abord.
     *
     * @return HasMany<AgentCompteBancaire, $this>
     */
    public function comptesBancaires(): HasMany
    {
        return $this->hasMany(AgentCompteBancaire::class, 'agent_id')->whereNull('date_fin')
            ->orderByDesc('principal')->orderBy('id');
    }

    /** @return HasMany<AgentTransfert, $this> */
    public function transferts(): HasMany
    {
        return $this->hasMany(AgentTransfert::class, 'agent_id')->orderByDesc('date_arrete')->orderByDesc('id');
    }

    /** @return BelongsTo<Document, $this> */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'photo_document_id');
    }

    /** @return HasMany<AgentAffectation, $this> */
    public function affectations(): HasMany
    {
        return $this->hasMany(AgentAffectation::class, 'agent_id');
    }

    /** @return HasOne<AgentAffectation, $this> */
    public function affectationEnCours(): HasOne
    {
        return $this->hasOne(AgentAffectation::class, 'agent_id')->whereNull('date_fin');
    }

    /**
     * Compte non révoqué de l'agent (il n'en a qu'un au plus).
     *
     * @return HasOne<CompteUtilisateur, $this>
     */
    public function compte(): HasOne
    {
        return $this->hasOne(CompteUtilisateur::class, 'agent_id')->where('statut', '<>', StatutCompte::Revoque->value);
    }

    /**
     * Agents dont l'affectation en cours relève d'une des structures données.
     *
     * @param  Builder<Agent>  $requete
     * @param  list<int>  $structures
     */
    public function scopeDansStructures(Builder $requete, array $structures): void
    {
        $requete->whereHas('affectationEnCours', fn (Builder $q) => $q->whereIn('structure_id', $structures));
    }
}
