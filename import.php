<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

const IMPORT_DIR = __DIR__ . '/storage/imports';
const IMPORT_TAILLE_MAX = 5 * 1024 * 1024;
const IMPORT_EXTENSIONS = ['xlsx', 'xls', 'csv', 'txt'];
const IMPORT_DUREE_APERCU = 24 * 3600;

/** Chemin du JSON d'aperçu pour un jeton (null si le jeton n'a pas la forme attendue). */
function chemin_apercu(mixed $jeton): ?string
{
    return is_string($jeton) && preg_match('/^[0-9a-f]{32}$/', $jeton) ? IMPORT_DIR . '/' . $jeton . '.json' : null;
}

function oublier_apercu(): void
{
    $chemin = chemin_apercu($_SESSION['import_jeton'] ?? null);
    if ($chemin !== null && is_file($chemin)) {
        unlink($chemin);
    }
    unset($_SESSION['import_jeton'], $_SESSION['import_nom']);
}

/** Vérifie le fichier envoyé ; renvoie [chemin temporaire, extension] ou lève ImportException. */
function controler_envoi(): array
{
    $f = $_FILES['fichier'] ?? null;
    if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
        throw new ImportException('Aucun fichier reçu.');
    }
    if ($f['error'] === UPLOAD_ERR_NO_FILE) {
        throw new ImportException('Veuillez choisir un fichier à importer.');
    }
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new ImportException('Le fichier dépasse la taille maximale autorisée (5 Mo).');
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        throw new ImportException("L'envoi du fichier a échoué, veuillez réessayer.");
    }
    if ($f['size'] > IMPORT_TAILLE_MAX) {
        throw new ImportException('Le fichier dépasse la taille maximale autorisée (5 Mo).');
    }
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, IMPORT_EXTENSIONS, true)) {
        throw new ImportException('Format non accepté : choisissez un fichier .xlsx, .xls, .csv ou .txt.');
    }
    if (($ext === 'xlsx' || $ext === 'xls') && ($erreurZip = verifier_extension_zip()) !== null) {
        throw new ImportException($erreurZip);
    }
    return [$f['tmp_name'], $ext];
}

// Nettoyage : aperçus de plus de 24 h.
foreach (glob(IMPORT_DIR . '/*.json') ?: [] as $vieux) {
    if (filemtime($vieux) < time() - IMPORT_DUREE_APERCU) {
        @unlink($vieux);
    }
}

$repo = new RequeteRepository(db());
$erreurUpload = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? 'envoyer';

    if ($action === 'annuler') {
        oublier_apercu();
        redirect('import.php');
    }

    if ($action === 'confirmer') {
        $chemin = chemin_apercu($_SESSION['import_jeton'] ?? null);
        $analyse = $chemin !== null && is_file($chemin) ? json_decode((string) file_get_contents($chemin), true) : null;
        if (!is_array($analyse)) {
            oublier_apercu();
            flash('danger', "L'aperçu a expiré, veuillez renvoyer le fichier.");
            redirect('import.php');
        }
        try {
            $res = (new ImportService($repo))->enregistrer($analyse);
        } catch (Throwable $ex) {
            error_log('Import : échec de l\'enregistrement : ' . $ex);
            flash('danger', "L'import a échoué : aucune requête n'a été enregistrée.");
            redirect('import.php?apercu=1');
        }
        oublier_apercu();
        flash('success', "Import terminé : {$res['crees']} requête(s) créée(s), {$res['maj']} mise(s) à jour.");
        redirect('requetes.php');
    }

    // Envoi du fichier
    $tmp = null;
    try {
        [$source, $ext] = controler_envoi();
        $tmp = IMPORT_DIR . '/' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($source, $tmp)) {
            throw new ImportException("Impossible de stocker le fichier envoyé.");
        }
        $lignes = FileReader::read($tmp, $_FILES['fichier']['name']);
        $analyse = (new ImportService($repo))->analyser($lignes);
        oublier_apercu();
        $jeton = bin2hex(random_bytes(16));
        file_put_contents(chemin_apercu($jeton), json_encode($analyse, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $_SESSION['import_jeton'] = $jeton;
        $_SESSION['import_nom'] = basename((string) $_FILES['fichier']['name']);
        $redirige = true;
    } catch (ImportException $ex) {
        $erreurUpload = $ex->getMessage();
    } finally {
        if ($tmp !== null && is_file($tmp)) {
            unlink($tmp);
        }
    }
    if (!empty($redirige)) {
        redirect('import.php?apercu=1');
    }
}

