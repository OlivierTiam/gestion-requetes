<?php
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Properties;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Classeur Excel des statistiques : une feuille « Résumé » puis une feuille par répartition,
 * chacune avec son graphique Excel natif (modifiable dans Excel). Pas de graphique pour un tableau vide.
 */
final class StatistiquesExporter
{
    private const DIMENSIONS = [
        'matiere' => ['Par matière', 'Matière', 'Requêtes par matière'],
        'motif' => ['Par motif', 'Motif', 'Requêtes par motif'],
        'filiere' => ['Par filière', 'Filière', 'Requêtes par filière'],
        'niveau' => ['Par niveau', 'Niveau', 'Requêtes par niveau'],
        'type_evaluation' => ["Par type d'évaluation", "Type d'évaluation", "Requêtes par type d'évaluation"],
    ];
    /** Mêmes couleurs que la page : gris, bleu, vert, rouge (Bootstrap). */
    private const COULEURS_STATUT = ['En attente' => '6C757D', 'En cours' => '0D6EFD', 'Acceptée' => '198754', 'Rejetée' => 'DC3545'];

    public static function nomFichier(): string
    {
        return 'statistiques_' . date('Y-m-d') . '.xlsx';
    }

    private const EVOLUTION = [
        'jour' => ['Jour', 'Requêtes déposées par jour'],
        'semaine' => ['Semaine', 'Requêtes déposées par semaine'],
        'mois' => ['Mois', 'Requêtes déposées par mois'],
    ];

    /**
     * @param list<string> $libellesFiltres ex. ['Filière : Informatique'] ; vide = toutes les requêtes
     * @param string       $par             granularité de l'évolution : auto, jour, semaine ou mois
     */
    public static function versXlsx(Statistiques $stats, array $libellesFiltres, string $cheminSortie, string $par = 'auto'): void
    {
        $classeur = new Spreadsheet();
        self::resume($classeur->getActiveSheet(), $stats, $libellesFiltres);

        foreach (self::DIMENSIONS as $colonne => [$titre, $entete, $titreGraphique]) {
            $lignes = array_map(fn(array $l) => [
                $l['valeur'], $l['total'], $l['acceptees'], $l['rejetees'], $l['ouvertes'], $l['taux'], $l['gain_moyen'],
            ], $stats->parDimension($colonne));
            $feuille = $classeur->createSheet();
            self::tableau($feuille, $titre,
                [$entete, 'Requêtes', 'Acceptées', 'Rejetées', 'Non traitées', "Taux d'acceptation (%)", 'Gain moyen (points)'],
                $lignes, [6 => '0.0', 7 => '0.00']);
            // barres horizontales empilées : acceptées / rejetées / non traitées pour chaque valeur
            self::graphique($feuille, $titreGraphique, count($lignes), ['C' => '198754', 'D' => 'DC3545', 'E' => '6C757D'],
                DataSeries::TYPE_BARCHART, DataSeries::GROUPING_STACKED, DataSeries::DIRECTION_BAR, 'I2',
                (int) max(array_column($lignes, 1) ?: [0]));
        }

        $evolution = $stats->evolution($par);
        [$entete, $titreGraphique] = self::EVOLUTION[$evolution['par']];
        $lignes = array_map(fn(array $c) => [$c['libelle'], $c['total']], $evolution['colonnes']);
        $feuille = $classeur->createSheet();
        self::tableau($feuille, 'Évolution', [$entete, 'Requêtes déposées'], $lignes);
        self::graphique($feuille, $titreGraphique, count($lignes), ['B' => '0D6EFD'],
            DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, DataSeries::DIRECTION_COL, 'D2',
            (int) max(array_column($lignes, 1) ?: [0]));

        $retard = array_map(fn(array $r) => [
            $r['numero'], Date::PHPToExcel(new DateTime($r['date_depot'])), $r['matricule'], $r['nom'], $r['prenom'],
            $r['matiere'], $r['statut'], $r['jours'],
        ], $stats->enRetard());
        self::tableau($classeur->createSheet(), 'En retard',
            ['Numéro', 'Déposée le', 'Matricule', 'Nom', 'Prénom', 'Matière', 'Statut', "Jours d'attente"],
            $retard, [2 => 'dd/mm/yyyy']);

        $classeur->setActiveSheetIndex(0);
        $ecrivain = new Xlsx($classeur);
        $ecrivain->setIncludeCharts(true);
        $ecrivain->save($cheminSortie);
        $classeur->disconnectWorksheets();
    }

