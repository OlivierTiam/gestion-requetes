<?php
function exp_lignes(): array
{
    return [
        [
            'numero' => 'REQ-2026-0001', 'date_depot' => '2026-11-03', 'matricule' => '0012345',
            'nom' => 'Éloïse Ndiaye', 'prenom' => 'Zoé', 'filiere' => 'Informatique', 'niveau' => 'L2',
            'annee_academique' => '2025-2026', 'semestre' => 'S3', 'matiere' => 'Algèbre',
            'type_evaluation' => 'Examen', 'motif' => 'Erreur de calcul',
            'description' => '=SOMME(A1) ; il a dit "faux"', 'note_initiale' => '12.50', 'note_finale' => null,
            'statut' => 'En cours', 'decision' => '', 'date_traitement' => null,
            'id' => 1, 'created_at' => '2026-11-03 10:00:00', 'updated_at' => '2026-11-03 10:00:00',
        ],
        [
            'numero' => 'REQ-2026-0002', 'date_depot' => '2026-11-04', 'matricule' => '7',
            'nom' => 'Diop', 'prenom' => null, 'filiere' => 'Droit', 'niveau' => 'M1',
            'annee_academique' => '2025-2026', 'semestre' => 'S1', 'matiere' => 'Procédure',
            'type_evaluation' => 'TP', 'motif' => 'Note absente',
            'description' => 'Note manquante', 'note_initiale' => '8.00', 'note_finale' => '15.00',
            'statut' => 'Acceptée', 'decision' => 'Note corrigée', 'date_traitement' => '2026-11-10',
        ],
    ];
}

function exp_labels(): array
{
    return array_column(Referentiel::CHAMPS, 'label');
}

function exp_tmp(string $ext): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'exp_test_' . uniqid() . '.' . $ext;
}

function test_xlsx_relu_identique()
{
    $f = exp_tmp('xlsx');
    try {
        Exporter::versXlsx(exp_lignes(), $f);
        $lu = FileReader::read($f, 'export.xlsx');
        assert_eq([1, 2, 3], array_keys($lu), 'lignes');
        assert_eq(exp_labels(), $lu[1], 'en-têtes');
        $l = $lu[2];
        $i = array_flip(array_keys(Referentiel::CHAMPS));
        assert_eq('0012345', $l[$i['matricule']], 'matricule');
        assert_eq('Éloïse Ndiaye', $l[$i['nom']]);
        assert_eq('=SOMME(A1) ; il a dit "faux"', $l[$i['description']], 'description');
        assert_eq('2026-11-03', $l[$i['date_depot']], 'date dépôt');
        assert_eq('12.5', $l[$i['note_initiale']], 'note initiale');
        assert_eq('', $l[$i['note_finale']], 'note finale nulle');
        assert_eq('', $l[$i['date_traitement']], 'date traitement nulle');
        $l = $lu[3];
        assert_eq('7', $l[$i['matricule']]);
        assert_eq('15', $l[$i['note_finale']], 'note finale');
        assert_eq('2026-11-10', $l[$i['date_traitement']]);
        assert_eq('Acceptée', $l[$i['statut']]);
    } finally {
        @unlink($f);
    }
}

function test_csv_bom_et_point_virgule()
{
    $f = exp_tmp('csv');
    try {
        Exporter::versCsv(exp_lignes(), $f);
        $octets = file_get_contents($f);
        assert_true(str_starts_with($octets, "\xEF\xBB\xBF"), 'BOM UTF-8');
        $lignes = explode("\r\n", substr($octets, 3));
        assert_eq(implode(';', exp_labels()), $lignes[0], 'en-têtes');
        assert_true(str_contains($lignes[1], ';12,50;'), 'note avec virgule');
        assert_true(str_contains($lignes[1], ';03/11/2026;'), 'date jj/mm/aaaa');
    } finally {
        @unlink($f);
    }
}

function test_csv_relu_par_import()
{
    $f = exp_tmp('csv');
    try {
        Exporter::versCsv(exp_lignes(), $f);
        $lu = FileReader::read($f, 'export.csv');
        $det = HeaderMapper::detect($lu);
        assert_eq(1, $det['ligneEntete']);
        assert_eq(array_keys(Referentiel::CHAMPS), array_values($det['map']), 'champs reconnus');
        assert_eq([], $det['manquants'], 'manquants');
        assert_eq([], $det['inconnues'], 'inconnues');
        $i = array_flip(array_keys(Referentiel::CHAMPS));
        assert_eq('=SOMME(A1) ; il a dit "faux"', $lu[2][$i['description']], 'description');
        assert_eq('0012345', $lu[2][$i['matricule']]);
        assert_eq('Éloïse Ndiaye', $lu[2][$i['nom']]);
    } finally {
        @unlink($f);
    }
}

function test_nom_fichier()
{
    assert_eq('requetes_' . date('Y-m-d') . '.xlsx', Exporter::nomFichier('xlsx'));
    assert_eq('requetes_' . date('Y-m-d') . '.csv', Exporter::nomFichier('csv'));
}
