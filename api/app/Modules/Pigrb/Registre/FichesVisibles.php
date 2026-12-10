<?php

namespace App\Modules\Pigrb\Registre;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fiches que le compte peut voir : celles des structures de son périmètre
 * « pigrb.risque.consulter » ; un brouillon n'est visible que de son auteur.
 */
final class FichesVisibles
{
    public function __construct(private readonly Autorisation $autorisation) {}

    /** @return Builder<FicheRisque> */
    public function requete(CompteUtilisateur $moi): Builder
    {
        return FicheRisque::query()
            ->whereIn('structure_id', $this->autorisation->perimetre($moi, 'pigrb.risque.consulter'))
            ->where(fn (Builder $q) => $q->where('statut_circuit', '<>', StatutCircuit::Brouillon->value)->orWhere('cree_par', $moi->id));
    }
}
