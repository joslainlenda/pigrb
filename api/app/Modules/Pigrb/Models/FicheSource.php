<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Models\Document;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Source d'une fiche : EN_LIGNE (adresse web), DOCUMENT (pièce téléversée) ou IMPORT
 * (fichier de données avec son bilan). L'auteur est cree_par.
 *
 * @property int $id
 * @property string $uuid
 * @property int $fiche_id
 * @property string $type
 * @property string|null $institution
 * @property string|null $url
 * @property CarbonImmutable|null $date_consultation
 * @property CarbonImmutable|null $date_document
 * @property string|null $version_document
 * @property int|null $document_id
 * @property int|null $lignes_lues
 * @property int|null $lignes_acceptees
 * @property int|null $lignes_rejetees
 * @property string|null $rapport_erreurs
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read Document|null $document
 * @property-read CompteUtilisateur|null $auteur
 */
class FicheSource extends Model
{
    use AvecColonnesAudit;

    public const TYPES = ['EN_LIGNE', 'DOCUMENT', 'IMPORT'];

    protected $table = 'pigrb.fiche_source';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_consultation' => 'immutable_date',
        'date_document' => 'immutable_date',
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
