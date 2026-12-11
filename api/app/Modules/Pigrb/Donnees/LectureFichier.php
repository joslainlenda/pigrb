<?php

namespace App\Modules\Pigrb\Donnees;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lecture d'un fichier d'import en tableau de lignes de texte, sans dépendance : CSV (point-
 * virgule ou virgule, UTF-8 avec ou sans BOM) ou classeur .xlsx (première feuille). Le XML est lu
 * sans accès réseau ni substitution d'entités.
 */
final class LectureFichier
{
    public const LIGNES_MAX = 5000;

    /** @return list<list<string>> */
    public function lignes(string $chemin, string $extension): array
    {
        $lignes = strtolower($extension) === 'xlsx' ? $this->xlsx($chemin) : $this->csv($chemin);
        if (count($lignes) > self::LIGNES_MAX + 1) {
            throw ValidationException::withMessages(['fichier' => 'Le fichier dépasse '.self::LIGNES_MAX.' lignes.']);
        }

        return $lignes;
    }

    /** @return list<list<string>> */
    private function csv(string $chemin): array
    {
        $contenu = (string) file_get_contents($chemin);
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu) ?? $contenu;
        if (! mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }
        $premiere = strtok($contenu, "\n") ?: '';
        $separateur = substr_count($premiere, ';') >= substr_count($premiere, ',') ? ';' : ',';

        $flux = fopen('php://temp', 'r+');
        if ($flux === false) {
            return [];
        }
        fwrite($flux, $contenu);
        rewind($flux);
        $lignes = [];
        while (($ligne = fgetcsv($flux, null, $separateur, '"', '')) !== false) {
            $lignes[] = array_map(fn ($v) => trim((string) $v), $ligne);
        }
        fclose($flux);

        return $lignes;
    }

    /** @return list<list<string>> */
    private function xlsx(string $chemin): array
    {
        $zip = new ZipArchive;
        if ($zip->open($chemin) !== true) {
            throw ValidationException::withMessages(['fichier' => 'Le classeur Excel est illisible.']);
        }
        $partages = [];
        $xmlPartages = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($xmlPartages)) {
            foreach ($this->xml($xmlPartages)->si as $si) {
                $partages[] = $this->texte($si);
            }
        }
        $feuille = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if (! is_string($feuille)) {
            throw ValidationException::withMessages(['fichier' => 'Le classeur Excel ne contient pas de feuille lisible.']);
        }

        $lignes = [];
        foreach ($this->xml($feuille)->sheetData->row ?? [] as $row) {
            $ligne = [];
            foreach ($row->c as $c) {
                $reference = (string) $c['r'];
                $colonne = $this->colonne(preg_replace('/\d+/', '', $reference) ?? 'A');
                $type = (string) $c['t'];
                $valeur = match ($type) {
                    's' => $partages[(int) $c->v] ?? '',
                    'inlineStr' => $this->texte($c->is),
                    default => (string) $c->v,
                };
                $ligne[$colonne] = trim($valeur);
            }
            if ($ligne === []) {
                continue;
            }
            $complete = [];
            for ($i = 0, $n = max(array_keys($ligne)); $i <= $n; $i++) {
                $complete[] = $ligne[$i] ?? '';
            }
            $lignes[] = $complete;
        }

        return $lignes;
    }

    private function xml(string $contenu): SimpleXMLElement
    {
        if (str_contains($contenu, '<!DOCTYPE')) {
            throw ValidationException::withMessages(['fichier' => 'Le classeur Excel contient une déclaration non admise.']);
        }
        $xml = simplexml_load_string($contenu, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($xml === false) {
            throw ValidationException::withMessages(['fichier' => 'Le classeur Excel est illisible.']);
        }

        return $xml;
    }

    private function texte(?SimpleXMLElement $element): string
    {
        if ($element === null) {
            return '';
        }
        if (isset($element->t)) {
            return (string) $element->t;
        }
        $texte = '';
        foreach ($element->r as $r) {
            $texte .= (string) $r->t;
        }

        return $texte;
    }

    /** « A » → 0, « AB » → 27. */
    private function colonne(string $lettres): int
    {
        $n = 0;
        foreach (str_split(strtoupper($lettres)) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return max(0, $n - 1);
    }
}
