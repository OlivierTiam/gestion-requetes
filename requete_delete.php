<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}
csrf_check();

$repo = new RequeteRepository(db());
$id = (int) ($_POST['id'] ?? 0);
$requete = $id > 0 ? $repo->find($id) : null;
if ($requete === null) {
    flash('warning', "Cette requête n'existe pas.");
} else {
    $repo->delete($id);
    flash('success', 'Requête ' . $requete['numero'] . ' supprimée.');
    if ($requete['archivee_le'] !== null) {
        redirect('archives.php');
    }
}
redirect('requetes.php');