    private static function resume(Worksheet $f, Statistiques $stats, array $libellesFiltres): void
    {
        $f->setTitle('Résumé');
        $r = $stats->resume();
        $lignes = [
            ['Statistiques des requêtes', null],
            ['Édité le', date('d/m/Y')],
            ['Période (date de dépôt)', $stats->periode()->libelle()],
            ['Filtres', $libellesFiltres ? implode(' · ', $libellesFiltres) : 'Toutes les requêtes'],
            [null, null],
            ['Requêtes', $r['total']],
        ];
        $ligneTotal = count($lignes); // ligne « Requêtes » ; les statuts suivent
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
        $f->getStyle('A' . $ligneTotal . ':A' . count($lignes))->getFont()->setBold(true);
        $f->getColumnDimension('A')->setAutoSize(true);
        $f->getColumnDimension('B')->setAutoSize(true);

        if ($r['total'] > 0) {
            // camembert des statuts : une ligne par statut sous « Requêtes », dans l'ordre de Referentiel::STATUTS
            $n = count($r['par_statut']);
            $plage = fn(string $col) => '$' . $col . '$' . ($ligneTotal + 1) . ':$' . $col . '$' . ($ligneTotal + $n);
            $serie = new DataSeries(
                DataSeries::TYPE_PIECHART, null, [0],
                [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, self::ref('Résumé', '$A$' . $ligneTotal), null, 1)],
                [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, self::ref('Résumé', $plage('A')), null, $n)],
                [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, self::ref('Résumé', $plage('B')), null, $n,
                    [], null, array_values(self::COULEURS_STATUT))]
            );
            $graphique = new Chart('statuts', new Title('Répartition par statut'), new Legend(Legend::POSITION_RIGHT, null, false),
                new PlotArea(null, [$serie]));
            $graphique->setTopLeftPosition('D2');
            $graphique->setBottomRightPosition('K18');
            $f->addChart($graphique);
        }
    }

    /**
     * Ajoute un graphique dont les catégories sont en colonne A (lignes 2 à $nb + 1) et les séries
     * dans les colonnes données (en-tête de colonne = nom de la série).
     *
     * @param array<string, string> $series lettre de colonne => couleur RVB
     */
    private static function graphique(
        Worksheet $f, string $titre, int $nb, array $series,
        string $type, string $groupement, string $direction, string $coin, int $maxValeur
    ): void {
        if ($nb === 0) {
            return;
        }
        $feuille = $f->getTitle();
        $fin = $nb + 1;
        $noms = $valeurs = [];
        foreach ($series as $col => $couleur) {
            $noms[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, self::ref($feuille, '$' . $col . '$1'), null, 1);
            $valeurs[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, self::ref($feuille, '$' . $col . '$2:$' . $col . '$' . $fin),
                null, $nb, [], null, $couleur);
        }
        $categories = [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, self::ref($feuille, '$A$2:$A$' . $fin), null, $nb)];
        $serie = new DataSeries($type, $groupement, range(0, count($series) - 1), $noms, $categories, $valeurs);
        $serie->setPlotDirection($direction);
        $legende = count($series) > 1 ? new Legend(Legend::POSITION_BOTTOM, null, false) : null;
        // axe des nombres : on compte des requêtes, donc des entiers (pas de 0,2 / 0,4…)
        $axeValeurs = new Axis();
        $axeValeurs->setAxisNumberProperties('0');
        $axeValeurs->setAxisOptionsProperties(
            Properties::AXIS_LABELS_NEXT_TO, null,
            $direction === DataSeries::DIRECTION_BAR ? Properties::HORIZONTAL_CROSSES_MAXIMUM : null,
            null, null, null, null, null, $maxValeur <= 10 ? 1 : null // pas de minimum : PhpSpreadsheet écrit <c:min> avant <c:orientation>, ce qu'Excel refuse
        );
        $axeCategories = null;
        if ($direction === DataSeries::DIRECTION_BAR) {
            // barres horizontales : Excel dessine la 1re ligne en bas ; on inverse l'axe des catégories pour garder
            // l'ordre du tableau (la valeur la plus fréquente en haut) ; l'axe des nombres reste en bas (crosses = max).
            $axeCategories = new Axis();
            $axeCategories->setAxisOptionsProperties(Properties::AXIS_LABELS_NEXT_TO, null, null, Properties::ORIENTATION_REVERSED);
        }
        $graphique = new Chart('graphique', new Title($titre), $legende, new PlotArea(null, [$serie]),
            true, DataSeries::DEFAULT_EMPTY_AS, null, null, $axeCategories, $axeValeurs);
        // hauteur proportionnelle au nombre de barres (barres horizontales), au moins 16 lignes
        $hauteur = $direction === DataSeries::DIRECTION_BAR ? max(16, (int) ceil($nb * 1.6) + 6) : 16;
        [$col, $ligne] = Coordinate::coordinateFromString($coin);
        $graphique->setTopLeftPosition($coin);
        $graphique->setBottomRightPosition(Coordinate::stringFromColumnIndex(Coordinate::columnIndexFromString($col) + 9) . ((int) $ligne + $hauteur));
        $f->addChart($graphique);
    }

    /** Référence de plage avec le nom de feuille entre apostrophes (apostrophes internes doublées). */
    private static function ref(string $feuille, string $plage): string
    {
        return "'" . str_replace("'", "''", $feuille) . "'!" . $plage;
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
