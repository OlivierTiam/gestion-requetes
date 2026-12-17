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
    assert_eq(6.3, $r['delai_moyen'], '(10 + 4 + 10 + 1) / 4 = 6,25 arrondi à 0,1');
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

function test_stats_evolution_mensuelle_et_retard(): void
{
    stats_jeu();
    $e = stats()->evolution('mois');
    assert_eq('mois', $e['par']);
    assert_eq([['2026-01', 2], ['2026-02', 4]], array_map(fn($c) => [$c['cle'], $c['total']], $e['colonnes']));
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
    assert_eq(['Résumé', 'Par matière', 'Par motif', 'Par filière', 'Par niveau', "Par type d'évaluation", 'Évolution', 'En retard'],
        $c->getSheetNames());
    $resume = $c->getSheetByName('Résumé')->toArray(null, true, false);
    assert_true(in_array(['Filtres', 'Filière : Informatique'], $resume, true), 'filtres rappelés');
    assert_true(in_array(['Requêtes', 4], $resume, true), 'total filtré');
    assert_true(in_array(["Taux d'acceptation (%)", 66.7], $resume, true), 'taux');
    $matiere = $c->getSheetByName('Par matière')->toArray(null, true, false);
    assert_eq(['Matière', 'Requêtes', 'Acceptées', 'Rejetées', 'Non traitées', "Taux d'acceptation (%)", 'Gain moyen (points)'], $matiere[0]);
    assert_eq(['Algorithmique', 4, 2, 1, 1, 66.7, 2.0], $matiere[1]);
    $retard = $c->getSheetByName('En retard')->toArray(null, true, false);
    assert_eq('A4', $retard[1][2]);
    $c->disconnectWorksheets();
    unlink($f);
}

function test_stats_cas_limites(): void
{
    $repo = repo_vide();
    $c = fn(array $s) => $repo->create(requete_exemple($s));
    // seuil 15 jours au 2026-03-01 : 2026-02-14 = 15 j (pas en retard), 2026-02-13 = 16 j (en retard)
    $c(['matricule' => 'L15', 'date_depot' => '2026-02-14', 'statut' => 'En attente']);
    $c(['matricule' => 'L16', 'date_depot' => '2026-02-13', 'statut' => 'En cours']);
    // acceptées : note finale absente (exclue du gain), 10 → 12 (déjà la moyenne), 9 → 10 (passe), 14 → 12 (gain négatif)
    $c(['matricule' => 'N1', 'statut' => 'Acceptée', 'note_initiale' => '9', 'note_finale' => '', 'date_traitement' => '']);
    $c(['matricule' => 'N2', 'statut' => 'Acceptée', 'note_initiale' => '10', 'note_finale' => '12', 'date_depot' => '2026-01-01', 'date_traitement' => '2026-01-03']);
    $c(['matricule' => 'N3', 'statut' => 'Acceptée', 'note_initiale' => '9', 'note_finale' => '10', 'date_depot' => '2026-01-01', 'date_traitement' => '2026-01-05']);
    $c(['matricule' => 'N4', 'statut' => 'Acceptée', 'note_initiale' => '14', 'note_finale' => '12', 'date_depot' => '2026-01-01', 'date_traitement' => '2026-01-01']);
    // N1 : la règle « Acceptée remplit date_traitement » s'applique ; on la vide pour tester l'exclusion du délai
    db()->exec("UPDATE requetes SET date_traitement = NULL WHERE matricule = 'N1'");

    $r = stats()->resume();
    assert_eq(1, $r['en_retard'], '15 jours pile ne compte pas, 16 oui');
    assert_eq(['L16'], array_column(stats()->enRetard(), 'matricule'));
    assert_eq(round((2 + 1 - 2) / 3, 2), $r['gain_moyen'], 'note finale absente exclue, gain négatif compté');
    assert_eq(1, $r['passes_moyenne'], '9 → 10 compte, 10 → 12 non');
    assert_eq(2.0, $r['delai_moyen'], '(2 + 4 + 0) / 3, N1 sans date exclue');
}

