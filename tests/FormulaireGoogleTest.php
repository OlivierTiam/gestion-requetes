<?php
function fg_saisie(array $surcharge = []): array
{
    return array_merge([
        'titre' => 'Requête de note',
        'description' => 'Une requête par matière.',
        'annees' => "2026-2027",
        'semestres' => "S1\nS2",
        'filieres' => "Informatique\nMathématiques",
        'matieres' => "Algorithmique\nAnalyse",
        'niveaux' => Referentiel::NIVEAUX,
        'types' => Referentiel::TYPES_EVALUATION,
    ], $surcharge);
}

function test_formulaire_google_saisie_nettoyee(): void
{
    $r = FormulaireGoogle::depuisSaisie(fg_saisie([
        'annees' => "2025/2026\r\n\r\n2025-2026 ; 2026-2027",
        'semestres' => "s1\nSemestre 2\n1",
        'filieres' => "  Informatique \ninformatique\nGénie   civil",
        'niveaux' => ['L3', 'L1', 'X9'],
        'types' => 'Examen',
    ]));
    assert_eq(['Indiquez au moins un type d\'évaluation.'], $r['erreurs']);
    assert_eq(['2025-2026', '2026-2027'], $r['config']['annees'], 'normalisées et dédoublonnées');
    assert_eq(['S1', 'S2'], $r['config']['semestres']);
    assert_eq(['Informatique', 'Génie civil'], $r['config']['filieres'], 'espaces et casse');
    assert_eq(['L1', 'L3'], $r['config']['niveaux'], 'ordre du référentiel, valeur inconnue ignorée');
}

function test_formulaire_google_erreurs(): void
{
    $r = FormulaireGoogle::depuisSaisie(fg_saisie(['titre' => ' ', 'annees' => '2025', 'semestres' => '', 'matieres' => str_repeat('x', 151)]));
    assert_eq([
        'Le titre du formulaire est obligatoire.',
        'Année académique invalide : « 2025 » (exemple : 2025-2026).',
        'Indiquez au moins un semestre.',
        'Matière trop longue (150 caractères maximum) : « ' . str_repeat('x', 151) . ' ».',
    ], $r['erreurs']);
    assert_eq([], FormulaireGoogle::depuisSaisie(fg_saisie())['erreurs']);
}

function test_formulaire_google_listes_vides_en_texte_libre(): void
{
    $config = FormulaireGoogle::depuisSaisie(fg_saisie(['filieres' => '', 'matieres' => '']))['config'];
    $types = array_column(FormulaireGoogle::questions($config), 'type', 'champ');
    assert_eq('texte', $types['filiere']);
    assert_eq('texte', $types['matiere']);
    assert_eq('liste', $types['semestre']);
    assert_eq('choix', $types['motif']);
    $questions = FormulaireGoogle::questions(FormulaireGoogle::depuisSaisie(fg_saisie())['config']);
    assert_eq('matricule', $questions[0]['champ'], 'matricule en colonne B de la feuille de réponses');
    assert_eq(['Algorithmique', 'Analyse'], array_column($questions, 'choix', 'champ')['matiere']);
}

/** Les en-têtes de la feuille de réponses Google (Horodateur + titres des questions) sont tous reconnus par l'import. */
function test_formulaire_google_entetes_reconnus(): void
{
    $questions = FormulaireGoogle::questions(FormulaireGoogle::depuisSaisie(fg_saisie())['config']);
    foreach (['Horodateur', 'Timestamp'] as $horodateur) {
        $entetes = array_merge([$horodateur], array_column($questions, 'titre'), ['Adresse e-mail']);
        $d = HeaderMapper::detect([1 => $entetes]);
        assert_eq(array_merge(['date_depot'], array_column($questions, 'champ')), array_values($d['map']), $horodateur);
        assert_eq([], $d['manquants']);
        assert_eq(['Adresse e-mail'], $d['inconnues']);
    }
}

function test_formulaire_google_reponse_importee(): void
{
    $repo = repo_vide();
    $questions = FormulaireGoogle::questions(FormulaireGoogle::depuisSaisie(fg_saisie())['config']);
    $reponse = [
        'matricule' => '0123', 'nom' => 'Diallo', 'prenom' => 'Awa', 'filiere' => 'Informatique', 'niveau' => 'L2',
        'annee_academique' => '2026-2027', 'semestre' => 'S1', 'matiere' => 'Algorithmique', 'type_evaluation' => 'Examen',
        'motif' => 'Erreur de calcul', 'note_initiale' => '9,5', 'description' => 'Exercice 3 non compté.',
    ];
    $lignes = [
        1 => array_merge(['Horodateur'], array_column($questions, 'titre')),
        2 => array_merge(['17/12/2026 10:32:15'], array_map(fn($q) => $reponse[$q['champ']], $questions)),
        3 => array_merge(['2026/12/18 08:01:02 AM UTC+1'], array_map(fn($q) => $reponse[$q['champ']], $questions)),
    ];
    $lignes[3][1] = '0456';
    $import = new ImportService($repo);
    $a = $import->analyser($lignes);
    assert_eq(['creer' => 2, 'maj' => 0, 'doublon' => 0, 'erreur' => 0], $a['resume']);
    assert_eq('2026-12-17', $a['lignes'][0]['data']['date_depot'], 'horodateur → date de dépôt');
    assert_eq('2026-12-18', $a['lignes'][1]['data']['date_depot'], 'horodateur au format CSV de Google');
    assert_eq('En attente', $a['lignes'][0]['data']['statut']);
    $import->enregistrer($a);
    assert_eq('0123', $repo->search(['q' => '0123'])['rows'][0]['matricule']);
    assert_eq(['creer' => 0, 'maj' => 0, 'doublon' => 2, 'erreur' => 0], $import->analyser($lignes)['resume'],
        'la feuille de réponses réimportée ne recrée rien');
}

