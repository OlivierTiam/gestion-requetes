<?php
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function fr_tmp(string $contenu, string $ext = 'csv'): string
{
    $p = sys_get_temp_dir() . '/fr_' . uniqid() . '.' . $ext;
    file_put_contents($p, $contenu);
    return $p;
}

function fr_exception(callable $f): ?ImportException
{
    try {
        $f();
    } catch (ImportException $e) {
        return $e;
    }
    return null;
}

function test_csv_excel_fr_ansi_accents(): void
{
    $lignes = FileReader::read(__DIR__ . '/fixtures/excel_fr_ansi.csv', 'excel_fr_ansi.csv');
    assert_eq(4, count($lignes), 'en-tête + 3 lignes');
    assert_eq(18, count($lignes[1]), '18 colonnes');
    assert_eq('Prénom', $lignes[1][4], 'en-tête accentué');
    assert_eq('Génie Civil', $lignes[2][5], 'Génie');
    assert_eq('Écriture', $lignes[2][9], 'Écriture');
    assert_eq('Hélène', $lignes[2][4], 'Hélène');
    assert_eq('Erreur de calcul', $lignes[2][11], 'motif sous son en-tête');
    assert_eq('12,5', $lignes[2][13], 'note initiale avec virgule intacte');
    assert_eq('Acceptée', $lignes[2][15], 'statut');
    assert_eq('Rattrapage', $lignes[4][10], 'type');
}

function test_csv_bom_virgule(): void
{
    $lignes = FileReader::read(__DIR__ . '/fixtures/utf8_bom_virgule.csv', 'x.csv');
    assert_eq('Numéro', $lignes[1][0], 'premier en-tête sans BOM');
    assert_eq(['REQ-2026-0002', 'M002', 'Martin, Jr'], $lignes[3], 'virgule entre guillemets');
}

function test_separateur_point_virgule_avec_virgules_dans_notes(): void
{
    assert_eq(';', FileReader::detectSeparator("12,5;Examen\n13,5;TP\n"), 'séparateur');
    $p = fr_tmp("Note;Type\n12,5;Examen\n");
    $lignes = FileReader::read($p, 'a.csv');
    unlink($p);
    assert_eq(['12,5', 'Examen'], $lignes[2], '2 colonnes');
}

function test_detect_separateur_tab_pipe_et_repli(): void
{
    assert_eq("\t", FileReader::detectSeparator("a\tb\tc\n1\t2\t3\n"), 'tab');
    assert_eq('|', FileReader::detectSeparator("a|b\n1|2\n"), 'pipe');
    assert_eq(',', FileReader::detectSeparator("a,b,c\n\"1,5\",2,3\n"), 'virgule, guillemets ignorés');
    assert_eq(';', FileReader::detectSeparator("abc\ndef\n"), 'repli');
}

function test_detect_encoding(): void
{
    assert_eq('UTF-8', FileReader::detectEncoding("\xEF\xBB\xBFabc"), 'BOM');
    assert_eq('UTF-8', FileReader::detectEncoding('Écriture'), 'UTF-8 valide');
    assert_eq('Windows-1252', FileReader::detectEncoding("\xC9criture"), 'ANSI');
}

function test_cles_numero_ligne_origine(): void
{
    $p = fr_tmp("a;b\n\n  ;  \nc;d\r\n\r\ne;f");
    $lignes = FileReader::read($p, 'a.csv');
    unlink($p);
    assert_eq([1, 4, 6], array_keys($lignes), 'clés');
    assert_eq(['e', 'f'], $lignes[6], 'dernière ligne');
}

function test_csv_fins_de_ligne_et_retour_ligne_entre_guillemets(): void
{
    $p = fr_tmp("a;b\rc;\"x\ny\"\r1;2");
    $lignes = FileReader::read($p, 'a.csv');
    unlink($p);
    assert_eq(['c', "x\ny"], $lignes[2], 'multiligne');
    assert_eq(['1', '2'], $lignes[4], 'après le champ multiligne');
}

function test_cellules_internes_vides_conservees(): void
{
    $p = fr_tmp("a;b;c\n1;;3\n");
    $lignes = FileReader::read($p, 'a.csv');
    unlink($p);
    assert_eq(['1', '', '3'], $lignes[2], 'colonnes alignées');
}

