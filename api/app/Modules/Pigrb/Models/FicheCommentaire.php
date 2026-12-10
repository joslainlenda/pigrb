<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $uuid
 * @property int $fiche_id
 * @property string $type
 * @property string $texte
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read CompteUtilisateur|null $auteur
 */
class FicheCommentaire extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.fiche_commentaire';

    protected $guarded = ['id', 'version'];

    protected $casts = ['cree_le' => 'immutable_datetime'];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }
}
