<?php

namespace App\Modules\Pigrb\Registre;

use App\Modules\Noyau\Acces\Autorisation;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Pigrb\Enums\StatutCircuit;
use App\Modules\Pigrb\Models\FicheRisque;
use Illuminate\Database\Eloquent\Builder;

/**
 * Fiches que le compte peut voir. Le registre est commun à toute la DEAMB (décision du
 * 11/12/2026) : qui détient « pigrb.risque.consulter » voit toutes les fiches, quel que soit
 * le périmètre de son rôle ; un brouillon n'est visible que de son auteur.
 */
final class FichesVisibles
{
    public function __construct(private readonly Autorisation $autorisation) {}

    /** @return Builder<FicheRisque> */
    public function requete(CompteUtilisateur $moi): Builder
    {
        return FicheRisque::query()
            ->when(! $this->autorisation->possede($moi, 'pigrb.risque.consulter'), fn (Builder $q) => $q->whereRaw('false'))
            ->where(fn (Builder $q) => $q->where('statut_circuit', '<>', StatutCircuit::Brouillon->value)->orWhere('cree_par', $moi->id));
    }
}
