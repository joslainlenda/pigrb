<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $compte_id
 * @property string $type
 * @property string $titre
 * @property string $contenu
 * @property string|null $lien
 * @property CarbonImmutable|null $lue_le
 * @property CarbonImmutable $cree_le
 * @property int $version
 * @property-read CompteUtilisateur $compte
 */
class Notification extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.notification';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'lue_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'compte_id');
    }
}
