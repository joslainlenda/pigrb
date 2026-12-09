<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Export tabulaire sans dépendance : CSV pour Excel en français (BOM UTF-8, point-virgule) ou
 * classeur .xlsx minimal (une feuille, texte en chaînes en ligne, première ligne en gras et figée).
 */
final class Classeur
{
    /**
     * @param  list<string>  $entetes
     * @param  iterable<list<string|int|null>>  $lignes
     */
    public static function csv(array $entetes, iterable $lignes): string
    {
        $flux = fopen('php://temp', 'r+') ?: throw new RuntimeException('Flux temporaire indisponible.');
        fwrite($flux, "\u{FEFF}");
        fputcsv($flux, $entetes, ';', '"', '');
        foreach ($lignes as $ligne) {
            // Une cellule commençant par = + - @ serait interprétée comme une formule par le tableur.
            fputcsv($flux, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) === 1 ? "'".$v : $v, $ligne), ';', '"', '');
        }
        rewind($flux);
        $contenu = stream_get_contents($flux);
        fclose($flux);

        return $contenu === false ? '' : $contenu;
    }

    /**
     * @param  list<string>  $entetes
     * @param  iterable<list<string|int|null>>  $lignes
     */
    public static function xlsx(string $feuille, array $entetes, iterable $lignes): string
    {
        $donnees = self::ligne(1, $entetes, true);
        $n = 1;
        foreach ($lignes as $ligne) {
            $donnees .= self::ligne(++$n, $ligne, false);
        }

        $fichiers = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::xml(mb_substr($feuille, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>'.$donnees.'</sheetData></worksheet>',
        ];

        $chemin = tempnam(sys_get_temp_dir(), 'xlsx') ?: throw new RuntimeException('Fichier temporaire indisponible.');
        $zip = new ZipArchive;
        if ($zip->open($chemin, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Classeur impossible à créer.');
        }
        foreach ($fichiers as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();
        $contenu = file_get_contents($chemin);
        unlink($chemin);

        return $contenu === false ? '' : $contenu;
    }

    /** @param list<string|int|null> $valeurs */
    private static function ligne(int $n, array $valeurs, bool $gras): string
    {
        $cellules = '';
        $style = $gras ? ' s="1"' : '';
        foreach ($valeurs as $i => $v) {
            $ref = self::colonne($i).$n;
            $cellules .= is_int($v)
                ? "<c r=\"{$ref}\"{$style}><v>{$v}</v></c>"
                : "<c r=\"{$ref}\" t=\"inlineStr\"{$style}><is><t xml:space=\"preserve\">".self::xml($v).'</t></is></c>';
        }

        return "<row r=\"{$n}\">{$cellules}</row>";
    }

    private static function xml(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    private static function colonne(int $i): string
    {
        $lettres = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $lettres = chr(65 + ($i - 1) % 26).$lettres;
        }

        return $lettres;
    }
}
