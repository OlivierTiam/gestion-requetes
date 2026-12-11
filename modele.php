<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$format = $_GET['format'] ?? '';
if ($format !== 'xlsx' && $format !== 'csv') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Format de modèle inconnu : utilisez format=xlsx ou format=csv.');
}

if ($format === 'xlsx' && ($erreurZip = verifier_extension_zip()) !== null) {
    http_response_code(500);
    $titre = 'Extension zip manquante';
    require __DIR__ . '/templates/header.php';
    echo '<div class="alert alert-danger" role="alert">' . e($erreurZip) . '</div>';
    echo '<a class="btn btn-outline-secondary" href="requetes.php">Retour</a>';
    require __DIR__ . '/templates/footer.php';
    exit;
}

// Une seule ligne d'exemple ; le numéro reste vide (une nouvelle requête sera créée).
$exemple = [
    'numero' => '',
    'date_depot' => date('Y-m-d'),
    'matricule' => '21A0345',
    'nom' => 'KONATÉ',
    'prenom' => 'Aminata',
    'filiere' => 'Informatique',
    'niveau' => 'L2',
    'annee_academique' => '2025-2026',
    'semestre' => 'S3',
    'matiere' => 'Algorithmique',
    'type_evaluation' => 'Examen',
    'motif' => 'Erreur de calcul',
    'description' => 'La somme des points de l\'exercice 2 semble erronée.',
    'note_initiale' => '9.50',
    'note_finale' => '',
    'statut' => 'En attente',
    'decision' => '',
    'date_traitement' => '',
];

$tmp = tempnam(sys_get_temp_dir(), 'mod');
if ($format === 'xlsx') {
    Exporter::versXlsx([$exemple], $tmp);
    envoyer_fichier($tmp, 'modele_import_requetes.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}
Exporter::versCsv([$exemple], $tmp);
envoyer_fichier($tmp, 'modele_import_requetes.csv', 'text/csv; charset=UTF-8');