// Aperçu
$analyse = null;
if (isset($_GET['apercu']) && $erreurUpload === null) {
    $chemin = chemin_apercu($_SESSION['import_jeton'] ?? null);
    if ($chemin !== null && is_file($chemin)) {
        $analyse = json_decode((string) file_get_contents($chemin), true);
    }
    if (!is_array($analyse)) {
        $analyse = null;
        flash('warning', "Aucun aperçu en cours : veuillez envoyer un fichier.");
        redirect('import.php');
    }
}

$titre = 'Importer des requêtes';
require __DIR__ . '/templates/header.php';

if ($analyse === null):
?>
<h1 class="h3 mb-3">Importer des requêtes</h1>
<?php if ($erreurUpload !== null): ?>
    <div class="alert alert-danger" role="alert"><?= e($erreurUpload) ?></div>
<?php endif; ?>
<div class="row g-3">
    <div class="col-lg-7">
        <form method="post" action="import.php" enctype="multipart/form-data" class="card card-body shadow-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="envoyer">
            <label for="fichier" class="form-label">Fichier à importer</label>
            <input type="file" class="form-control mb-3" id="fichier" name="fichier" accept=".xlsx,.xls,.csv,.txt" required>
            <div><button type="submit" class="btn btn-primary">Analyser le fichier</button></div>
        </form>
        <div class="card card-body shadow-sm mt-3">
            <h2 class="h6">Réponses du formulaire Google</h2>
            <p class="small mb-2">
                Ouvrez la feuille de réponses du formulaire, puis <em>Fichier &gt; Télécharger &gt; Microsoft Excel (.xlsx)</em>,
                et importez ce fichier ci-dessus. La colonne « Horodateur » devient la date de dépôt ; les requêtes déjà
                importées (même matricule, matière, semestre, année et type d'évaluation) sont ignorées.
            </p>
            <div><a class="btn btn-sm btn-outline-primary" href="formulaire_google.php">Créer le formulaire Google</a></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card card-body shadow-sm">
            <h2 class="h6">Comment ça marche</h2>
            <ul class="small mb-2">
                <li>Formats acceptés : .xlsx, .xls, .csv, .txt (5 Mo maximum).</li>
                <li>La ligne d'en-tête est reconnue automatiquement, même avec des noms de colonnes différents.</li>
                <li>Une ligne avec un Numéro existant met à jour la requête.</li>
                <li>Un aperçu vous est présenté : rien n'est enregistré avant votre confirmation.</li>
            </ul>
            <div class="d-flex gap-2">
                <a class="btn btn-sm btn-outline-secondary" href="modele.php?format=xlsx">Modèle Excel</a>
                <a class="btn btn-sm btn-outline-secondary" href="modele.php?format=csv">Modèle CSV</a>
            </div>
        </div>
    </div>
</div>
<?php
else:
    $r = $analyse['resume'];
    $aImporter = $r['creer'] + $r['maj'];
    $labels = fn(string $champ) => Referentiel::CHAMPS[$champ]['label'] ?? $champ;
    $cartes = [
        ['À créer', $r['creer'], 'success'],
        ['À mettre à jour', $r['maj'], 'primary'],
        ['Doublons ignorés', $r['doublon'], 'warning'],
        ['Erreurs', $r['erreur'], 'danger'],
    ];
    $actions = [
        'creer' => ['Créer', 'success'],
        'maj' => ['Mise à jour', 'primary'],
        'doublon' => ['Doublon', 'warning'],
        'erreur' => ['Erreur', 'danger'],
    ];
?>
<h1 class="h3 mb-1">Aperçu de l'import</h1>
<p class="text-muted">Fichier : <?= e($_SESSION['import_nom'] ?? '') ?> — rien n'est encore enregistré.</p>

<div class="row g-3 mb-3">
    <?php foreach ($cartes as [$label, $n, $couleur]): ?>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100 border-<?= $couleur ?>">
                <div class="card-body">
                    <div class="text-muted small"><?= e($label) ?></div>
                    <div class="display-6 text-<?= $couleur ?>"><?= (int) $n ?></div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="alert alert-info">
    <strong>Colonnes reconnues :</strong>
    <?= e(implode(', ', array_map($labels, array_values($analyse['entete'])))) ?>
</div>
<?php if ($analyse['inconnues'] !== []): ?>
    <div class="alert alert-secondary">
        <strong>Colonnes inconnues (ignorées) :</strong> <?= e(implode(', ', $analyse['inconnues'])) ?>
    </div>
<?php endif; ?>
<?php if ($analyse['manquants'] !== []): ?>
    <div class="alert alert-warning">
        <strong>Colonnes obligatoires absentes :</strong> <?= e(implode(', ', array_map($labels, $analyse['manquants']))) ?>
    </div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
            <tr>
                <th>Ligne</th><th>Action</th><th>Numéro</th><th>Matricule</th><th>Nom et prénom</th>
                <th>Matière</th><th>Statut</th><th class="text-end">Note initiale</th><th class="text-end">Note finale</th><th>Décision</th><th>Erreurs</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($analyse['lignes'] as $l):
                $d = $l['data'];
                [$libAction, $couleur] = $actions[$l['action']] ?? [$l['action'], 'secondary'];
                $numero = $d['numero'] ?? '';
                if ($numero === '' && isset($d['id'])) {
                    $numero = $repo->find((int) $d['id'])['numero'] ?? '';
                }
                ?>
                <tr>
                    <td><?= (int) $l['numLigne'] ?></td>
                    <td><span class="badge text-bg-<?= $couleur ?>"><?= e($libAction) ?></span></td>
                    <td><?= e((string) $numero) ?></td>
                    <td><?= e((string) ($d['matricule'] ?? '')) ?></td>
                    <td><?= e(trim(($d['nom'] ?? '') . ' ' . ($d['prenom'] ?? ''))) ?></td>
                    <td><?= e((string) ($d['matiere'] ?? '')) ?></td>
                    <td><?= e((string) ($d['statut'] ?? '')) ?></td>
                    <td class="text-end"><?= e(fmt_note($d['note_initiale'] ?? null)) ?></td>
                    <td class="text-end"><?= e(fmt_note($d['note_finale'] ?? null)) ?></td>
                    <td class="small"><?= e(mb_strimwidth((string) ($d['decision'] ?? ''), 0, 60, '…', 'UTF-8')) ?></td>
                    <td>
                        <?php if ($l['erreurs'] !== []): ?>
                            <ul class="mb-0 ps-3 small text-danger">
                                <?php foreach ($l['erreurs'] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if ($analyse['lignes'] === []): ?>
                <tr><td colspan="11" class="text-center text-muted py-3">Aucune ligne de données dans ce fichier.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="d-flex flex-wrap gap-2">
    <form method="post" action="import.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirmer">
        <button type="submit" class="btn btn-success"<?= $aImporter === 0 ? ' disabled' : '' ?>>Confirmer l'import (<?= $aImporter ?> ligne<?= $aImporter > 1 ? 's' : '' ?>)</button>
    </form>
    <form method="post" action="import.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="annuler">
        <button type="submit" class="btn btn-outline-secondary">Annuler</button>
    </form>
</div>
<?php endif; ?>
<?php require __DIR__ . '/templates/footer.php'; ?>
