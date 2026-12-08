<?php

namespace App\Modules\Noyau\Database\Seeders;

use App\Modules\Noyau\Models\Structure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use LogicException;

/**
 * Les 29 structures de la DEAMB (registre des décisions du 08/12/2026). Idempotent.
 */
class StructuresSeeder extends Seeder
{
    /** code => [libellé, parent] @var array<string, array{0: string, 1: string|null}> */
    public const STRUCTURES = [
        'DEAMB' => ['Direction des Enquêtes et Analyses Macro-Budgétaires', null],
        'DIV-SSEI' => ['Enquêtes Secteurs Souveraineté, Économie et Infrastructures', 'DEAMB'],
        'BUR-SSEI-SOUV' => ['Secteur de souveraineté', 'DIV-SSEI'],
        'BUR-SSEI-ECO' => ['Secteur Économie', 'DIV-SSEI'],
        'BUR-SSEI-INFRA' => ['Secteur Infrastructures', 'DIV-SSEI'],
        'DIV-OPCS' => ['Enquêtes Organismes Publics, Comptes Spéciaux et Services déconcentrés', 'DEAMB'],
        'BUR-OPCS-OP' => ['Secteur organismes publics', 'DIV-OPCS'],
        'BUR-OPCS-CS' => ['Secteur comptes spéciaux', 'DIV-OPCS'],
        'BUR-OPCS-SDEC' => ['Secteur Services déconcentrés', 'DIV-OPCS'],
        'DIV-SSDA' => ['Enquêtes Secteurs Sociaux, Diplomatie et Administration', 'DEAMB'],
        'BUR-SSDA-SOC' => ['Secteurs sociaux', 'DIV-SSDA'],
        'BUR-SSDA-DIPLO' => ['Secteur diplomatie', 'DIV-SSDA'],
        'BUR-SSDA-ADMIN' => ['Secteur administration générale', 'DIV-SSDA'],
        'DIV-SR' => ['Sources des Recettes', 'DEAMB'],
        'BUR-SR-PRIM' => ['Secteur primaire', 'DIV-SR'],
        'BUR-SR-SEC' => ['Secteur secondaire', 'DIV-SR'],
        'BUR-SR-TERT' => ['Secteur tertiaire', 'DIV-SR'],
        'DIV-AMB' => ['Analyses Macro-Budgétaires', 'DEAMB'],
        'BUR-AMB-FIN' => ['Bureau secteur financier', 'DIV-AMB'],
        'BUR-AMB-REEL' => ['Bureau secteur réel', 'DIV-AMB'],
        'BUR-AMB-DEP' => ['Bureau dépenses', 'DIV-AMB'],
        'BUR-AMB-REC' => ['Bureau recettes', 'DIV-AMB'],
        'DIV-RB' => ['Risques Budgétaires', 'DEAMB'],
        'BUR-RB-MACRO' => ['Bureau risques macro-économiques', 'DIV-RB'],
        'BUR-RB-SPEC' => ['Bureau risques budgétaires spécifiques', 'DIV-RB'],
        'BUR-RB-INST' => ['Bureau risques budgétaires institutionnels', 'DIV-RB'],
        'BUR-RB-MODEL' => ['Bureau risques modèles et outils économétriques', 'DIV-RB'],
        'DIV-SD' => ['Secrétariat de Directions', 'DEAMB'],
        'BUR-SD-SEC' => ['Secrétariat de Direction', 'DIV-SD'],
    ];

    public function run(): void
    {
        $ids = [];
        foreach (self::STRUCTURES as $code => [$libelle, $parent]) {
            $type = match (true) {
                $parent === null => 'DIRECTION',
                str_starts_with($code, 'DIV-') => 'DIVISION',
                default => 'BUREAU',
            };

            $structure = Structure::query()->firstOrNew(['code' => $code]);
            $structure->uuid ??= (string) Str::uuid();
            $structure->fill([
                'type' => $type,
                'libelle' => $libelle,
                'parent_id' => $parent === null ? null : ($ids[$parent] ?? throw new LogicException("Parent {$parent} à déclarer avant {$code}")),
                'valide_du' => $structure->valide_du ?? '2026-01-01',
            ]);
            $structure->save();
            $ids[$code] = $structure->id;
        }
    }
}