function test_formulaire_google_motif_note(): void
{
    $motif = '/' . FormulaireGoogle::MOTIF_NOTE . '/';
    foreach (['0', '9,5', '12.25', '20', '20,00', ' 7 '] as $ok) {
        assert_eq(1, preg_match($motif, $ok), "accepté : $ok");
    }
    foreach (['21', '20,5', '9,555', 'abc', '-1', ''] as $refuse) {
        assert_eq(0, preg_match($motif, $refuse), "refusé : $refuse");
    }
}

function test_formulaire_google_script(): void
{
    $config = FormulaireGoogle::depuisSaisie(fg_saisie(['titre' => 'Requêtes "S1" </script> \\ fin']))['config'];
    $script = FormulaireGoogle::script($config, '2026-12-17');
    assert_true(str_contains($script, 'var TITRE = "Requêtes \"S1\" </script> \\\\ fin";'), 'titre encodé en chaîne JavaScript');
    assert_true(str_contains($script, 'function creerFormulaireRequetes() {'));
    assert_true(str_contains($script, 'le 17/12/2026'));
    preg_match('/var QUESTIONS = (\[.*?\n\]);/s', $script, $m);
    $questions = json_decode($m[1] ?? 'null', true);
    assert_eq(12, count($questions ?? []), 'QUESTIONS est un JSON valide');
    assert_eq('Matricule', $questions[0]['titre']);
    assert_eq(FormulaireGoogle::MOTIF_NOTE, $questions[10]['motif']);
}

/** Base présente mais sans tables, avec un verrou : l'installation doit être de nouveau proposée. */
function test_est_installe_table_absente_supprime_le_verrou(): void
{
    $verrou = auth_tmp_verrou();
    file_put_contents($verrou, 'x');
    db()->exec('RENAME TABLE utilisateurs TO utilisateurs_cache');
    try {
        assert_eq(false, est_installe($verrou, 'db'));
        assert_true(!is_file($verrou), 'verrou supprimé');
    } finally {
        db()->exec('RENAME TABLE utilisateurs_cache TO utilisateurs');
        @unlink($verrou);
    }
}

/** Feuille de réponses Google téléchargée en .xlsx : horodateur en vraie date-heure, matricule « 0123 » au format texte. */
function test_formulaire_google_feuille_xlsx(): void
{
    $repo = repo_vide();
    $questions = FormulaireGoogle::questions(FormulaireGoogle::depuisSaisie(fg_saisie())['config']);
    $reponse = [
        'matricule' => '0123', 'nom' => 'Diallo', 'prenom' => 'Awa', 'filiere' => 'Informatique', 'niveau' => 'L2',
        'annee_academique' => '2026-2027', 'semestre' => 'S1', 'matiere' => 'Algorithmique', 'type_evaluation' => 'Examen',
        'motif' => 'Note absente', 'note_initiale' => '', 'description' => '',
    ];
    $classeur = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $f = $classeur->getActiveSheet();
    $f->fromArray(array_merge(['Horodateur'], array_column($questions, 'titre')), null, 'A1');
    $f->setCellValue('A2', \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(new DateTime('2026-12-17 23:45:10')));
    $f->getStyle('A2')->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm:ss');
    foreach ($questions as $i => $q) {
        $f->getCell([$i + 2, 2])->setValueExplicit($reponse[$q['champ']], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }
    $chemin = sys_get_temp_dir() . '/reponses_' . bin2hex(random_bytes(4)) . '.xlsx';
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save($chemin);
    try {
        $a = (new ImportService($repo))->analyser(FileReader::read($chemin, 'Requête de note (réponses).xlsx'));
    } finally {
        unlink($chemin);
    }
    assert_eq(['creer' => 1, 'maj' => 0, 'doublon' => 0, 'erreur' => 0], $a['resume']);
    assert_eq('2026-12-17', $a['lignes'][0]['data']['date_depot']);
    assert_eq('0123', $a['lignes'][0]['data']['matricule']);
    assert_eq(null, $a['lignes'][0]['data']['note_initiale'], 'note facultative laissée vide');
}
