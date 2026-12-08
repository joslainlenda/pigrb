<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Illuminate\Database\Eloquent\Model;

/**
 * Fichier stocké (photo, pièce) : seul le chemin est en base, le contenu est sur le disque des documents.
 *
 * @property int $id
 * @property string $uuid
 * @property string $disque
 * @property string $chemin
 * @property string|null $nom_original
 * @property string $type_mime
 * @property int $taille
 * @property string $empreinte_sha256
 * @property string $statut_analyse
 */
class Document extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.document';

    protected $guarded = ['id', 'version'];

    protected $casts = ['taille' => 'integer'];
}
