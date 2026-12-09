<?php

namespace App\Modules\Noyau\Reprise;

use RuntimeException;

/**
 * Lit les lignes d'un dump MySQL (phpMyAdmin ou mysqldump) sans passer par une base MySQL :
 * seules les instructions CREATE TABLE (pour l'ordre des colonnes) et INSERT INTO des tables
 * demandées sont interprétées ; le reste du fichier est ignoré.
 *
 * Les valeurs sont restituées en chaînes (ou null) ; les nombres restent des chaînes.
 */
final class LecteurDump
{
    /**
     * @param  list<string>  $tables
     * @return array<string, list<array<string, string|null>>>
     */
    public static function lire(string $chemin, array $tables): array
    {
        $flux = @fopen($chemin, 'rb');
        if ($flux === false) {
            throw new RuntimeException("Fichier illisible : {$chemin}");
        }

        $lignes = array_fill_keys($tables, []);
        $colonnes = [];
        $instruction = null;
        $etat = new EtatGuillemets;

        while (($ligne = fgets($flux)) !== false) {
            if ($instruction === null) {
                $debut = ltrim($ligne);
                if (! preg_match('/^(INSERT\s+(IGNORE\s+)?INTO|CREATE\s+TABLE(\s+IF\s+NOT\s+EXISTS)?)\s+`?(\w+)`?/i', $debut, $m)
                    || ! in_array($m[4], $tables, true)) {
                    continue;
                }
                $instruction = '';
                $etat = new EtatGuillemets;
            }
            $instruction .= $ligne;
            if (! $etat->termine($ligne)) {
                continue;
            }

            if (preg_match('/^\s*CREATE/i', $instruction) === 1) {
                [$table, $liste] = self::creation($instruction);
                $colonnes[$table] = $liste;
            } else {
                [$table, $liste, $tuples] = self::insertion($instruction);
                $liste ??= $colonnes[$table] ?? throw new RuntimeException("Colonnes inconnues pour la table {$table}.");
                foreach ($tuples as $tuple) {
                    if (count($tuple) !== count($liste)) {
                        throw new RuntimeException("Nombre de valeurs inattendu dans la table {$table}.");
                    }
                    $lignes[$table][] = array_combine($liste, $tuple);
                }
            }
            $instruction = null;
        }
        fclose($flux);

        return $lignes;
    }

    /** @return array{0: string, 1: list<string>} */
    private static function creation(string $sql): array
    {
        if (preg_match('/CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+`?(\w+)`?/i', $sql, $m) !== 1) {
            throw new RuntimeException('Instruction CREATE TABLE illisible.');
        }
        preg_match_all('/^\s*`(\w+)`\s/m', $sql, $c);

        return [$m[1], $c[1]];
    }

    /** @return array{0: string, 1: list<string>|null, 2: list<list<string|null>>} */
    private static function insertion(string $sql): array
    {
        if (preg_match('/INTO\s+`?(\w+)`?\s*(\(([^)]*)\))?\s*VALUES\s*/i', $sql, $m, PREG_OFFSET_CAPTURE) !== 1) {
            throw new RuntimeException('Instruction INSERT illisible.');
        }
        $table = $m[1][0];
        $liste = isset($m[3]) && $m[3][0] !== ''
            ? array_map(fn (string $c): string => trim($c, " `\n\r\t"), explode(',', $m[3][0]))
            : null;

        return [$table, $liste, self::tuples($sql, $m[0][1] + strlen($m[0][0]))];
    }

    /** @return list<list<string|null>> */
    private static function tuples(string $sql, int $i): array
    {
        $tuples = [];
        $n = strlen($sql);
        while ($i < $n) {
            $c = $sql[$i];
            if ($c === '(') {
                [$tuple, $i] = self::tuple($sql, $i + 1);
                $tuples[] = $tuple;

                continue;
            }
            if ($c === ';') {
                break;
            }
            $i++;
        }

        return $tuples;
    }

    /** @return array{0: list<string|null>, 1: int} */
    private static function tuple(string $sql, int $i): array
    {
        $valeurs = [];
        $n = strlen($sql);
        while ($i < $n) {
            $c = $sql[$i];
            if ($c === "'") {
                [$valeur, $i] = self::chaine($sql, $i + 1);
                $valeurs[] = $valeur;
            } elseif ($c === ',' || ctype_space($c)) {
                $i++;
            } elseif ($c === ')') {
                return [$valeurs, $i + 1];
            } else {
                $fin = strcspn($sql, ',)', $i);
                $brut = trim(substr($sql, $i, $fin));
                $valeurs[] = strtoupper($brut) === 'NULL' ? null : $brut;
                $i += $fin;
            }
        }

        throw new RuntimeException('Instruction INSERT incomplète.');
    }

    /** @return array{0: string, 1: int} */
    private static function chaine(string $sql, int $i): array
    {
        $echappements = ['0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'Z' => "\x1A"];
        $valeur = '';
        $n = strlen($sql);
        while ($i < $n) {
            $c = $sql[$i];
            if ($c === '\\' && $i + 1 < $n) {
                $suivant = $sql[$i + 1];
                $valeur .= $echappements[$suivant] ?? $suivant;
                $i += 2;
            } elseif ($c === "'" && ($sql[$i + 1] ?? '') === "'") {
                $valeur .= "'";
                $i += 2;
            } elseif ($c === "'") {
                return [$valeur, $i + 1];
            } else {
                $valeur .= $c;
                $i++;
            }
        }

        throw new RuntimeException('Chaîne non terminée dans le dump.');
    }
}
