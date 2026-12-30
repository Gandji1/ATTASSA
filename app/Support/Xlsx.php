<?php

namespace App\Support;

use ZipArchive;

/**
 * Classeur Excel (.xlsx) d'une feuille, sans dépendance : une ligne d'en-têtes en gras puis les données.
 * Les lignes sont écrites au fil de l'eau (mémoire constante). Tout est saisi comme du texte : un numéro de
 * téléphone reste intact et aucune valeur n'est interprétée comme une formule.
 */
final class Xlsx
{
    /** Écrit le classeur dans un fichier temporaire et en renvoie le chemin. */
    public static function ecrire(array $entetes, array $largeurs, iterable $lignes, string $feuille = 'Feuille 1'): string
    {
        $xml = tempnam(sys_get_temp_dir(), 'xls');
        $h = fopen($xml, 'w');
        fwrite($h, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
        foreach (array_values($largeurs) as $i => $l) fwrite($h, '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$l.'" customWidth="1"/>');
        fwrite($h, '</cols><sheetData>');
        fwrite($h, self::ligne($entetes, 1));
        foreach ($lignes as $ligne) fwrite($h, self::ligne($ligne, 0));
        fwrite($h, '</sheetData></worksheet>');
        fclose($h);

        $fichier = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($fichier, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $tete = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->addFromString('[Content_Types].xml', $tete.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $tete.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $tete.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="'.$rel.'"><sheets><sheet name="'.self::echappe(mb_substr($feuille, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $tete.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $tete.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            .'<cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->addFile($xml, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($xml);

        return $fichier;
    }

    private static function ligne(array $cellules, int $style): string
    {
        $x = '<row>';
        foreach ($cellules as $c) $x .= '<c t="inlineStr" s="'.$style.'"><is><t xml:space="preserve">'.self::echappe((string) $c).'</t></is></c>';

        return $x.'</row>';
    }

    private static function echappe(string $t): string
    {
        // Les caractères de contrôle rendent le fichier illisible pour Excel
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', mb_scrub($t, 'UTF-8'));

        return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
