<?php

namespace App\Support;

/**
 * Tableau en PDF (A4 paysage), sans dépendance et à mémoire constante : titre, en-têtes répétés sur chaque page,
 * une ligne par enregistrement, lignes alternées et numéro de page.
 */
final class PdfTableau
{
    private const L = 842, H = 595, MARGE = 28, LIGNE = 17, CORPS = 8;

    /**
     * @param array<string,int> $colonnes en-tête => largeur en points (786 au total)
     * @param iterable<array> $lignes    valeurs dans l'ordre des colonnes
     * @param int $total                 nombre de lignes (pour « Page x / y »)
     */
    public static function ecrire(string $titre, array $colonnes, iterable $lignes, int $total): string
    {
        $parPage = (int) floor((self::H - 2 * self::MARGE - 58) / self::LIGNE);
        $pages   = max(1, (int) ceil($total / $parPage));

        $fichier = tempnam(sys_get_temp_dir(), 'pdf');
        $h = fopen($fichier, 'w');
        fwrite($h, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");
        $positions = [];
        $objet = function (int $n, string $corps) use ($h, &$positions) {
            $positions[$n] = ftell($h);
            fwrite($h, "$n 0 obj\n$corps\nendobj\n");
        };
        // 1 catalogue, 2 arbre des pages, 3-4 polices ; puis une paire (page, contenu) par page
        $numeros = [];
        $page = 0;
        $tampon = [];
        $vider = function () use (&$tampon, &$page, &$numeros, $objet, $titre, $colonnes, $pages, $total) {
            $page++;
            $contenu = self::page($titre, $colonnes, $tampon, $page, max($pages, $page), $total);
            $n = 5 + ($page - 1) * 2;
            $numeros[] = $n;
            $objet($n, '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::L.' '.self::H.'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($n + 1).' 0 R >>');
            $objet($n + 1, '<< /Length '.strlen($contenu)." >>\nstream\n".$contenu."\nendstream");
            $tampon = [];
        };
        foreach ($lignes as $ligne) {
            $tampon[] = array_values($ligne);
            if (count($tampon) === $parPage) $vider();
        }
        if ($tampon || ! $page) $vider();

        $objet(1, '<< /Type /Catalog /Pages 2 0 R >>');
        $objet(2, '<< /Type /Pages /Count '.count($numeros).' /Kids ['.implode(' ', array_map(fn ($n) => "$n 0 R", $numeros)).'] >>');
        $objet(3, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $objet(4, '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        $xref = ftell($h);
        ksort($positions);
        $taille = max(array_keys($positions)) + 1;
        fwrite($h, "xref\n0 $taille\n0000000000 65535 f \n");
        for ($n = 1; $n < $taille; $n++) fwrite($h, sprintf("%010d 00000 n \n", $positions[$n] ?? 0));
        fwrite($h, "trailer\n<< /Size $taille /Root 1 0 R >>\nstartxref\n$xref\n%%EOF");
        fclose($h);

        return $fichier;
    }

    private static function page(string $titre, array $colonnes, array $lignes, int $page, int $pages, int $total): string
    {
        $largeur = array_sum($colonnes);
        $y = self::H - self::MARGE - 14;
        $c  = self::texte(self::MARGE, $y, 14, 'F2', $titre);
        $c .= self::texte(self::L - self::MARGE - 130, $y, 8, 'F1', "$total membres · Page $page / $pages");

        // En-têtes sur fond orange
        $y -= 30;
        $c .= "0.98 0.45 0.09 rg ".self::MARGE." ".($y - 5)." $largeur ".self::LIGNE." re f\n1 1 1 rg\n";
        $x = self::MARGE;
        foreach ($colonnes as $nom => $l) { $c .= self::texte($x + 4, $y, self::CORPS, 'F2', self::couper($nom, $l)); $x += $l; }
        $c .= "0 0 0 rg\n";

        foreach ($lignes as $i => $ligne) {
            $y -= self::LIGNE;
            if ($i % 2) $c .= "0.95 0.95 0.96 rg ".self::MARGE." ".($y - 5)." $largeur ".self::LIGNE." re f\n0 0 0 rg\n";
            $x = self::MARGE;
            foreach (array_values($colonnes) as $k => $l) { $c .= self::texte($x + 4, $y, self::CORPS, 'F1', self::couper((string) ($ligne[$k] ?? ''), $l)); $x += $l; }
            $c .= "0.85 0.85 0.87 RG 0.4 w ".self::MARGE." ".($y - 5)." m ".(self::MARGE + $largeur)." ".($y - 5)." l S\n";
        }

        return $c;
    }

    private static function couper(string $texte, int $largeur): string
    {
        $max = max(1, (int) floor(($largeur - 8) / (self::CORPS * 0.53)));

        return mb_strlen($texte) > $max ? mb_substr($texte, 0, $max - 1).'…' : $texte;
    }

    private static function texte(float $x, float $y, int $taille, string $police, string $texte): string
    {
        // Les polices standard ne connaissent que Windows-1252 : les lettres africaines sont rapprochées de leur base
        $texte = strtr($texte, ['ɛ' => 'e', 'Ɛ' => 'E', 'ɔ' => 'o', 'Ɔ' => 'O', 'ɖ' => 'd', 'Ɖ' => 'D', 'ŋ' => 'n', 'Ŋ' => 'N', 'ʋ' => 'v', 'ɣ' => 'g']);
        $octets = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $texte);
        if ($octets === false) $octets = mb_convert_encoding($texte, 'Windows-1252', 'UTF-8');

        return "BT /$police $taille Tf $x $y Td (".strtr($octets, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']).") Tj ET\n";
    }
}
