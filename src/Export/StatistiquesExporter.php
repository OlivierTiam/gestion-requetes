<?php
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Classeur Excel des statistiques : une feuille « Résumé » puis une feuille par répartition. */
final class StatistiquesExporter
{
    private const DIMENSIONS = [
        'matiere' => ['Par matière', 'Matière'],
        'motif' => ['Par motif', 'Motif'],
        'filiere' => ['Par filière', 'Filière'],
        'niveau' => ['Par niveau', 'Niveau'],
        'type_evaluation' => ["Par type d'évaluation", "Type d'évaluation"],
    ];

    public static function nomFichier(): string
    {
        return 'statistiques_' . date('Y-m-d') . '.xlsx';
    }

    /** @param list<string> $libellesFiltres ex. ['Filière : Informatique'] ; vide = toutes les requêtes */
    public static function versXlsx(Statistiques $stats, array $libellesFiltres, string $cheminSortie): void
    {
        $classeur = new Spreadsheet();
        self::resume($classeur->getActiveSheet(), $stats, $libellesFiltres);

        foreach (self::DIMENSIONS as $colonne => [$titre, $entete]) {
            $lignes = array_map(fn(array $l) => [
                $l['valeur'], $l['total'], $l['acceptees'], $l['rejetees'], $l['ouvertes'], $l['taux'], $l['gain_moyen'],
            ], $stats->parDimension($colonne));
            self::tableau($classeur->createSheet(), $titre,
                [$entete, 'Requêtes', 'Acceptées', 'Rejetées', 'Non traitées', "Taux d'acceptation (%)", 'Gain moyen (points)'],
                $lignes, [6 => '0.0', 7 => '0.00']);
        }

        self::tableau($classeur->createSheet(), 'Par mois', ['Mois', 'Requêtes déposées'],
            array_map(fn(array $m) => [fmt_mois($m['mois']), $m['total']], $stats->parMois()));

        $retard = array_map(fn(array $r) => [
            $r['numero'], Date::PHPToExcel(new DateTime($r['date_depot'])), $r['matricule'], $r['nom'], $r['prenom'],
            $r['matiere'], $r['statut'], $r['jours'],
        ], $stats->enRetard());
        self::tableau($classeur->createSheet(), 'En retard',
            ['Numéro', 'Déposée le', 'Matricule', 'Nom', 'Prénom', 'Matière', 'Statut', "Jours d'attente"],
            $retard, [2 => 'dd/mm/yyyy']);

        $classeur->setActiveSheetIndex(0);
        (new Xlsx($classeur))->save($cheminSortie);
        $classeur->disconnectWorksheets();
    }

    private static function resume(Worksheet $f, Statistiques $stats, array $libellesFiltres): void
    {
        $f->setTitle('Résumé');
        $r = $stats->resume();
        $lignes = [
            ['Statistiques des requêtes', null],
            ['Édité le', date('d/m/Y')],
            ['Filtres', $libellesFiltres ? implode(' · ', $libellesFiltres) : 'Toutes les requêtes'],
            [null, null],
            ['Requêtes', $r['total']],
        ];
        foreach ($r['par_statut'] as $statut => $n) {
            $lignes[] = [$statut, $n];
        }
        array_push($lignes,
            ["Taux d'acceptation (%)", $r['taux_acceptation']],
            ['Gain moyen (points)', $r['gain_moyen']],
            ['Passent la moyenne (de moins de 10 à 10 ou plus)', $r['passes_moyenne']],
            ['Délai moyen de traitement (jours)', $r['delai_moyen']],
            ['En retard (plus de ' . $stats->seuilRetard() . ' jours)', $r['en_retard']],
        );
        foreach ($lignes as $i => [$label, $valeur]) {
            if ($label !== null) {
                $f->setCellValueExplicit([1, $i + 1], $label, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
            if ($valeur !== null) {
                $f->setCellValue([2, $i + 1], $valeur);
            }
        }
        $f->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $f->getStyle('A5:A' . count($lignes))->getFont()->setBold(true);
        $f->getColumnDimension('A')->setAutoSize(true);
        $f->getColumnDimension('B')->setAutoSize(true);
    }

    /**
     * @param list<list<mixed>>  $lignes
     * @param array<int, string> $formats numéro de colonne (1 = A) => format de nombre
     */
    private static function tableau(Worksheet $f, string $titre, array $entetes, array $lignes, array $formats = []): void
    {
        $f->setTitle($titre);
        $f->fromArray($entetes, null, 'A1');
        foreach ($lignes as $i => $ligne) {
            foreach ($ligne as $c => $valeur) {
                if ($valeur === null) {
                    continue;
                }
                $cellule = $f->getCell([$c + 1, $i + 2]);
                is_string($valeur)
                    ? $cellule->setValueExplicit($valeur, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING)
                    : $cellule->setValue($valeur);
            }
        }
        $nbLignes = count($lignes) + 1;
        foreach ($lignes === [] ? [] : $formats as $col => $format) {
            $lettre = Coordinate::stringFromColumnIndex($col);
            $f->getStyle("{$lettre}2:{$lettre}{$nbLignes}")->getNumberFormat()->setFormatCode($format);
        }
        $derniere = Coordinate::stringFromColumnIndex(count($entetes));
        $style = $f->getStyle("A1:{$derniere}1");
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        for ($c = 1; $c <= count($entetes); $c++) {
            $f->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        $f->setAutoFilter("A1:{$derniere}" . $nbLignes);
        $f->freezePane('A2');
    }
}
