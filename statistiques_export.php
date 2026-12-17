<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

if (($erreurZip = verifier_extension_zip()) !== null) {
    http_response_code(500);
    $titre = 'Extension zip manquante';
    require __DIR__ . '/templates/header.php';
    echo '<div class="alert alert-danger" role="alert">' . e($erreurZip) . '</div>';
    echo '<a class="btn btn-outline-secondary" href="statistiques.php">Retour</a>';
    require __DIR__ . '/templates/footer.php';
    exit;
}

$filtres = filtres_statistiques_depuis_get();
$tmp = tempnam(sys_get_temp_dir(), 'sta');
try {
    StatistiquesExporter::versXlsx(new Statistiques(db(), $filtres, DELAI_ALERTE_JOURS), libelles_filtres_statistiques($filtres), $tmp,
        granularite_depuis_get());
} catch (Throwable $ex) {
    @unlink($tmp);
    throw $ex;
}
envoyer_fichier($tmp, StatistiquesExporter::nomFichier(), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
