<?php

namespace App\Modules\Noyau\Reprise;

/**
 * Bilan d'une reprise. Il ne contient aucune donnée personnelle : seulement des compteurs, les
 * identifiants de l'ancienne base et les valeurs de référentiel ou de structure non reconnues.
 */
final class Rapport
{
    /** @var array<string, int> */
    public array $compteurs = [
        'agents_lus' => 0,
        'agents_crees' => 0,
        'agents_deja_repris' => 0,
        'agents_ignores' => 0,
        'affectations' => 0,
        'enfants' => 0,
        'elements_remuneration' => 0,
        'comptes_bancaires' => 0,
        'transferts' => 0,
        'photos_non_reprises' => 0,
    ];

    /** @var array<string, array<string, int>> rubrique → valeur ancienne → occurrences */
    public array $valeursInconnues = [];

    /** @var array<string, array<string, string>> divisions|bureaux → id ancien → nom */
    public array $structuresInconnues = [];

    /** @var array<string, list<string>> motif → ids anciens des agents ignorés */
    public array $ignores = [];

    /** @var array<string, list<string>> motif → ids anciens des agents repris avec réserve */
    public array $avertissements = [];

    public function compter(string $cle, int $nombre = 1): void
    {
        $this->compteurs[$cle] = ($this->compteurs[$cle] ?? 0) + $nombre;
    }

    public function inconnue(string $rubrique, string $valeur): void
    {
        $this->valeursInconnues[$rubrique][$valeur] = ($this->valeursInconnues[$rubrique][$valeur] ?? 0) + 1;
    }

    public function ignorer(string $idAncien, string $motif): void
    {
        $this->ignores[$motif][] = $idAncien;
        $this->compter('agents_ignores');
    }

    public function avertir(string $idAncien, string $motif): void
    {
        $this->avertissements[$motif][] = $idAncien;
    }

    /** @return array<string, mixed> */
    public function versTableau(): array
    {
        return [
            'compteurs' => $this->compteurs,
            'valeurs_inconnues' => $this->valeursInconnues,
            'structures_inconnues' => $this->structuresInconnues,
            'agents_ignores' => $this->ignores,
            'avertissements' => $this->avertissements,
        ];
    }
}
