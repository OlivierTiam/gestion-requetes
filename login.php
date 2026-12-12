<?php
require_once __DIR__ . '/src/bootstrap.php';

if (!est_installe()) {
    redirect('install.php');
}
if (current_user() !== null) {
    redirect('index.php');
}

$erreur = '';
$login = '';
$erreurBase = "Impossible de se connecter à la base de données. Vérifiez que MySQL est démarré, et le port (DB_PORT) ou le mot de passe (DB_PASS) dans config/config.local.php.";
try {
    db();
} catch (PDOException) {
    $erreur = $erreurBase;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $login = trim((string) ($_POST['login'] ?? ''));
    $motDePasse = (string) ($_POST['mot_de_passe'] ?? '');
    try {
        $st = db()->prepare('SELECT * FROM utilisateurs WHERE login = ?');
        $st->execute([$login]);
        $user = $st->fetch();
        if ($user && password_verify($motDePasse, $user['mot_de_passe'])) {
            login_user($user);
            redirect('index.php');
        }
        $erreur = 'Identifiant ou mot de passe incorrect.';
    } catch (PDOException) {
        $erreur = $erreurBase;
    }
}
$titre = 'Connexion';
?><!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?> – <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-body-tertiary">
<div class="container" style="max-width: 26rem;">
    <div class="text-center mt-5 mb-4">
        <h1 class="h3"><?= e(APP_NAME) ?></h1>
        <p class="text-muted">Connectez-vous pour continuer.</p>
    </div>
    <?php foreach (flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <?php if ($erreur !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= e($erreur) ?></div>
            <?php endif; ?>
            <form method="post" action="login.php">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="login" class="form-label">Identifiant</label>
                    <input type="text" class="form-control" id="login" name="login" value="<?= e($login) ?>" required autofocus autocomplete="username">
                </div>
                <div class="mb-3">
                    <label for="mot_de_passe" class="form-label">Mot de passe</label>
                    <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-primary w-100">Se connecter</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
