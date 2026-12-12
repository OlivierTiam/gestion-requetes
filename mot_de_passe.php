<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$erreurs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $champ = fn(string $nom): string => is_string($_POST[$nom] ?? null) ? $_POST[$nom] : '';
    try {
        $erreurs = changer_mot_de_passe(
            db(),
            (int) current_user()['id'],
            $champ('actuel'),
            $champ('nouveau'),
            $champ('confirmation')
        );
    } catch (PDOException $ex) {
        error_log('Changement de mot de passe : ' . $ex->getMessage());
        $erreurs = ["Le mot de passe n'a pas pu être enregistré (erreur de base de données). Réessayez."];
    }
    if ($erreurs === []) {
        session_regenerate_id(true);
        flash('success', 'Votre mot de passe a été changé.');
        redirect('index.php');
    }
}

$titre = 'Changer le mot de passe';
require __DIR__ . '/templates/header.php';
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <h1 class="h3 mb-4">Changer le mot de passe</h1>
        <?php if ($erreurs): ?>
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    <?php foreach ($erreurs as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <form method="post" action="mot_de_passe.php" novalidate>
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="actuel" class="form-label">Mot de passe actuel</label>
                        <input type="password" class="form-control" id="actuel" name="actuel" required autocomplete="current-password" autofocus>
                    </div>
                    <div class="mb-3">
                        <label for="nouveau" class="form-label">Nouveau mot de passe (8 caractères minimum)</label>
                        <input type="password" class="form-control" id="nouveau" name="nouveau" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="mb-4">
                        <label for="confirmation" class="form-label">Confirmer le nouveau mot de passe</label>
                        <input type="password" class="form-control" id="confirmation" name="confirmation" minlength="8" required autocomplete="new-password">
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Enregistrer</button>
                        <a href="index.php" class="btn btn-outline-secondary">Annuler</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
