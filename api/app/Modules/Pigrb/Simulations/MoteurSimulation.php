<?php

namespace App\Modules\Pigrb\Simulations;

use DomainException;

/**
 * Moteur paramétrique des simulations (étape 5f), sans accès à la base : il reçoit les valeurs de
 * référence, les chocs et les coefficients, et rend, année par année, la valeur simulée de chaque
 * variable touchée. Règles provisoires, à valider par la DEAMB :
 *
 * - Choc (réf. 10.3) : absolu V = V0 + ΔV × f(t), relatif V = V0 × (1 + r × f(t) / 100), où f(t)
 *   vaut 1 l'année du choc ponctuel, 1 de l'année de début à l'année de fin (ou sans fin) pour un
 *   choc permanent, et (t − début) / (fin − début) pour un choc progressif, 1 au-delà de la fin.
 *   Plusieurs chocs sur une même variable s'appliquent l'un après l'autre.
 * - Transmission (réf. 8.2, 8.3), avec ΔS l'écart de la variable source à l'année t − retard et
 *   S0 sa référence : élasticité ΔC = C0 × k × ΔS / S0 ; sensibilité ΔC = k × (ΔS / S0 × 100)
 *   (effet en unités de la cible pour 1 % de variation de la source) ; multiplicateur et
 *   coefficient direct ΔC = k × ΔS (le multiplicateur relie deux variables de même unité).
 * - Agrégation (réf. 10.5) : additive C = C0 choqué + Σ ΔC, multiplicative
 *   C = C0 choqué × Π (1 + ΔC / C0), selon le modèle.
 * - Une valeur de référence absente, une source non calculable ou une division par zéro rendent
 *   la variable « non calculable » pour l'année, avec la raison. Avant la première année de la
 *   simulation, aucune variable n'est choquée : l'écart y est nul par construction.
 * - Le graphe des coefficients ne doit pas avoir de cycle.
 */
final class MoteurSimulation
{
    public const TYPES = [
        'ELASTICITE' => ['Élasticité', 'ΔC = C0 × k × ΔS / S0'],
        'SENSIBILITE' => ['Sensibilité', 'ΔC = k × (ΔS / S0 × 100)'],
        'MULTIPLICATEUR' => ['Multiplicateur', 'ΔC = k × ΔS (même unité)'],
        'DIRECT' => ['Coefficient direct', 'ΔC = k × ΔS'],
    ];

    public const MODES = ['ABSOLU' => 'Absolu (en unités de la variable)', 'RELATIF' => 'Relatif (en %)'];

    public const PROFILS = [
        'PONCTUEL' => 'Ponctuel (l\'année de début seulement)',
        'PERMANENT' => 'Permanent (de l\'année de début à l\'année de fin)',
        'PROGRESSIF' => 'Progressif (montée linéaire jusqu\'à l\'année de fin)',
    ];

    public const AGREGATIONS = ['ADDITIF' => 'Effets additionnés', 'MULTIPLICATIF' => 'Effets combinés en produit'];

    /**
     * @param  list<int>  $annees  années simulées, croissantes
     * @param  array<string, array<int, float|null>>  $references  code => année => valeur (null : absente)
     * @param  array<string, array<int, string>>  $raisons  code => année => raison de l'absence
     * @param  list<array{variable: string, mode: string, valeur: float, profil: string, debut: int, fin: int|null}>  $chocs
     * @param  list<array{source: string, cible: string, type: string, valeur: float, retard: int}>  $coefficients
     * @return array<string, array<int, ResultatSimulation>> code => année => résultat, variables dans l'ordre de propagation
     */
    public function executer(array $annees, array $references, array $raisons, array $chocs, array $coefficients, string $agregation): array
    {
        $ordre = $this->touchees($chocs, $coefficients);
        $premiere = $annees[0] ?? 0;
        $resultats = array_fill_keys($ordre, []);
        $entrants = [];
        foreach ($coefficients as $c) {
            $entrants[$c['cible']][] = $c;
        }

        foreach ($annees as $t) {
            foreach ($ordre as $code) {
                $resultats[$code][$t] = $this->calculer($code, $t, $premiere, $references, $raisons, $chocs, $entrants[$code] ?? [], $resultats, $agregation);
            }
        }

        return $resultats;
    }

    /** Coefficient f(t) du profil d'un choc pour l'année t. */
    public static function facteur(string $profil, int $debut, ?int $fin, int $t): float
    {
        return match ($profil) {
            'PONCTUEL' => $t === $debut ? 1.0 : 0.0,
            'PERMANENT' => $t >= $debut && ($fin === null || $t <= $fin) ? 1.0 : 0.0,
            'PROGRESSIF' => match (true) {
                $t < $debut => 0.0,
                $fin === null || $fin <= $debut || $t >= $fin => 1.0,
                default => ($t - $debut) / ($fin - $debut),
            },
            default => throw new DomainException("Profil de choc inconnu : {$profil}."),
        };
    }

