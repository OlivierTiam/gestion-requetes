<?php
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Écrit des requêtes (lignes de RequeteRepository) en .xlsx ou .csv, relisibles par l'import. */
class Exporter
{
    private const CHAMPS_DATE = ['date_depot', 'date_traitement'];
    private const CHAMPS_NOTE = ['note_initiale', 'note_finale'];

    public static function nomFichier(string $ext, string $prefixe = 'requetes'): string
    {
        return $prefixe . '_' . date('Y-m-d') . '.' . $ext;
    }

    /** @param list<array<string, mixed>> $rows */
    public static function versXlsx(array $rows, string $cheminSortie): void
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Requêtes');

        $champs = array_keys(Referentiel::CHAMPS);
        foreach ($champs as $i => $champ) {
            $feuille->setCellValueExplicit([$i + 1, 1], Referentiel::CHAMPS[$champ]['label'], DataType::TYPE_STRING);
        }

        $ligne = 2;
        foreach ($rows as $row) {
            foreach ($champs as $i => $champ) {
                $valeur = $row[$champ] ?? null;
                if ($valeur === null || $valeur === '') {
                    continue;
                }
                $cellule = $feuille->getCell([$i + 1, $ligne]);
                if (in_array($champ, self::CHAMPS_NOTE, true) && is_numeric($valeur)) {
                    $cellule->setValueExplicit((float)$valeur, DataType::TYPE_NUMERIC);
                    $cellule->getStyle()->getNumberFormat()->setFormatCode('0.00');
                } elseif (in_array($champ, self::CHAMPS_DATE, true) && ($ts = strtotime((string)$valeur)) !== false) {
                    $cellule->setValueExplicit(Date::PHPToExcel(new DateTime(date("Y-m-d", $ts))), DataType::TYPE_NUMERIC);
                    $cellule->getStyle()->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                } else {
                    $cellule->setValueExplicit((string)$valeur, DataType::TYPE_STRING);
                }
            }
            $ligne++;
        }

        $derniere = Coordinate::stringFromColumnIndex(count($champs));
        $style = $feuille->getStyle("A1:{$derniere}1");
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');

        for ($c = 1; $c <= count($champs); $c++) {
            $feuille->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        $feuille->setAutoFilter("A1:{$derniere}" . max($ligne - 1, 1));
        $feuille->freezePane('A2');

        (new Xlsx($classeur))->save($cheminSortie);
        $classeur->disconnectWorksheets();
    }

    /** @param list<array<string, mixed>> $rows */
    public static function versCsv(array $rows, string $cheminSortie): void
    {
        $flux = fopen($cheminSortie, 'wb');
        if ($flux === false) {
            throw new RuntimeException("Impossible d'écrire le fichier d'export.");
        }
        fwrite($flux, "\xEF\xBB\xBF");
        // fputcsv() protège aussi les champs contenant des espaces ; on ne protège que le nécessaire.
        $ecrire = fn(array $champs) => fwrite($flux, implode(';', array_map(
            fn(string $c) => preg_match('/[;"\r\n]/', $c) ? '"' . str_replace('"', '""', $c) . '"' : $c,
            $champs
        )) . "\r\n");

        $champs = array_keys(Referentiel::CHAMPS);
        $ecrire(array_column(Referentiel::CHAMPS, 'label'));
        foreach ($rows as $row) {
            $ligne = [];
            foreach ($champs as $champ) {
                $valeur = $row[$champ] ?? null;
                if ($valeur === null || $valeur === '') {
                    $ligne[] = '';
                } elseif (in_array($champ, self::CHAMPS_NOTE, true) && is_numeric($valeur)) {
                    $ligne[] = number_format((float)$valeur, 2, ',', '');
                } elseif (in_array($champ, self::CHAMPS_DATE, true) && ($ts = strtotime((string)$valeur)) !== false) {
                    $ligne[] = date('d/m/Y', $ts);
                } else {
                    $ligne[] = (string)$valeur;
                }
            }
            $ecrire($ligne);
        }
        fclose($flux);
    }
}
