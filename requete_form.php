<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$repo = new RequeteRepository(db());
$id = (int) ($_GET['id'] ?? 0);
$existante = null;
if ($id > 0) {
    $existante = $repo->find($id);
    if ($existante === null) {
        http_response_code(404);
        $titre = 'Requête introuvable';
        require __DIR__ . '/templates/header.php';
        echo '<div class="alert alert-warning">Cette requête n\'existe pas. <a href="requetes.php" class="alert-link">Retour à la liste</a></div>';
        require __DIR__ . '/templates/footer.php';
        exit;
    }
}

$champsFormulaire = array_diff(array_keys(Referentiel::CHAMPS), ['numero']);
$erreurs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $brut = [];
    foreach ($champsFormulaire as $c) {
        $v = $_POST[$c] ?? '';
        $brut[$c] = is_string($v) ? $v : '';
    }
    $normalise = RowNormalizer::normalize($brut);
    if ($normalise['erreurs'] === []) {
        try {
            if ($existante) {
                $repo->update($id, $normalise['data']);
                flash('success', 'Requête modifiée.');
                redirect('requete.php?id=' . $id);
            }
            $nouvelId = $repo->create($normalise['data']);
            flash('success', 'Requête créée.');
            redirect('requete.php?id=' . $nouvelId);
        } catch (PDOException $ex) {
            error_log('Enregistrement de la requête : ' . $ex);
            $normalise['erreurs'] = ["L'enregistrement a échoué (erreur de base de données) : vérifiez les valeurs saisies, notamment les longueurs."];
        }
    }
    $erreurs = $normalise['erreurs'];
    $valeurs = $brut;
} elseif ($existante) {
    $valeurs = $existante;
} else {
    $valeurs = ['date_depot' => date('Y-m-d'), 'statut' => 'En attente', 'motif' => 'Autre'];
}
$val = fn(string $c): string => (string) ($valeurs[$c] ?? '');
$obl = fn(string $c): string => Referentiel::CHAMPS[$c]['obligatoire'] ? ' <span class="text-danger" aria-hidden="true">*</span>' : '';

function champ_texte(string $c, string $type = 'text', string $extra = ''): void
{
    global $val, $obl;
    $label = Referentiel::CHAMPS[$c]['label'];
    $requis = Referentiel::CHAMPS[$c]['obligatoire'] ? ' required' : '';
    echo '<label for="' . $c . '" class="form-label">' . e($label) . $obl($c) . '</label>';
    echo '<input type="' . $type . '" class="form-control" id="' . $c . '" name="' . $c . '" value="' . e($val($c)) . '"' . $requis . ' ' . $extra . '>';
}

function champ_select(string $c, array $options, bool $vide = false): void
{
    global $val, $obl;
    $label = Referentiel::CHAMPS[$c]['label'];
    $requis = Referentiel::CHAMPS[$c]['obligatoire'] ? ' required' : '';
    echo '<label for="' . $c . '" class="form-label">' . e($label) . $obl($c) . '</label>';
    echo '<select class="form-select" id="' . $c . '" name="' . $c . '"' . $requis . '>';
    if ($vide) {
        echo '<option value="">Choisir…</option>';
    }
    foreach ($options as $o) {
        echo '<option value="' . e($o) . '"' . ($val($c) === $o ? ' selected' : '') . '>' . e($o) . '</option>';
    }
    echo '</select>';
}

$noteAttrs = 'step="0.01" min="0" max="20" inputmode="decimal"';
$titre = $existante ? 'Modifier la requête' : 'Nouvelle requête';
require __DIR__ . '/templates/header.php';
?>
<h1 class="h3 mb-3"><?= e($titre) ?><?= $existante ? ' ' . e($existante['numero']) : '' ?></h1>

<?php if ($erreurs): ?>
    <div class="alert alert-danger" role="alert">
        <strong>Le formulaire contient des erreurs :</strong>
        <ul class="mb-0">
            <?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="requete_form.php<?= $existante ? '?id=' . $id : '' ?>" class="card card-body shadow-sm" novalidate>
    <?= csrf_field() ?>
    <div class="row g-3">
        <?php if ($existante): ?>
            <div class="col-md-4">
                <label class="form-label" for="numero">Numéro</label>
                <input type="text" class="form-control" id="numero" value="<?= e($existante['numero']) ?>" readonly>
            </div>
        <?php endif; ?>
        <div class="col-md-4"><?php champ_texte('date_depot', 'date'); ?></div>
        <div class="col-md-4"><?php champ_texte('matricule'); ?></div>
        <div class="col-md-4"><?php champ_texte('nom'); ?></div>
        <div class="col-md-4"><?php champ_texte('prenom'); ?></div>
        <div class="col-md-4"><?php champ_texte('filiere'); ?></div>
        <div class="col-md-4"><?php champ_select('niveau', Referentiel::NIVEAUX, true); ?></div>
        <div class="col-md-4"><?php champ_texte('annee_academique', 'text', 'placeholder="2025-2026"'); ?></div>
        <div class="col-md-4"><?php champ_texte('semestre', 'text', 'placeholder="S1"'); ?></div>
        <div class="col-md-8"><?php champ_texte('matiere'); ?></div>
        <div class="col-md-4"><?php champ_select('type_evaluation', Referentiel::TYPES_EVALUATION, true); ?></div>
        <div class="col-md-4"><?php champ_select('motif', Referentiel::MOTIFS); ?></div>
        <div class="col-md-4"><?php champ_texte('note_initiale', 'number', $noteAttrs); ?></div>
        <div class="col-12">
            <label for="description" class="form-label">Description</label>
            <textarea class="form-control" id="description" name="description" rows="3"><?= e($val('description')) ?></textarea>
        </div>
        <div class="col-12"><hr class="my-0"><div class="text-muted small mt-2">Traitement</div></div>
        <div class="col-md-4"><?php champ_select('statut', Referentiel::STATUTS); ?></div>
        <div class="col-md-4"><?php champ_texte('note_finale', 'number', $noteAttrs); ?></div>
        <div class="col-md-4"><?php champ_texte('date_traitement', 'date'); ?></div>
        <div class="col-12">
            <label for="decision" class="form-label">Décision</label>
            <textarea class="form-control" id="decision" name="decision" rows="3"><?= e($val('decision')) ?></textarea>
        </div>
    </div>
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><?= $existante ? 'Enregistrer' : 'Créer la requête' ?></button>
        <a class="btn btn-outline-secondary" href="<?= $existante ? 'requete.php?id=' . $id : 'requetes.php' ?>">Annuler</a>
    </div>
</form>
<?php require __DIR__ . '/templates/footer.php'; ?>
