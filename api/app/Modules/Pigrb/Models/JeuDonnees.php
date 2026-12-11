<?php

namespace App\Modules\Pigrb\Models;

use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Support\AvecColonnesAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jeu de données économiques (étape 5e) : observations d'une source, saisies ou importées,
 * BROUILLON → SOUMIS → VALIDE | REJETE. Seules les observations des jeux validés comptent.
 *
 * @property int $id
 * @property string $uuid
 * @property string $reference
 * @property int $source_id
 * @property string $libelle
 * @property string|null $description
 * @property CarbonImmutable|null $date_publication
 * @property string $mode
 * @property string|null $nom_fichier
 * @property int|null $lignes_lues
 * @property int|null $lignes_acceptees
 * @property int|null $lignes_rejetees
 * @property list<array{ligne: int, message: string}>|null $erreurs
 * @property string $statut
 * @property CarbonImmutable|null $soumis_le
 * @property int|null $decide_par
 * @property CarbonImmutable|null $decide_le
 * @property string|null $motif
 * @property CarbonImmutable $cree_le
 * @property int|null $cree_par
 * @property CarbonImmutable|null $modifie_le
 * @property int $version
 * @property-read SourceDonnees $source
 * @property-read CompteUtilisateur|null $auteur
 * @property-read CompteUtilisateur|null $decideur
 * @property-read Collection<int, Observation> $observations
 * @property-read Collection<int, JeuHistorique> $historique
 */
class JeuDonnees extends Model
{
    use AvecColonnesAudit;

    public const STATUTS = ['BROUILLON', 'SOUMIS', 'VALIDE', 'REJETE'];

    protected $table = 'pigrb.jeu_donnees';

    protected $guarded = ['id', 'version'];

    protected $casts = [
        'date_publication' => 'immutable_date',
        'erreurs' => 'array',
        'soumis_le' => 'immutable_datetime',
        'decide_le' => 'immutable_datetime',
        'cree_le' => 'immutable_datetime',
        'modifie_le' => 'immutable_datetime',
    ];

    /** @return BelongsTo<SourceDonnees, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(SourceDonnees::class, 'source_id');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'cree_par');
    }

    /** @return BelongsTo<CompteUtilisateur, $this> */
    public function decideur(): BelongsTo
    {
        return $this->belongsTo(CompteUtilisateur::class, 'decide_par');
    }

    /** @return HasMany<Observation, $this> */
    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class, 'jeu_id');
    }

    /** @return HasMany<JeuHistorique, $this> */
    public function historique(): HasMany
    {
        return $this->hasMany(JeuHistorique::class, 'jeu_id')->orderByDesc('id');
    }
}
