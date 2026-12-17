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
    redirect('archives.php');
}
if ($requete['archivee_le'] === null) {
    flash('info', 'La requête ' . $requete['numero'] . " n'est pas archivée.");
} else {
    $repo->restaurer($id);
    $message = 'Requête ' . $requete['numero'] . ' restaurée : elle est de nouveau dans la liste des requêtes.';
    $prevue = RequeteRepository::dateArchivagePrevue($repo->find($id) ?? [], (int) DELAI_ARCHIVAGE_JOURS);
    if ($prevue !== null) {
        $message .= ' Elle sera archivée de nouveau automatiquement le ' . fmt_date($prevue) . '.';
    }
    flash('success', $message);
}
redirect(($_POST['retour'] ?? '') === 'archives' ? 'archives.php' : 'requete.php?id=' . $id);
