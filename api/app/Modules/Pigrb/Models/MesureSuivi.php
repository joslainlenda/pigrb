<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Point de suivi d'une mesure, en ajout seul : avancement, coût exécuté cumulé, statut, commentaire.
 *
 * @property int $id
 * @property int $mesure_id
 * @property CarbonImmutable $date_suivi
 * @property float|null $avancement
 * @property float|null $cout_execute
 * @property string $statut
 * @property string $commentaire
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read CompteUtilisateur|null $auteur
 */
class MesureSuivi extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.mesure_suivi';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'date_suivi' => 'immutable_date',
        'avancement' => 'float',
        'cout_execute' => 'float',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }
}