function test_xlsx_date_et_nombre(): void
{
    $ss = new Spreadsheet();
    $f = $ss->getActiveSheet();
    $f->setCellValue('A1', 'Date');
    $f->setCellValue('B1', 'Note');
    $f->setCellValue('A3', Date::PHPToExcel(new DateTime('2026-11-03')));
    $f->getStyle('A3')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DDMMYYYY);
    $f->setCellValue('B3', 12.5);
    $f->setCellValue('C3', 15);
    $p = sys_get_temp_dir() . '/fr_' . uniqid() . '.xlsx';
    (new Xlsx($ss))->save($p);
    try {
        $lignes = FileReader::read($p, 'test.xlsx');
    } finally {
        unlink($p);
    }
    assert_eq([1, 3], array_keys($lignes), 'numéros de ligne de la feuille');
    assert_eq('2026-11-03', $lignes[3][0], 'date');
    assert_eq('12.5', $lignes[3][1], 'décimal');
    assert_eq('15', $lignes[3][2], 'entier');
}

function test_fichier_vide_exception(): void
{
    $e = fr_exception(fn() => FileReader::read(__DIR__ . '/fixtures/vide.csv', 'vide.csv'));
    assert_true($e !== null, 'exception attendue');
    assert_eq('Le fichier est vide.', $e->getMessage());
    $p = fr_tmp("\n ;\n\n");
    $e = fr_exception(fn() => FileReader::read($p, 'blanc.csv'));
    unlink($p);
    assert_true($e !== null, 'lignes blanches = vide');
}

function test_extension_pdf_exception(): void
{
    $p = fr_tmp('%PDF-1.4', 'pdf');
    $e = fr_exception(fn() => FileReader::read($p, 'doc.pdf'));
    unlink($p);
    assert_true($e !== null, 'exception attendue');
    assert_eq('Format de fichier non pris en charge : .pdf (formats acceptés : xlsx, xls, csv, txt).', $e->getMessage());
}

function test_binaire_renomme_xlsx_exception(): void
{
    $p = fr_tmp('%PDF-1.4 ' . random_bytes(200), 'xlsx');
    $e = fr_exception(fn() => FileReader::read($p, 'faux.xlsx'));
    unlink($p);
    assert_true($e !== null, 'exception attendue');
    assert_eq('Impossible de lire le fichier Excel.', $e->getMessage());
}

function test_fichier_introuvable_exception(): void
{
    $e = fr_exception(fn() => FileReader::read(sys_get_temp_dir() . '/nexiste_pas.csv', 'a.csv'));
    assert_true($e !== null, 'exception attendue');
}

function test_binaire_renomme_csv_exception(): void
{
    foreach (['csv', 'txt'] as $ext) {
        $p = fr_tmp("%PDF-1.4\n1 0 obj\0\0 stream\xFF\xFE", $ext);
        $e = fr_exception(fn() => FileReader::read($p, 'faux.' . $ext));
        unlink($p);
        assert_true($e !== null, "exception attendue pour .$ext");
        assert_eq("Le fichier n'est pas un fichier texte CSV valide.", $e->getMessage());
    }
}

function test_separateur_tolerant_titre_et_ligne_irreguliere(): void
{
    assert_eq(',', FileReader::detectSeparator("Liste des requêtes\nNom,Note,Type\nA,1,X\nB,2,Y\n"), 'titre au-dessus');
    assert_eq(',', FileReader::detectSeparator("Nom,Note,Type\nA,1,X\nB,2,Y,Z\nC,3,X\n"), 'ligne irrégulière');
    assert_eq("\t", FileReader::detectSeparator("Titre\nA\tB\tC\n1\t2\t3\n4\t5\t6\n"), 'tabulation avec titre');
}

function test_espace_insecable_nettoye(): void
{
    $nbsp = "\xC2\xA0";
    $p = fr_tmp("a;b\n$nbsp;$nbsp\n{$nbsp}x$nbsp;y\n");
    $lignes = FileReader::read($p, 'a.csv');
    unlink($p);
    assert_eq([1, 3], array_keys($lignes), 'ligne NBSP seule retirée');
    assert_eq(['x', 'y'], $lignes[3], 'NBSP rogné');
}
