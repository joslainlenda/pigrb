<?php

namespace App\Modules\Noyau\Acces;

use App\Modules\Noyau\Http\Resources\CompteResource;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Structures\ArbreStructures;
use Illuminate\Http\Request;

/**
 * Schéma Session du contrat : compte, modules accessibles et permissions avec leurs périmètres.
 */
final class ConstructeurSession
{
    public function __construct(
        private readonly Autorisation $autorisation,
        private readonly ArbreStructures $arbre,
    ) {}

    /** @return array<string, mixed> */
    public function construire(CompteUtilisateur $compte, Request $request): array
    {
        $permissions = [];
        $modules = [];
        foreach ($this->autorisation->permissions($compte) as $code => $structures) {
            $modules[strtoupper(explode('.', $code)[0])] = true;
            $permissions[] = [
                'code' => $code,
                'perimetres' => array_values(array_filter(array_map(
                    fn (int $id) => $this->arbre->parId($id)?->uuid, $structures))),
            ];
        }

        return [
            'compte' => (new CompteResource($compte))->resolve($request),
            'doit_changer_mot_de_passe' => false,
            'mfa_requise' => false,
            'modules' => array_keys($modules),
            'permissions' => $permissions,
            // Photo de l'agent connecté, servie par /auth/moi/photo une fois déclarée saine ;
            // le paramètre v change avec la photo pour que le navigateur ne garde pas l'ancienne.
            'photo_url' => ($photo = $compte->agent->photo) !== null && $photo->statut_analyse === 'SAIN'
                ? route('noyau.auth.moi.photo', ['v' => $photo->uuid], absolute: false)
                : null,
        ];
    }
}
