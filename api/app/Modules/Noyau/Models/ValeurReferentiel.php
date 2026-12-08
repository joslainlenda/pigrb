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
        'exige_compte' => 'boolean',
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

    /** @var array<string, array<int, string>> */
    private static array $codes = [];

    /**
     * Correspondance id → code d'un référentiel, mémorisée pour la durée de la requête.
     *
     * @return array<int, string>
     */
    public static function codes(string $table): array
    {
        if (! isset(self::$codes[$table])) {
            /** @var array<int, string> $codes */
            $codes = self::de($table)->pluck('code', 'id')->all();
            self::$codes[$table] = $codes;
        }

        return self::$codes[$table];
    }

    public static function viderCache(): void
    {
        self::$codes = [];
    }
}