function test_stats_export_vide(): void
{
    repo_vide();
    $f = sys_get_temp_dir() . '/stats_vide_' . bin2hex(random_bytes(4)) . '.xlsx';
    StatistiquesExporter::versXlsx(stats(), [], $f);
    $c = \PhpOffice\PhpSpreadsheet\IOFactory::load($f);
    assert_eq(8, $c->getSheetCount());
    assert_eq([['Matière', 'Requêtes', 'Acceptées', 'Rejetées', 'Non traitées', "Taux d'acceptation (%)", 'Gain moyen (points)']],
        $c->getSheetByName('Par matière')->toArray(null, true, false));
    $c->disconnectWorksheets();
    unlink($f);
}

function test_fmt_gain(): void
{
    assert_eq('+2,50', fmt_gain(2.5));
    assert_eq('0,00', fmt_gain(0.0));
    assert_eq('-1,00', fmt_gain(-1.0));
    assert_eq('—', fmt_gain(null));
}

/** @return array<string, list<string>> nom de feuille => titres des graphiques */
function stats_graphiques(string $fichier): array
{
    $lecteur = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
    $lecteur->setIncludeCharts(true);
    $c = $lecteur->load($fichier);
    $res = [];
    foreach ($c->getAllSheets() as $f) {
        foreach ($f->getChartCollection() as $g) {
            $res[$f->getTitle()][] = $g->getTitle()?->getCaptionText();
        }
    }
    $c->disconnectWorksheets();
    return $res;
}

function test_stats_export_graphiques(): void
{
    stats_jeu();
    $f = sys_get_temp_dir() . '/stats_graph_' . bin2hex(random_bytes(4)) . '.xlsx';
    StatistiquesExporter::versXlsx(stats(), [], $f, 'mois');
    assert_eq([
        'Résumé' => ['Répartition par statut'],
        'Par matière' => ['Requêtes par matière'],
        'Par motif' => ['Requêtes par motif'],
        'Par filière' => ['Requêtes par filière'],
        'Par niveau' => ['Requêtes par niveau'],
        "Par type d'évaluation" => ["Requêtes par type d'évaluation"],
        'Évolution' => ['Requêtes déposées par mois'],
    ], stats_graphiques($f));
    unlink($f);
}

function test_stats_export_sans_donnees_sans_graphique(): void
{
    repo_vide();
    $f = sys_get_temp_dir() . '/stats_graph_vide_' . bin2hex(random_bytes(4)) . '.xlsx';
    StatistiquesExporter::versXlsx(stats(), [], $f);
    assert_eq([], stats_graphiques($f), 'aucun graphique vide');
    unlink($f);
}

/** Excel « répare » (et refuse en silence) un graphique dont <c:scaling> ne commence pas par logBase/orientation. */
function test_stats_export_graphiques_xml_valide_pour_excel(): void
{
    stats_jeu();
    $f = sys_get_temp_dir() . '/stats_xml_' . bin2hex(random_bytes(4)) . '.xlsx';
    StatistiquesExporter::versXlsx(stats(), [], $f);
    $zip = new ZipArchive();
    $zip->open($f);
    $nb = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nom = $zip->getNameIndex($i);
        if (!str_starts_with($nom, 'xl/charts/chart')) {
            continue;
        }
        $nb++;
        preg_match_all('#<c:scaling>(<c:[a-zA-Z]+)#', $zip->getFromIndex($i), $m);
        foreach ($m[1] as $premier) {
            assert_true(in_array($premier, ['<c:logBase', '<c:orientation'], true), "$nom : <c:scaling> commence par $premier");
        }
    }
    $zip->close();
    unlink($f);
    assert_eq(7, $nb, 'sept graphiques');
}

