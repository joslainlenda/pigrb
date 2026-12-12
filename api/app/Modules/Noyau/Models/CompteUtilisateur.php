<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\StatutCompte;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Compte de connexion ; il appartient toujours à un agent.
 *
 * @property int $id
 * @property string $uuid
 * @property int $agent_id
 * @property string $identifiant
 * @property string|null $mot_de_passe
 * @property StatutCompte $statut
 * @property int $echecs_consecutifs
 * @property CarbonImmutable|null $verrouille_jusqu_au
 * @property string|null $mfa_secret
 * @property bool $mfa_active
 * @property CarbonImmutable|null $derniere_connexion_le
 * @property CarbonImmutable|null $derniere_activite_le
 * @property CarbonImmutable|null $mot_de_passe_change_le
 * @property int $version
 * @property-read Agent $agent
 */
class CompteUtilisateur extends Authenticatable
{
    use AvecColonnesAudit;

    /** Échecs consécutifs avant verrouillage, et durée du verrouillage (règles DEAMB). */
    public const ECHECS_AVANT_VERROU = 5;

    public const MINUTES_DE_VERROU = 15;

    protected $table = 'noyau.compte_utilisateur';

    protected $guarded = ['id', 'version'];

    protected $hidden = ['mot_de_passe', 'mfa_secret'];

    protected $casts = [
        'statut' => StatutCompte::class,
        'echecs_consecutifs' => 'integer',
        'verrouille_jusqu_au' => 'immutable_datetime',
        'mfa_secret' => 'encrypted',
        'mfa_active' => 'boolean',
        'derniere_connexion_le' => 'immutable_datetime',
        'derniere_activite_le' => 'immutable_datetime',
        'mot_de_passe_change_le' => 'immutable_datetime',
        'mot_de_passe' => 'hashed',
    ];

    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    /** Pas de « se souvenir de moi » : les sessions expirent après 30 minutes d'inactivité. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function estVerrouille(): bool
    {
        return $this->verrouille_jusqu_au !== null && $this->verrouille_jusqu_au->isFuture();
    }

    /** @return BelongsTo<Agent, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /** @return HasMany<AttributionRole, $this> */
    public function attributions(): HasMany
    {
        return $this->hasMany(AttributionRole::class, 'compte_id');
    }

    /** @return HasMany<JetonCompte, $this> */
    public function jetons(): HasMany
    {
        return $this->hasMany(JetonCompte::class, 'compte_id');
    }

    /** Fenêtre (minutes) au-delà de laquelle un compte sans activité n'est plus compté connecté. */
    public static function minutesConnexion(): int
    {
        $valeur = config('noyau.connectes.minutes');

        return is_numeric($valeur) ? max(1, (int) $valeur) : 5;
    }

    public function enLigne(): bool
    {
        return $this->derniere_activite_le !== null
            && $this->derniere_activite_le->greaterThan(now()->subMinutes(self::minutesConnexion()));
    }
}
