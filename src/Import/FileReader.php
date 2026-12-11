<?php
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Lit un fichier xlsx/xls/csv/txt et renvoie des lignes de chaînes UTF-8. */
class FileReader
{
    private const EXTENSIONS = ['xlsx', 'xls', 'csv', 'txt'];
    private const SEPARATEURS = [';', ',', "\t", '|'];

    /**
     * @return array<int, list<string>> lignes indexées par leur numéro d'origine (1-based),
     *                                  lignes entièrement vides retirées
     * @throws ImportException
     */
    public static function read(string $chemin, string $nomOriginal): array
    {
        $ext = strtolower(pathinfo($nomOriginal, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONS, true)) {
            throw new ImportException('Format de fichier non pris en charge : .' . $ext
                . ' (formats acceptés : ' . implode(', ', self::EXTENSIONS) . ').');
        }
        if (!is_file($chemin) || !is_readable($chemin)) {
            throw new ImportException('Impossible de lire le fichier.');
        }

        $lignes = in_array($ext, ['xlsx', 'xls'], true)
            ? self::readExcel($chemin)
            : self::readCsv($chemin);

        if ($lignes === []) {
            throw new ImportException('Le fichier est vide.');
        }
        return $lignes;
    }

    /** 'UTF-8' (BOM ou UTF-8 valide) sinon 'Windows-1252'. */
    public static function detectEncoding(string $octets): string
    {
        if (str_starts_with($octets, "\xEF\xBB\xBF") || mb_check_encoding($octets, 'UTF-8')) {
            return 'UTF-8';
        }
        return 'Windows-1252';
    }

    /**
     * Séparateur donnant le plus de colonnes (>= 2), constant sur les 10 premières lignes non vides.
     * Repli : ';'.
     */
    public static function detectSeparator(string $texte): string
    {
        $texte = self::normaliser(self::retirerBom($texte));
        $meilleur = ';';
        $max = 1;
        foreach (self::SEPARATEURS as $sep) {
            $nb = self::colonnesConstantes($texte, $sep);
            if ($nb > $max) {
                $max = $nb;
                $meilleur = $sep;
            }
        }
        return $meilleur;
    }

    /** Nombre de colonnes si constant sur les 10 premières lignes non vides, sinon 0. */
    private static function colonnesConstantes(string $texte, string $sep): int
    {
        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $texte);
        rewind($flux);
        $nb = null;
        $vues = 0;
        while ($vues < 10 && ($champs = fgetcsv($flux, null, $sep, '"', '')) !== false) {
            if (self::ligneVide($champs)) {
                continue;
            }
            $vues++;
            if ($nb === null) {
                $nb = count($champs);
            } elseif ($nb !== count($champs)) {
                fclose($flux);
                return 0;
            }
        }
        fclose($flux);
        return $nb ?? 0;
    }

    private static function readCsv(string $chemin): array
    {
        $octets = file_get_contents($chemin);
        if ($octets === false) {
            throw new ImportException('Impossible de lire le fichier.');
        }
        if (self::detectEncoding($octets) === 'Windows-1252') {
            $octets = mb_convert_encoding($octets, 'UTF-8', 'Windows-1252');
        }
        $texte = self::normaliser(self::retirerBom($octets));
        $sep = self::detectSeparator($texte);

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $texte);
        rewind($flux);
        $lignes = [];
        $numero = 1;
        $debut = 0;
        while (($champs = fgetcsv($flux, null, $sep, '"', '')) !== false) {
            $fin = ftell($flux);
            if (!self::ligneVide($champs)) {
                $lignes[$numero] = array_map(fn($c) => trim((string)$c), $champs);
            }
            // Un champ entre guillemets peut s'étendre sur plusieurs lignes du fichier.
            $numero += substr_count($texte, "\n", $debut, $fin - $debut);
            $debut = $fin;
        }
        fclose($flux);
        return $lignes;
    }

    private static function readExcel(string $chemin): array
    {
        try {
            $classeur = IOFactory::load($chemin, 0, [IOFactory::READER_XLSX, IOFactory::READER_XLS]);
            $feuille = $classeur->getSheet(0);
            $maxLigne = $feuille->getHighestDataRow();
            $maxCol = Coordinate::columnIndexFromString($feuille->getHighestDataColumn());
            $lignes = [];
            for ($r = 1; $r <= $maxLigne; $r++) {
                $ligne = [];
                for ($c = 1; $c <= $maxCol; $c++) {
                    $ligne[] = $feuille->cellExists([$c, $r]) ? self::valeurCellule($feuille->getCell([$c, $r])) : '';
                }
                if (!self::ligneVide($ligne)) {
                    $lignes[$r] = $ligne;
                }
            }
            $classeur->disconnectWorksheets();
            return $lignes;
        } catch (\Throwable $e) {
            throw new ImportException('Impossible de lire le fichier Excel.', 0, $e);
        }
    }

    private static function valeurCellule(Cell $cellule): string
    {
        $v = $cellule->isFormula() ? $cellule->getCalculatedValue() : $cellule->getValue();
        if ($v === null) {
            return '';
        }
        if (is_int($v) || is_float($v)) {
            if (Date::isDateTime($cellule)) {
                return Date::excelToDateTimeObject($v)->format('Y-m-d');
            }
            return is_int($v) ? (string)$v : rtrim(rtrim(number_format($v, 10, '.', ''), '0'), '.');
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        return trim($cellule->getFormattedValue());
    }

    private static function retirerBom(string $s): string
    {
        return str_starts_with($s, "\xEF\xBB\xBF") ? substr($s, 3) : $s;
    }

    private static function normaliser(string $s): string
    {
        return str_replace(["\r\n", "\r"], "\n", $s);
    }

    private static function ligneVide(array $champs): bool
    {
        foreach ($champs as $c) {
            if (trim((string)$c) !== '') {
                return false;
            }
        }
        return true;
    }
}