    /**
     * Variables touchées (choquées ou atteintes par transmission), dans l'ordre de propagation.
     *
     * @param  list<array{variable: string, mode: string, valeur: float, profil: string, debut: int, fin: int|null}>  $chocs
     * @param  list<array{source: string, cible: string, type: string, valeur: float, retard: int}>  $coefficients
     * @return list<string>
     */
    public function touchees(array $chocs, array $coefficients): array
    {
        $ordre = self::ordre($coefficients);
        $touchees = [];
        foreach ($chocs as $choc) {
            $touchees[$choc['variable']] = true;
        }
        // Propagation dans l'ordre topologique : une cible est touchée si l'une de ses sources l'est.
        foreach ($ordre as $code) {
            foreach ($coefficients as $c) {
                if ($c['cible'] === $code && isset($touchees[$c['source']])) {
                    $touchees[$code] = true;
                }
            }
        }
        $resultat = array_values(array_filter($ordre, fn (string $code) => isset($touchees[$code])));
        foreach (array_keys($touchees) as $code) {
            if (! in_array($code, $resultat, true)) {
                $resultat[] = $code;
            }
        }

        return $resultat;
    }

    /**
     * Ordre topologique des variables du graphe des coefficients ; exception s'il y a un cycle.
     *
     * @param  list<array{source: string, cible: string, type: string, valeur: float, retard: int}>  $coefficients
     * @return list<string>
     */
    public static function ordre(array $coefficients): array
    {
        $degres = [];
        $suivants = [];
        foreach ($coefficients as $c) {
            $degres[$c['source']] ??= 0;
            $degres[$c['cible']] = ($degres[$c['cible']] ?? 0) + 1;
            $suivants[$c['source']][] = $c['cible'];
        }
        $file = array_keys(array_filter($degres, fn (int $d) => $d === 0));
        $ordre = [];
        while ($file !== []) {
            $code = array_shift($file);
            $ordre[] = $code;
            foreach ($suivants[$code] ?? [] as $cible) {
                $degres[$cible]--;
                if ($degres[$cible] === 0) {
                    $file[] = $cible;
                }
            }
        }
        if (count($ordre) < count($degres)) {
            $boucle = array_keys(array_filter($degres, fn (int $d) => $d > 0));
            throw new DomainException('Les coefficients forment une boucle entre : '.implode(', ', $boucle).'.');
        }

        return $ordre;
    }

    /**
     * @param  array<string, array<int, float|null>>  $references
     * @param  array<string, array<int, string>>  $raisons
     * @param  list<array{variable: string, mode: string, valeur: float, profil: string, debut: int, fin: int|null}>  $chocs
     * @param  list<array{source: string, cible: string, type: string, valeur: float, retard: int}>  $entrants
     * @param  array<string, array<int, ResultatSimulation>>  $resultats
     */
    private function calculer(string $code, int $t, int $premiere, array $references, array $raisons, array $chocs, array $entrants, array $resultats, string $agregation): ResultatSimulation
    {
        $base = $references[$code][$t] ?? null;
        if ($base === null) {
            return ResultatSimulation::impossible(null, $raisons[$code][$t] ?? "{$code} {$t} : valeur de référence absente.");
        }

        $valeur = $base;
        foreach ($chocs as $choc) {
            if ($choc['variable'] !== $code) {
                continue;
            }
            $f = self::facteur($choc['profil'], $choc['debut'], $choc['fin'], $t);
            $valeur = $choc['mode'] === 'RELATIF' ? $valeur * (1 + $choc['valeur'] * $f / 100) : $valeur + $choc['valeur'] * $f;
        }

        $contributions = [];
        $produit = 1.0;
        $somme = 0.0;
        foreach ($entrants as $c) {
            if (! isset($resultats[$c['source']])) {
                continue; // source non touchée : aucun écart à transmettre
            }
            $tt = $t - $c['retard'];
            if ($tt < $premiere) {
                continue; // avant la simulation, la source n'est pas choquée
            }
            $source = $resultats[$c['source']][$tt] ?? null;
            if ($source === null) {
                return ResultatSimulation::impossible($base, "{$c['source']} {$tt} non calculable : résultat absent.");
            }
            if (! $source->calculable()) {
                return ResultatSimulation::impossible($base, "{$c['source']} {$tt} non calculable : ".($source->raison ?? 'raison inconnue.'));
            }
            $ecart = (float) $source->ecart();
            $s0 = (float) $source->reference;
            if (in_array($c['type'], ['ELASTICITE', 'SENSIBILITE'], true) && $s0 == 0.0) {
                return ResultatSimulation::impossible($base, "{$c['source']} {$tt} : référence nulle, variation relative impossible.");
            }
            $effet = match ($c['type']) {
                'ELASTICITE' => $base * $c['valeur'] * $ecart / $s0,
                'SENSIBILITE' => $c['valeur'] * ($ecart / $s0 * 100),
                'MULTIPLICATEUR', 'DIRECT' => $c['valeur'] * $ecart,
                default => throw new DomainException("Type de coefficient inconnu : {$c['type']}."),
            };
            if ($agregation === 'MULTIPLICATIF') {
                if ($base == 0.0) {
                    return ResultatSimulation::impossible($base, "{$code} {$t} : référence nulle, agrégation multiplicative impossible.");
                }
                $produit *= 1 + $effet / $base;
            } else {
                $somme += $effet;
            }
            $contributions[] = ['source' => $c['source'], 'type' => $c['type'], 'retard' => $c['retard'], 'effet' => $effet];
        }

        $simulee = $agregation === 'MULTIPLICATIF' ? $valeur * $produit : $valeur + $somme;

        return ResultatSimulation::calcule($base, $simulee, $contributions);
    }
}
