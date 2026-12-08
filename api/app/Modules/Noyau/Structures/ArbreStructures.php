<?php

namespace App\Modules\Noyau\Structures;

use App\Modules\Noyau\Models\Structure;
use Illuminate\Database\Eloquent\Collection;

/**
 * Arbre des structures chargé une fois par requête (29 lignes) : descendants, racine.
 * Enregistré comme singleton « scoped » dans le conteneur.
 */
final class ArbreStructures
{
    /** @var Collection<int, Structure>|null */
    private ?Collection $structures = null;

    /** @return Collection<int, Structure> */
    public function toutes(): Collection
    {
        return $this->structures ??= Structure::query()->orderBy('code')->get()->keyBy('id');
    }

    public function parId(int $id): ?Structure
    {
        return $this->toutes()->get($id);
    }

    /**
     * Identifiants de la structure et, si demandé, de toutes ses sous-structures.
     *
     * @return list<int>
     */
    public function couverture(int $structureId, bool $avecSousStructures = true): array
    {
        $ids = [$structureId];
        if (! $avecSousStructures) {
            return $ids;
        }

        $parParent = $this->toutes()->groupBy('parent_id');
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($parParent->get($ids[$i]) ?? [] as $enfant) {
                $ids[] = $enfant->id;
            }
        }

        return $ids;
    }

    public function oublier(): void
    {
        $this->structures = null;
    }
}
