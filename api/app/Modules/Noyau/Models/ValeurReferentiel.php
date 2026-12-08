<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Referentiels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Une valeur d'un des six référentiels. Les tables partagent la même structure,
 * d'où un seul modèle dont la table est choisie à l'appel.
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property bool $actif
 */
class ValeurReferentiel extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'actif' => 'boolean',
        'ordre' => 'integer',
        'responsable_structure' => 'boolean',
        'exige_conjoint' => 'boolean',
    ];

    /**
     * @return Builder<ValeurReferentiel>
     */
    public static function de(string $table): Builder
    {
        if (! in_array($table, Referentiels::TABLES, true)) {
            throw new InvalidArgumentException("Référentiel inconnu : {$table}");
        }

        $modele = new self;
        $modele->setTable('reference.'.$table);

        return $modele->newQuery();
    }
}
