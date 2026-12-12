<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Événement de la vie d'une DRB (ajout seul).
 *
 * @property int $id
 * @property int $drb_id
 * @property string $action
 * @property string|null $statut_avant
 * @property string $statut_apres
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read CompteUtilisateur|null $acteur
 */
class DrbHistorique extends Model
{
    public $timestamps = false;

    protected $table = 'pigrb.drb_historique';

    protected $guarded = ['id'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function acteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }
}
