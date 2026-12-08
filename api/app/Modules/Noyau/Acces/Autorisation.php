<?php

namespace App\Modules\Noyau\Acces;

use App\Modules\Noyau\Models\AttributionRole;
use App\Modules\Noyau\Models\CompteUtilisateur;
use App\Modules\Noyau\Structures\ArbreStructures;
use App\Modules\Noyau\Support\Dates;

/**
 * Permissions effectives d'un compte : union des rôles en vigueur aujourd'hui,
 * chacune avec les structures couvertes (périmètre, sous-structures comprises si demandé).
 * Calculé une fois par requête (singleton « scoped »).
 */
final class Autorisation
{
    /** @var array<int, array<string, list<int>>> compte_id => [permission => structures couvertes] */
    private array $cache = [];

    public function __construct(private readonly ArbreStructures $arbre) {}

    /** @return array<string, list<int>> */
    public function permissions(CompteUtilisateur $compte): array
    {
        if (isset($this->cache[$compte->id])) {
            return $this->cache[$compte->id];
        }

        $attributions = AttributionRole::query()
            ->where('compte_id', $compte->id)
            ->enVigueur(Dates::aujourdhui())
            ->whereHas('role', fn ($q) => $q->where('actif', true))
            ->with('role.permissions')
            ->get();

        $resultat = [];
        foreach ($attributions as $attribution) {
            $couverture = $this->arbre->couverture($attribution->structure_id, $attribution->inclut_sous_structures);
            foreach ($attribution->role->permissions as $permission) {
                $resultat[$permission->code] = array_values(array_unique(array_merge($resultat[$permission->code] ?? [], $couverture)));
            }
        }
        ksort($resultat);

        return $this->cache[$compte->id] = $resultat;
    }

    public function possede(CompteUtilisateur $compte, string $permission): bool
    {
        return isset($this->permissions($compte)[$permission]);
    }

    /**
     * Structures sur lesquelles le compte exerce la permission (vide s'il ne la possède pas).
     *
     * @return list<int>
     */
    public function perimetre(CompteUtilisateur $compte, string $permission): array
    {
        return $this->permissions($compte)[$permission] ?? [];
    }

    public function couvre(CompteUtilisateur $compte, string $permission, ?int $structureId): bool
    {
        if ($structureId === null) {
            return false;
        }

        return in_array($structureId, $this->perimetre($compte, $permission), true);
    }

    public function oublier(): void
    {
        $this->cache = [];
    }
}
