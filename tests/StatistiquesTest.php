<?php
const STATS_AUJOURDHUI = '2026-03-01';

/** Jeu de données : 6 requêtes, 2 matières, 2 filières. */
function stats_jeu(): RequeteRepository
{
    $repo = repo_vide();
    $c = fn(array $s) => $repo->create(requete_exemple($s));
    // Algorithmique (Informatique L2) : 2 acceptées, 1 rejetée, 1 en attente ancienne
    $c(['matricule' => 'A1', 'date_depot' => '2026-01-10', 'note_initiale' => '8', 'note_finale' => '11',
        'statut' => 'Acceptée', 'date_traitement' => '2026-01-20', 'motif' => 'Erreur de calcul']);
    $c(['matricule' => 'A2', 'date_depot' => '2026-01-12', 'note_initiale' => '12', 'note_finale' => '13',
        'statut' => 'Acceptée', 'date_traitement' => '2026-01-16', 'motif' => 'Erreur de saisie']);
    $c(['matricule' => 'A3', 'date_depot' => '2026-02-01', 'note_initiale' => '9',
        'statut' => 'Rejetée', 'date_traitement' => '2026-02-11', 'motif' => 'Erreur de calcul']);
    $c(['matricule' => 'A4', 'date_depot' => '2026-02-05', 'statut' => 'En attente', 'motif' => 'Note absente']); // 24 jours
    // Thermodynamique (Physique L3) : 1 en cours récente, 1 rejetée
    $c(['matricule' => 'B1', 'date_depot' => '2026-02-25', 'statut' => 'En cours', 'filiere' => 'Physique',
        'niveau' => 'L3', 'matiere' => 'Thermodynamique', 'type_evaluation' => 'TP', 'motif' => 'Autre']); // 4 jours
    $c(['matricule' => 'B2', 'date_depot' => '2026-02-20', 'statut' => 'Rejetée', 'date_traitement' => '2026-02-21',
        'filiere' => 'Physique', 'niveau' => 'L3', 'matiere' => 'Thermodynamique', 'type_evaluation' => 'TP',
        'motif' => 'Erreur de calcul']);
    return $repo;
}

function stats(array $filtres = []): Statistiques
{
    return new Statistiques(db(), $filtres, 15, STATS_AUJOURDHUI);
}

function test_stats_resume(): void
{
    stats_jeu();
    $r = stats()->resume();
    assert_eq(6, $r['total']);
    assert_eq(['En attente' => 1, 'En cours' => 1, 'Acceptée' => 2, 'Rejetée' => 2], $r['par_statut']);
    assert_eq(50.0, $r['taux_acceptation'], '2 acceptées sur 4 décidées');
    assert_eq(2.0, $r['gain_moyen'], '(3 + 1) / 2');
    assert_eq(1, $r['passes_moyenne'], '8 → 11 franchit 10, 12 → 13 non');
    assert_eq(6.25, $r['delai_moyen'], '(10 + 4 + 10 + 1) / 4');
    assert_eq(1, $r['en_retard'], 'seule A4 dépasse 15 jours');
}

function test_stats_resume_vide(): void
{
    repo_vide();
    $r = stats()->resume();
    assert_eq(0, $r['total']);
    assert_eq(null, $r['taux_acceptation']);
    assert_eq(null, $r['gain_moyen']);
    assert_eq(null, $r['delai_moyen']);
    assert_eq([], stats()->parDimension('matiere'));
}

function test_stats_par_matiere(): void
{
    stats_jeu();
    $m = stats()->parDimension('matiere');
    assert_eq(['Algorithmique', 'Thermodynamique'], array_column($m, 'valeur'), 'tri par nombre décroissant');
    assert_eq(['valeur' => 'Algorithmique', 'total' => 4, 'acceptees' => 2, 'rejetees' => 1, 'ouvertes' => 1,
        'taux' => 66.7, 'gain_moyen' => 2.0], $m[0]);
    assert_eq(0.0, $m[1]['taux']);
    assert_eq(null, $m[1]['gain_moyen']);
}

function test_stats_par_motif_et_dimension_refusee(): void
{
    stats_jeu();
    $m = stats()->parDimension('motif');
    assert_eq('Erreur de calcul', $m[0]['valeur']);
    assert_eq(3, $m[0]['total']);
    try {
        stats()->parDimension('nom; DROP TABLE requetes');
        assert_true(false, 'dimension non autorisée acceptée');
    } catch (InvalidArgumentException) {
    }
}

function test_stats_filtres(): void
{
    stats_jeu();
    $r = stats(['filiere' => 'Physique'])->resume();
    assert_eq(2, $r['total']);
    assert_eq(0.0, $r['taux_acceptation']);
    assert_eq(0, stats(['filiere' => 'Physique'])->resume()['en_retard']);
    assert_eq(4, stats(['niveau' => 'L2', 'semestre' => 'S3', 'annee_academique' => '2025-2026'])->resume()['total']);
    assert_eq(6, stats(['filiere' => '', 'q' => 'ignoré'])->resume()['total'], 'filtres vides ou inconnus ignorés');
}

function test_stats_par_mois_et_retard(): void
{
    stats_jeu();
    assert_eq([['mois' => '2026-01', 'total' => 2], ['mois' => '2026-02', 'total' => 4]], stats()->parMois());
    $retard = stats()->enRetard();
    assert_eq(1, count($retard));
    assert_eq('A4', $retard[0]['matricule']);
    assert_eq(24, $retard[0]['jours']);
}

function test_stats_export_xlsx(): void
{
    stats_jeu();
    $f = sys_get_temp_dir() . '/stats_' . bin2hex(random_bytes(4)) . '.xlsx';
    StatistiquesExporter::versXlsx(stats(['filiere' => 'Informatique']), ['Filière : Informatique'], $f);
    $c = \PhpOffice\PhpSpreadsheet\IOFactory::load($f);
    assert_eq(['Résumé', 'Par matière', 'Par motif', 'Par filière', 'Par niveau', "Par type d'évaluation", 'Par mois', 'En retard'],
        $c->getSheetNames());
    $resume = $c->getSheetByName('Résumé')->toArray(null, true, false);
    assert_true(in_array(['Filtres', 'Filière : Informatique'], $resume, true), 'filtres rappelés');
    assert_true(in_array(['Requêtes', 4], $resume, true), 'total filtré');
    assert_true(in_array(["Taux d'acceptation (%)", 66.7], $resume, true), 'taux');
    $matiere = $c->getSheetByName('Par matière')->toArray(null, true, false);
    assert_eq(['Matière', 'Requêtes', 'Acceptées', 'Rejetées', 'En cours', "Taux d'acceptation (%)", 'Gain moyen (points)'], $matiere[0]);
    assert_eq(['Algorithmique', 4, 2, 1, 1, 66.7, 2.0], $matiere[1]);
    $retard = $c->getSheetByName('En retard')->toArray(null, true, false);
    assert_eq('A4', $retard[1][2]);
    $c->disconnectWorksheets();
    unlink($f);
}
