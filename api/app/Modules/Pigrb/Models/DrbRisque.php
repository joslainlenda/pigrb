<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Risque examiné pour une DRB : proposé par les critères ou non, retenu ou écarté (motif).
 *
 * @property int $id
 * @property int $drb_id
 * @property int $fiche_id
 * @property bool $propose
 * @property list<string> $criteres
 * @property bool $retenu
 * @property string|null $motif
 * @property int|null $decide_par
 * @property-read FicheRisque $fiche
 * @property-read CompteUtilisateur|null $decideur
 */
class DrbRisque extends Model
{
    public $timestamps = false;

    protected $table = 'pigrb.drb_risque';

    protected $guarded = ['id'];

    protected $casts = [
        'propose' => 'boolean',
        'retenu' => 'boolean',
        'criteres' => 'array',
    ];

    /** @return BelongsTo<FicheRisque, $this> */
    public function fiche(): BelongsTo
    {
        return $this->belongsTo(FicheRisque::class, 'fiche_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'decide_par');
    }
}
