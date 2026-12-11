<?php

namespace App\Modules\Pigrb\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valeur d'une variable pour une période, dans un jeu de données (étape 5e). L'unité est celle
 * de la variable.
 *
 * @property int $id
 * @property string $uuid
 * @property int $jeu_id
 * @property int $variable_id
 * @property string $periode
 * @property string $valeur
 * @property string $nature
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property int $version
 * @property-read JeuDonnees $jeu
 * @property-read VariableEconomique $variable
 */
class Observation extends Model
{
    use AvecColonnesAudit;

    public const NATURES = ['REALISATION', 'ESTIMATION', 'PREVISION'];

    protected $table = 'pigrb.observation';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<JeuDonnees, $this> */
    public function jeu(): BelongsTo
    {
        return $this->belongsTo(JeuDonnees::class, 'jeu_id');
    }

    /** @return BelongsTo<VariableEconomique, $this> */
    public function variable(): BelongsTo
    {
        return $this->belongsTo(VariableEconomique::class, 'variable_id');
    }

    public function nombre(): float
    {
        return (float) $this->valeur;
    }
}
