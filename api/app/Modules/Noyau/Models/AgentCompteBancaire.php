<?php

namespace App\Modules\Noyau\Models;

use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Compte bancaire d'un agent. Le numéro est chiffré ; seuls ses 4 derniers chiffres sont lisibles
 * sans déchiffrement, et une empreinte HMAC permet de repérer un numéro déjà rattaché ailleurs.
 *
 * @property int $id
 * @property string $uuid
 * @property int $agent_id
 * @property int $banque_id
 * @property string $numero_chiffre
 * @property string $numero_fin
 * @property string $numero_empreinte
 * @property bool $principal
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property int $version
 */
class AgentCompteBancaire extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.agent_compte_bancaire';

    protected $guarded = ['id', 'version'];

    protected $hidden = ['numero_chiffre', 'numero_empreinte'];

    protected $casts = [
        'principal' => 'boolean',
        'date_debut' => 'immutable_date',
        'date_fin' => 'immutable_date',
    ];

    /** Empreinte stable d'un numéro normalisé (HMAC avec la clé de l'application). */
    public static function empreinte(string $numero): string
    {
        $cle = config('app.key');

        return hash_hmac('sha256', $numero, is_string($cle) ? $cle : '');
    }

    public function numero(): string
    {
        return Crypt::decryptString($this->numero_chiffre);
    }

    public function numeroMasque(): string
    {
        return '•••• '.$this->numero_fin;
    }
}
