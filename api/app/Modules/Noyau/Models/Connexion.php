<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\ResultatConnexion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Tentative de connexion (audit.connexion, ajout seul).
 *
 * @property int $id
 * @property CarbonImmutable $horodatage
 * @property int|null $compte_id
 * @property string $identifiant_saisi
 * @property ResultatConnexion $resultat
 * @property string|null $ip
 * @property string|null $navigateur
 */
class Connexion extends Model
{
    public $timestamps = false;

    protected $table = 'audit.connexion';

    protected $guarded = ['id'];

    protected $casts = [
        'horodatage' => 'immutable_datetime',
        'resultat' => ResultatConnexion::class,
    ];
}