function test_stats_periode_filtre_tout(): void
{
    stats_jeu();
    $s = stats(['du' => '2026-02-01', 'au' => '2026-02-28']);
    $r = $s->resume();
    assert_eq(4, $r['total'], 'dépôts de février seulement');
    assert_eq(['En attente' => 1, 'En cours' => 1, 'Acceptée' => 0, 'Rejetée' => 2], $r['par_statut']);
    assert_eq('Février 2026', $s->periode()->libelle());
    assert_eq(['Algorithmique' => 2, 'Thermodynamique' => 2], array_column($s->parDimension('matiere'), 'total', 'valeur'));
    assert_eq(['A4'], array_column($s->enRetard(), 'matricule'));
    assert_eq(1, stats(['du' => '2026-01-12', 'au' => '2026-01-12'])->resume()['total'], 'bornes incluses');
    assert_eq(2, stats(['au' => '2026-01-31'])->resume()['total'], 'borne de fin seule');
    assert_eq(6, stats(['du' => 'pas une date', 'au' => '2026-02-30'])->resume()['total'], 'dates invalides ignorées');
}

function test_stats_evolution_par_jour_et_semaine_avec_zeros(): void
{
    stats_jeu();
    $jours = stats(['du' => '2026-02-19', 'au' => '2026-02-25'])->evolution('auto');
    assert_eq('jour', $jours['par'], '7 jours : par jour');
    assert_eq([0, 1, 0, 0, 0, 0, 1], array_column($jours['colonnes'], 'total'), 'jours sans dépôt à 0');
    assert_eq('20/02', $jours['colonnes'][1]['court']);

    // A1 sam. 10/01, A2 lun. 12/01, A3 dim. 01/02 (semaine du 26/01), A4 jeu. 05/02, B2 ven. 20/02, B1 mer. 25/02
    $semaines = stats(['du' => '2026-01-01', 'au' => '2026-02-28'])->evolution('semaine');
    assert_eq('2025-12-29', $semaines['colonnes'][0]['cle'], 'première colonne : lundi de la semaine du 01/01');
    assert_eq([0, 1, 1, 0, 1, 1, 0, 1, 1], array_column($semaines['colonnes'], 'total'));
    assert_eq('Semaine du 26/01/2026', $semaines['colonnes'][4]['libelle']);
}

function test_stats_evolution_sans_periode_et_vide(): void
{
    stats_jeu();
    $e = stats()->evolution('auto');
    assert_eq('semaine', $e['par'], 'du 10/01 au 25/02 : 47 jours, par semaine');
    assert_eq(6, array_sum(array_column($e['colonnes'], 'total')));
    repo_vide();
    assert_eq([], stats()->evolution('auto')['colonnes']);
}

function test_stats_export_periode_par_jour(): void
{
    stats_jeu();
    $f = sys_get_temp_dir() . '/stats_periode_' . bin2hex(random_bytes(4)) . '.xlsx';
    StatistiquesExporter::versXlsx(stats(['du' => '2026-02-19', 'au' => '2026-02-25']), [], $f, 'jour');
    $c = \PhpOffice\PhpSpreadsheet\IOFactory::load($f);
    $resume = $c->getSheetByName('Résumé')->toArray(null, true, false);
    assert_true(in_array(['Période (date de dépôt)', 'Du 19/02/2026 au 25/02/2026'], $resume, true), 'période rappelée');
    assert_true(in_array(['Requêtes', 2], $resume, true));
    $evolution = $c->getSheetByName('Évolution')->toArray(null, true, false);
    assert_eq(['Jour', 'Requêtes déposées'], $evolution[0]);
    assert_eq(['20/02/2026', 1], $evolution[2]);
    assert_eq(8, count($evolution));
    $c->disconnectWorksheets();
    assert_eq(['Requêtes déposées par jour'], stats_graphiques($f)['Évolution']);
    unlink($f);
}
