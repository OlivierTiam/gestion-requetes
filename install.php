<?php
require_once __DIR__ . '/src/bootstrap.php';

/** Exécute un fichier SQL instruction par instruction (les erreurs de chaque instruction remontent). */
function executer_sql(PDO $pdo, string $fichier): void
{
    $sql = file_get_contents($fichier);
    foreach (preg_split('/;[ \t]*\r?\n/', $sql) as $instruction) {
        $instruction = trim($instruction);
        if ($instruction !== '') {
            $pdo->exec($instruction);
        }
    }
}

$installe = est_installe();
$erreurs = [];
$valeurs = ['nom' => '', 'login' => '', 'exemples' => true];

if (!$installe && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $valeurs['nom'] = trim((string) ($_POST['nom'] ?? ''));
    $valeurs['login'] = trim((string) ($_POST['login'] ?? ''));
    $valeurs['exemples'] = isset($_POST['exemples']);
    $mdp = (string) ($_POST['mot_de_passe'] ?? '');
    $mdp2 = (string) ($_POST['mot_de_passe2'] ?? '');

    if ($valeurs['nom'] === '') {
        $erreurs[] = 'Le nom est obligatoire.';
    }
    if ($valeurs['login'] === '') {
        $erreurs[] = "L'identifiant est obligatoire.";
    }
    if (strlen($mdp) < 8) {
        $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
    }
    if ($mdp !== $mdp2) {
        $erreurs[] = 'Les deux mots de passe ne sont pas identiques.';
    }

    if ($erreurs === []) {
        try {
            $serveur = new PDO(
                'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $serveur->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = db();
            executer_sql($pdo, __DIR__ . '/database/tables.sql');
            if ($valeurs['exemples'] && (int) $pdo->query('SELECT COUNT(*) FROM requetes')->fetchColumn() === 0) {
                executer_sql($pdo, __DIR__ . '/database/seed.sql');
            }
            $pdo->prepare('INSERT INTO utilisateurs (login, mot_de_passe, nom) VALUES (?, ?, ?)')
                ->execute([$valeurs['login'], password_hash($mdp, PASSWORD_DEFAULT), $valeurs['nom']]);
            if (@file_put_contents(LOCK_FILE, date('c') . "\n") === false) {
                $erreurs[] = "Le compte a été créé, mais le fichier de verrouillage n'a pas pu être écrit : le dossier storage/ doit être accessible en écriture. Corrigez les droits du dossier, puis rechargez cette page.";
            } else {
                flash('success', 'Installation terminée. Vous pouvez vous connecter.');
                redirect('login.php');
            }
        } catch (PDOException $ex) {
            $erreurs[] = "Échec de l'installation (base de données) : " . $ex->getMessage()
                . ' — Vérifiez que MySQL est démarré et que DB_PORT (et DB_PASS si root a un mot de passe) correspondent à votre MySQL : 3306 sur un Laragon, WampServer ou XAMPP standard ; sinon, réglez-les dans config/config.local.php.';
        }
    }
}
$avertissementZip = verifier_extension_zip();
$titre = 'Installation';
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
<div class="container" style="max-width: 34rem;">
    <div class="text-center mt-5 mb-4">
        <h1 class="h3"><?= e(APP_NAME) ?></h1>
        <p class="text-muted">Installation</p>
    </div>
    <?php if ($installe): ?>
        <div class="alert alert-info" role="alert">
            L'application est déjà installée. <a href="login.php" class="alert-link">Aller à la connexion</a>
        </div>
    <?php else: ?>
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <p class="text-muted">Cette page crée la base de données <code><?= e(DB_NAME) ?></code> et le compte du professeur.</p>
                <?php if ($avertissementZip !== null): ?>
                    <div class="alert alert-warning" role="alert"><?= e($avertissementZip) ?></div>
                <?php endif; ?>
                <?php if ($erreurs): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0">
                            <?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <form method="post" action="install.php">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="nom" class="form-label">Nom affiché</label>
                        <input type="text" class="form-control" id="nom" name="nom" value="<?= e($valeurs['nom']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="login" class="form-label">Identifiant</label>
                        <input type="text" class="form-control" id="login" name="login" value="<?= e($valeurs['login']) ?>" required autocomplete="username">
                    </div>
                    <div class="mb-3">
                        <label for="mot_de_passe" class="form-label">Mot de passe (8 caractères minimum)</label>
                        <input type="password" class="form-control" id="mot_de_passe" name="mot_de_passe" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="mb-3">
                        <label for="mot_de_passe2" class="form-label">Confirmer le mot de passe</label>
                        <input type="password" class="form-control" id="mot_de_passe2" name="mot_de_passe2" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="exemples" name="exemples" value="1"<?= $valeurs['exemples'] ? ' checked' : '' ?>>
                        <label class="form-check-label" for="exemples">Charger des données d'exemple</label>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Installer</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
