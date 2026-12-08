<?php

namespace App\Modules\Noyau\Models;

use App\Modules\Noyau\Enums\StatutDemande;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une étape de la vie d'une demande (statut, correction). cree_par vide : le demandeur.
 *
 * @property int $id
 * @property int $demande_id
 * @property StatutDemande|null $statut_avant
 * @property StatutDemande $statut_apres
 * @property string|null $commentaire
 * @property array<string, mixed>|null $corrections
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property-read CompteUtilisateur|null $acteur
 */
class DemandeHistorique extends Model
{
    use AvecColonnesAudit;

    protected $table = 'noyau.demande_historique';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'statut_avant' => StatutDemande::class,
        'statut_apres' => StatutDemande::class,
        'corrections' => 'array',
        'cree_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function acteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }
}
