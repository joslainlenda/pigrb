<?php

namespace App\Modules\Noyau\Demandes;

use App\Modules\Noyau\Http\Resources\StructureResumeResource;
use App\Modules\Noyau\Models\DemandeEnregistrement;
use App\Modules\Noyau\Support\Matricule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * Schémas DemandeResume et Demande du contrat. Les numéros de compte ne sortent en clair
 * qu'avec noyau.agent.consulter_sensible ; sinon « •••• 4821 ».
 */
final class PresentationDemande
{
    public function __construct(private readonly Doublons $doublons) {}

    /** @return array<string, mixed> */
    public function resume(DemandeEnregistrement $demande, Request $request, bool $avecDoublons = true): array
    {
        return [
            'uuid' => $demande->uuid,
            'numero_suivi' => $demande->numero_suivi,
            'statut' => $demande->statut->value,
            'nom_complet' => $demande->nomComplet(),
            'matricule' => Matricule::formater($demande->matricule),
            'bureau' => (new StructureResumeResource($demande->bureau))->resolve($request),
            'soumise_le' => $demande->soumise_le->utc()->toIso8601ZuluString(),
            'doublons_potentiels' => $avecDoublons ? count($this->doublons->candidats($demande)) : 0,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(DemandeEnregistrement $demande, Request $request, bool $sensible): array
    {
        return $this->resume($demande, $request) + [
            'donnees' => self::saisie($demande->donnees, $sensible),
            'photo_uuid' => $demande->photo?->document->uuid,
            'motif_decision' => $demande->motif_decision,
            'decision' => $demande->decision,
            'agent_uuid' => $demande->agent?->uuid,
            'traitee_par' => $demande->traiteePar?->agent->nomComplet(),
            'traitee_le' => $demande->traitee_le?->utc()->toIso8601ZuluString(),
        ];
    }

    /**
     * Données stockées → schéma DemandeSaisie (matricule officiel ou N.U, numéros déchiffrés ou masqués).
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    public static function saisie(array $donnees, bool $sensible): array
    {
        $administratif = is_array($donnees['administratif'] ?? null) ? $donnees['administratif'] : [];
        $matricule = $administratif['matricule'] ?? null;
        $administratif['matricule'] = is_string($matricule) ? Matricule::formater($matricule) : 'N.U';
        $donnees['administratif'] = $administratif;

        /** @var list<array<string, mixed>> $comptes */
        $comptes = $donnees['comptes_bancaires'] ?? [];
        $donnees['comptes_bancaires'] = array_map(fn (array $c): array => [
            'banque_code' => $c['banque_code'] ?? null,
            'numero' => $sensible ? self::numeroEnClair($c) : self::numeroMasque($c),
            'principal' => (bool) ($c['principal'] ?? false),
        ], $comptes);

        return $donnees;
    }

    /** @param  array<string, mixed>  $compte */
    public static function numeroEnClair(array $compte): string
    {
        $chiffre = $compte['numero_chiffre'] ?? null;

        return is_string($chiffre) ? Crypt::decryptString($chiffre) : '';
    }

    /** @param  array<string, mixed>  $compte */
    public static function numeroMasque(array $compte): string
    {
        $fin = $compte['numero_fin'] ?? '';

        return '•••• '.(is_string($fin) ? $fin : '');
    }
}
