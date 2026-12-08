<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $demande_id
 * @property int $document_id
 * @property string $nature
 * @property-read Document $document
 */
class DemandePiece extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.demande_piece';

    protected $guarded = ['id', 'version'];

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }
}
