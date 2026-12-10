<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Support\Dates;
use App\Modules\Pigrb\Evaluation\Methode;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Version des paramètres méthodologiques (table pigrb.parametre_methode). Chaque évaluation
 * garde la version avec laquelle elle a été calculée.
 *
 * @property int $id
 * @property string $uuid
 * @property string $code
 * @property string $libelle
 * @property string $statut
 * @property CarbonImmutable $date_effet
 * @property array<string, mixed> $regles
 * @property string|null $commentaire
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property int $version
 */
class MethodeEvaluation extends Model
{
    use AvecColonnesAudit;

    protected $table = 'pigrb.parametre_methode';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_effet' => 'immutable_date',
        'regles' => 'array',
        'cree_le' => 'immutable_datetime',
    ];

    /** Version en vigueur : la plus récente dont la date d'effet est atteinte (heure de Kinshasa). */
    public static function enVigueur(): ?self
    {
        return self::query()->where('date_effet', '<=', Dates::aujourdhui())
            ->orderByDesc('date_effet')->orderByDesc('id')->first();
    }

    public function methode(): Methode
    {
        return new Methode($this->code, $this->regles);
    }
}
