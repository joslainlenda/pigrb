<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Document;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Justificatif d'exécution d'une mesure (document passé à l'antivirus).
 *
 * @property int $id
 * @property string $uuid
 * @property int $mesure_id
 * @property int $document_id
 * @property string $libelle
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read Document $document
 * @property-read CompteUtilisateur|null $auteur
 */
class MesureJustificatif extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.mesure_justificatif';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }
}
