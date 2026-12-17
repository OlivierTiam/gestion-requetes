<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$format = $_GET['format'] ?? '';
if ($format !== 'xlsx' && $format !== 'csv') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Format d\'export inconnu : utilisez format=xlsx ou format=csv.');
}

if ($format === 'xlsx' && ($erreurZip = verifier_extension_zip()) !== null) {
    http_response_code(500);
    $titre = 'Extension zip manquante';
    require __DIR__ . '/templates/header.php';
    echo '<div class="alert alert-danger" role="alert">' . e($erreurZip) . '</div>';
    echo '<a class="btn btn-outline-secondary" href="' . (($_GET['vue'] ?? '') === 'archives' ? 'archives.php' : 'requetes.php') . '">Retour</a>';
    require __DIR__ . '/templates/footer.php';
    exit;
}

$repo = new RequeteRepository(db());
$archives = ($_GET['vue'] ?? '') === 'archives';
$rows = $repo->search(filtres_depuis_get() + ['vue' => $archives ? 'archives' : 'courantes'], 1, 0)['rows'];
$prefixe = $archives ? 'archives' : 'requetes';

$tmp = tempnam(sys_get_temp_dir(), 'exp');
if ($format === 'xlsx') {
    Exporter::versXlsx($rows, $tmp);
    envoyer_fichier($tmp, Exporter::nomFichier('xlsx', $prefixe), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}
Exporter::versCsv($rows, $tmp);
envoyer_fichier($tmp, Exporter::nomFichier('csv', $prefixe), 'text/csv; charset=UTF-8');
