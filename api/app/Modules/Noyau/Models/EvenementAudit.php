<?php

namespace App\Modules\Noyau\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Événement du journal d'audit (lecture seule : l'écriture passe par App\Modules\Noyau\Audit\Journal).
 *
 * @property int $id
 * @property CarbonImmutable $horodatage
 * @property int|null $compte_id
 * @property string $action
 * @property string $objet_type
 * @property string|null $objet_uuid
 * @property array<string, mixed>|null $avant
 * @property array<string, mixed>|null $apres
 * @property string|null $ip
 * @property string $empreinte_precedente
 * @property string $empreinte
 * @property-read CompteUtilisateur|null $compte
 */
class EvenementAudit extends Model
{
    public $timestamps = false;

    protected $table = 'audit.evenement';

    protected $guarded = ['*'];

    protected $casts = [
        'horodatage' => 'immutable_datetime',
        'avant' => 'array',
        'apres' => 'array',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'compte_id');
    }
}
