<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\TypeJeton;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jeton d'activation ou de réinitialisation : à usage unique, seule son empreinte est stockée.
 *
 * @property int $id
 * @property int $compte_id
 * @property TypeJeton $type
 * @property string $empreinte
 * @property CarbonImmutable $expire_le
 * @property CarbonImmutable|null $utilise_le
 * @property-read CompteUtilisateur $compte
 */
class JetonCompte extends Model
{
    public const HEURES_DE_VALIDITE = 24;

    public $timestamps = false;

    protected $table = 'noyau.jeton_compte';

    protected $guarded = ['id'];

    protected $casts = [
        'type' => TypeJeton::class,
        'expire_le' => 'immutable_datetime',
        'utilise_le' => 'immutable_datetime',
    ];

    public static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    public function estUtilisable(): bool
    {
        return $this->utilise_le === null && $this->expire_le->isFuture();
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'compte_id');
    }
}
