<?php
/** @var string $titre */
$pageActive = basename($_SERVER['SCRIPT_NAME']);
$liens = [
    'index.php' => ['Tableau de bord', ['index.php']],
    'requetes.php' => ['Requêtes', ['requetes.php', 'requete.php']],
    'requete_form.php' => ['Nouvelle requête', ['requete_form.php']],
    'import.php' => ['Importer', ['import.php']],
    'formulaire_google.php' => ['Formulaire Google', ['formulaire_google.php']],
    'archives.php' => ['Archives', ['archives.php']],
    'statistiques.php' => ['Statistiques', ['statistiques.php']],
];
$editionId = $pageActive === 'requete_form.php' && isset($_GET['id']);
?><!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?> – <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/app.css') ?>">
</head>
<body class="bg-body-tertiary">
<nav class="navbar navbar-expand-xl navbar-dark bg-dark mb-4">
    <div class="container">
        <a class="navbar-brand" href="index.php"><?= e(APP_NAME) ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu" aria-controls="menu" aria-expanded="false" aria-label="Afficher le menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menu">
            <ul class="navbar-nav me-auto">
                <?php foreach ($liens as $url => [$label, $actifs]): ?>
                    <?php
                    $actif = in_array($pageActive, $actifs, true);
                    if ($url === 'requetes.php' && $editionId) { $actif = true; }
                    if ($url === 'requete_form.php' && $editionId) { $actif = false; }
                    ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $actif ? ' active' : '' ?>" href="<?= e($url) ?>"<?= $actif ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (current_user()): ?>
                <form method="post" action="logout.php" class="d-flex align-items-center gap-2 mb-0">
                    <?= csrf_field() ?>
                    <span class="navbar-text small"><?= e(current_user()['nom']) ?></span>
                    <a class="btn btn-sm <?= $pageActive === 'mot_de_passe.php' ? 'btn-light' : 'btn-outline-light' ?>" href="mot_de_passe.php"<?= $pageActive === 'mot_de_passe.php' ? ' aria-current="page"' : '' ?>>Mot de passe</a>
                    <button class="btn btn-outline-light btn-sm" type="submit">Déconnexion</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</nav>
<main class="container pb-5">
<?php foreach (flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
        <?= e($f['msg']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
    </div>
<?php endforeach; ?>
