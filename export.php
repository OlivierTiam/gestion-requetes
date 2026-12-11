<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$format = $_GET['format'] ?? '';
if ($format !== 'xlsx' && $format !== 'csv') {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Format d\'export inconnu : utilisez format=xlsx ou format=csv.');
}

$repo = new RequeteRepository(db());
$rows = $repo->search(filtres_depuis_get(), 1, 0)['rows'];

$tmp = tempnam(sys_get_temp_dir(), 'exp');
if ($format === 'xlsx') {
    Exporter::versXlsx($rows, $tmp);
    envoyer_fichier($tmp, Exporter::nomFichier('xlsx'), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
}
Exporter::versCsv($rows, $tmp);
envoyer_fichier($tmp, Exporter::nomFichier('csv'), 'text/csv; charset=UTF-8');
