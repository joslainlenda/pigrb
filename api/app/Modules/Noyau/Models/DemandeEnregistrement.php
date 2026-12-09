<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\StatutDemande;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Demande publique d'enregistrement. Elle ne crée jamais d'agent ni de compte par elle-même :
 * seule une décision d'acceptation le fait.
 *
 * @property int $id
 * @property string $uuid
 * @property string $numero_suivi
 * @property StatutDemande $statut
 * @property array<string, mixed> $donnees
 * @property string $nom
 * @property string $postnom
 * @property string $prenom
 * @property CarbonImmutable $date_naissance
 * @property string|null $matricule
 * @property string $telephone
 * @property string $email
 * @property int $bureau_id
 * @property string $cle_idempotence
 * @property CarbonImmutable $soumise_le
 * @property string|null $jeton_complement
 * @property CarbonImmutable|null $jeton_complement_expire_le
 * @property string|null $motif_decision
 * @property string|null $decision
 * @property int|null $agent_id
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $traitee_le
 * @property CarbonImmutable $cree_le
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read Structure $bureau
 * @property-read DemandePiece|null $photo
 * @property-read Agent|null $agent
 * @property-read CompteUtilisateur|null $traiteePar
 */
class DemandeEnregistrement extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.demande_enregistrement';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'statut' => StatutDemande::class,
        'donnees' => 'array',
        'date_naissance' => 'immutable_date',
        'soumise_le' => 'immutable_datetime',
        'jeton_complement_expire_le' => 'immutable_datetime',
        'traitee_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    public function nomComplet(): string
    {
        return trim("{$this->nom} {$this->postnom} {$this->prenom}");
    }

    /** @return BelongsTo<Structure, $this> */
    public function bureau(): BelongsTo
    {
        return $this->belongsTo(Structure::class, 'bureau_id');
    }

    /**
     * Dernière photo déposée (une demande complétée peut en recevoir une nouvelle).
     *
     * @return HasOne<DemandePiece, $this>
     */
    public function photo(): HasOne
    {
        return $this->hasOne(DemandePiece::class, 'demande_id')->where('nature', 'PHOTO')->latestOfMany();
    }

    /** @return HasMany<DemandePiece, $this> */
    public function pieces(): HasMany
    {
        return $this->hasMany(DemandePiece::class, 'demande_id');
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'traitee_par');
    }

    /** @return HasMany<DemandeHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(DemandeHistorique::class, 'demande_id');
    }
}
