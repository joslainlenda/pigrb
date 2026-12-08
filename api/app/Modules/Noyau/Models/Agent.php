<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\StatutAgent;
use App\Modules\Noyau\Enums\StatutCompte;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
 * @property-read AgentAffectation|null $affectationEnCours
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
    ];

    public function nomComplet(): string
    {
        return trim("{$this->nom} {$this->postnom} {$this->prenom}");
    }

    public function codeGrade(): ?string
    {
        return $this->grade_id === null ? null : (ValeurReferentiel::codes('grade')[$this->grade_id] ?? null);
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
