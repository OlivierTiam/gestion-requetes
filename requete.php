<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$repo = new RequeteRepository(db());
$id = (int) ($_GET['id'] ?? 0);
$requete = $id > 0 ? $repo->find($id) : null;

if ($requete === null) {
    http_response_code(404);
    $titre = 'Requête introuvable';
    require __DIR__ . '/templates/header.php';
    echo '<div class="alert alert-warning">Cette requête n\'existe pas. <a href="requetes.php" class="alert-link">Retour à la liste</a></div>';
    require __DIR__ . '/templates/footer.php';
    exit;
}

$erreurs = [];
$saisie = [
    'statut' => $requete['statut'],
    'note_finale' => (string) ($requete['note_finale'] ?? ''),
    'decision' => (string) ($requete['decision'] ?? ''),
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (array_keys($saisie) as $c) {
        $v = $_POST[$c] ?? '';
        $saisie[$c] = is_string($v) ? $v : '';
    }
    // Fusion avec la ligne enregistrée : seuls statut, note finale et décision changent.
    $brut = array_merge($requete, $saisie);
    $normalise = RowNormalizer::normalize($brut);
    if ($normalise['erreurs'] === []) {
        try {
            $repo->update($id, $normalise['data']);
            flash('success', 'Requête traitée.');
            redirect('requete.php?id=' . $id);
        } catch (PDOException $ex) {
            error_log('Traitement de la requête : ' . $ex);
            $normalise['erreurs'] = ["L'enregistrement a échoué (erreur de base de données) : vérifiez les valeurs saisies."];
        }
    }
    $erreurs = $normalise['erreurs'];
}

$archivee = $requete['archivee_le'] !== null;
$archivagePrevu = RequeteRepository::dateArchivagePrevue($requete, (int) DELAI_ARCHIVAGE_JOURS);
$titre = 'Requête ' . $requete['numero'];
require __DIR__ . '/templates/header.php';

$ligne = function (string $label, string $valeur): void {
    echo '<dt class="col-sm-5">' . e($label) . '</dt><dd class="col-sm-7">' . ($valeur === '' ? '<span class="text-muted">—</span>' : e($valeur)) . '</dd>';
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0"><?= e($requete['numero']) ?> <?= statut_badge($requete['statut']) ?></h1>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="<?= $archivee ? 'archives.php' : 'requetes.php' ?>"><?= $archivee ? 'Retour aux archives' : 'Retour à la liste' ?></a>
        <a class="btn btn-outline-primary" href="requete_form.php?id=<?= $id ?>">Modifier</a>
        <form method="post" action="requete_delete.php" class="d-inline" onsubmit="return confirm('Supprimer définitivement cette requête ?');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-outline-danger">Supprimer</button>
        </form>
    </div>
</div>

<?php if ($archivee): ?>
    <div class="alert alert-secondary d-flex flex-wrap justify-content-between align-items-center gap-2" role="status">
        <span>Requête <strong>archivée</strong> le <?= e(fmt_date($requete['archivee_le'])) ?> : elle n'apparaît plus dans la liste des requêtes mais reste comptée dans les statistiques.</span>
        <form method="post" action="requete_restaurer.php" class="mb-0">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" class="btn btn-sm btn-outline-dark">Restaurer</button>
        </form>
    </div>
<?php elseif ($archivagePrevu !== null): ?>
    <p class="text-muted small">Cette requête sera archivée automatiquement le <?= e(fmt_date($archivagePrevu)) ?>.</p>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Détail de la requête</div>
            <div class="card-body">
                <dl class="row fiche mb-0">
                    <?php
                    $ligne('Numéro', (string) $requete['numero']);
                    $ligne('Date de dépôt', fmt_date($requete['date_depot']));
                    $ligne('Matricule', $requete['matricule']);
                    $ligne('Étudiant', trim($requete['nom'] . ' ' . $requete['prenom']));
                    $ligne('Filière', $requete['filiere']);
                    $ligne('Niveau', $requete['niveau']);
                    $ligne('Année académique', $requete['annee_academique']);
                    $ligne('Semestre', $requete['semestre']);
                    $ligne('Matière', $requete['matiere']);
                    $ligne("Type d'évaluation", $requete['type_evaluation']);
                    $ligne('Motif', $requete['motif']);
                    $ligne('Description', (string) $requete['description']);
                    $ligne('Note initiale', fmt_note($requete['note_initiale']));
                    $ligne('Note finale', fmt_note($requete['note_finale']));
                    $ligne('Décision', (string) $requete['decision']);
                    $ligne('Date de traitement', fmt_date($requete['date_traitement']));
                    ?>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Traiter la requête</div>
            <div class="card-body">
                <?php if ($erreurs): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0">
                            <?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <form method="post" action="requete.php?id=<?= $id ?>">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label for="statut" class="form-label">Statut</label>
                        <select class="form-select" id="statut" name="statut">
                            <?php foreach (Referentiel::STATUTS as $s): ?>
                                <option value="<?= e($s) ?>"<?= $saisie['statut'] === $s ? ' selected' : '' ?>><?= e($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="note_finale" class="form-label">Note finale</label>
                        <input type="number" class="form-control" id="note_finale" name="note_finale" step="0.01" min="0" max="20" value="<?= e($saisie['note_finale']) ?>">
                    </div>
                    <div class="mb-3">
                        <label for="decision" class="form-label">Décision</label>
                        <textarea class="form-control" id="decision" name="decision" rows="4"><?= e($saisie['decision']) ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Enregistrer le traitement</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
