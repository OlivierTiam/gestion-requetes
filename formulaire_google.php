<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$repo = new RequeteRepository(db());
$config = FormulaireGoogle::configurationParDefaut($repo, date('Y-m-d'));
$erreurs = [];
$script = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    ['config' => $config, 'erreurs' => $erreurs] = FormulaireGoogle::depuisSaisie($_POST);
    if ($erreurs === []) {
        $script = FormulaireGoogle::script($config, date('Y-m-d'));
        if (($_POST['action'] ?? '') === 'telecharger') {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="formulaire-requetes.gs"');
            header('Cache-Control: no-store');
            echo $script;
            exit;
        }
    }
}

$lignes = fn(array $valeurs) => implode("\n", $valeurs);
$titre = 'Formulaire Google';
require __DIR__ . '/templates/header.php';
?>
<h1 class="h3 mb-3">Formulaire Google pour les étudiants</h1>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <p class="mb-2">Les étudiants déposent leurs requêtes dans un formulaire Google ; vous importez ensuite leurs réponses ici pour les traiter.</p>
        <ol class="mb-0">
            <li><strong>Configurez</strong> ci-dessous les choix proposés aux étudiants, puis générez le script.</li>
            <li><strong>Créez le formulaire</strong> (une seule fois) : collez le script sur <code>script.google.com</code> et exécutez-le. Le formulaire et sa feuille de réponses sont créés dans votre Google Drive.</li>
            <li><strong>Partagez le lien</strong> du formulaire dans les groupes des étudiants.</li>
            <li><strong>Importez les réponses</strong> quand vous le souhaitez : dans la feuille de réponses, <em>Fichier &gt; Télécharger &gt; Microsoft Excel (.xlsx)</em>, puis menu <a href="import.php">Importer</a>. Vous pouvez réimporter la même feuille plus tard : les requêtes déjà importées sont reconnues et ignorées.</li>
        </ol>
    </div>
</div>

<?php if ($erreurs): ?>
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0">
            <?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form method="post" action="formulaire_google.php" id="config" class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">1. Configuration du formulaire</div>
    <div class="card-body">
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-lg-6">
                <label for="titre" class="form-label">Titre du formulaire</label>
                <input type="text" class="form-control" id="titre" name="titre" maxlength="120" required value="<?= e($config['titre']) ?>">
            </div>
            <div class="col-lg-6">
                <label for="description" class="form-label">Texte d'introduction <span class="text-muted small">(facultatif)</span></label>
                <textarea class="form-control" id="description" name="description" rows="2"><?= e($config['description']) ?></textarea>
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="annees" class="form-label">Années académiques</label>
                <textarea class="form-control" id="annees" name="annees" rows="3" aria-describedby="aide-listes"><?= e($lignes($config['annees'])) ?></textarea>
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="semestres" class="form-label">Semestres</label>
                <textarea class="form-control" id="semestres" name="semestres" rows="3" aria-describedby="aide-listes"><?= e($lignes($config['semestres'])) ?></textarea>
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="filieres" class="form-label">Filières</label>
                <textarea class="form-control" id="filieres" name="filieres" rows="6" aria-describedby="aide-listes aide-libre"><?= e($lignes($config['filieres'])) ?></textarea>
            </div>
            <div class="col-md-6 col-lg-3">
                <label for="matieres" class="form-label">Matières</label>
                <textarea class="form-control" id="matieres" name="matieres" rows="6" aria-describedby="aide-listes aide-libre"><?= e($lignes($config['matieres'])) ?></textarea>
            </div>
            <div class="col-12">
                <div id="aide-listes" class="form-text">Une valeur par ligne : les étudiants choisiront dans une liste déroulante, sans faute de frappe.</div>
                <div id="aide-libre" class="form-text">Filières, matières : laissez vide pour que les étudiants écrivent la valeur eux-mêmes (moins fiable pour les statistiques).</div>
            </div>
            <fieldset class="col-md-6">
                <legend class="form-label fs-6">Niveaux proposés</legend>
                <?php foreach (Referentiel::NIVEAUX as $i => $n): ?>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="niveau<?= $i ?>" name="niveaux[]" value="<?= e($n) ?>"<?= in_array($n, $config['niveaux'], true) ? ' checked' : '' ?>>
                        <label class="form-check-label" for="niveau<?= $i ?>"><?= e($n) ?></label>
                    </div>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="col-md-6">
                <legend class="form-label fs-6">Types d'évaluation proposés</legend>
                <?php foreach (Referentiel::TYPES_EVALUATION as $i => $t): ?>
                    <div class="form-check form-check-inline">
                        <input class="form-check-input" type="checkbox" id="type<?= $i ?>" name="types[]" value="<?= e($t) ?>"<?= in_array($t, $config['types'], true) ? ' checked' : '' ?>>
                        <label class="form-check-label" for="type<?= $i ?>"><?= e($t) ?></label>
                    </div>
                <?php endforeach; ?>
            </fieldset>
        </div>
        <p class="form-text mt-3 mb-0">
            Le formulaire demande aussi : matricule, nom, prénom, motif (<?= e(implode(', ', Referentiel::MOTIFS)) ?>),
            note obtenue (facultative, contrôlée entre 0 et 20) et une explication. La date de dépôt est celle de l'envoi du formulaire.
        </p>
    </div>
    <div class="card-footer bg-white">
        <button type="submit" name="action" value="generer" class="btn btn-primary"><?= $script === null ? 'Générer le script' : 'Mettre à jour le script' ?></button>
    </div>
</form>

<?php if ($script !== null): ?>
    <div class="card shadow-sm" id="script-google">
        <div class="card-header bg-white fw-semibold">2. Créer le formulaire dans Google</div>
        <div class="card-body">
            <ol>
                <li>Ouvrez <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener noreferrer">script.google.com</a> avec le compte Google qui doit posséder le formulaire (un nouveau projet s'ouvre).</li>
                <li>Effacez le contenu de l'éditeur, cliquez sur <strong>Copier le script</strong> ci-dessous et collez-le, puis enregistrez (icône disquette).</li>
                <li>Cliquez sur <strong>Exécuter</strong>. Google demande d'autoriser votre propre script à créer le formulaire et la feuille dans votre Drive : choisissez votre compte, puis, si l'avertissement « Google n'a pas validé cette application » s'affiche, <em>Paramètres avancés &gt; Accéder à … (non sécurisé)</em>, puis <em>Autoriser</em>.</li>
                <li>Le <strong>journal d'exécution</strong>, en bas, affiche le <strong>lien à partager aux étudiants</strong> et celui de la feuille de réponses. Vous les retrouverez aussi dans Google Drive.</li>
            </ol>
            <div class="alert alert-warning small">
                Ne modifiez pas les <strong>titres</strong> des questions dans Google Forms : l'application s'en sert pour reconnaître les colonnes à l'import.
                Pour changer les listes (nouvelle matière, nouveau semestre…), vous pouvez modifier les choix directement dans Google Forms.
            </div>
            <div class="d-flex flex-wrap gap-2 mb-2">
                <button type="button" class="btn btn-success" id="copier">Copier le script</button>
                <button type="submit" form="config" name="action" value="telecharger" class="btn btn-outline-secondary">Télécharger le script (.gs)</button>
                <span class="align-self-center small text-success d-none" id="copie-ok" role="status">Script copié.</span>
            </div>
            <label for="code" class="visually-hidden">Script Google Apps Script</label>
            <textarea class="form-control font-monospace small" id="code" rows="18" readonly spellcheck="false"><?= e($script) ?></textarea>
        </div>
    </div>
    <script>
    document.getElementById('copier').addEventListener('click', async function () {
        const zone = document.getElementById('code');
        try {
            await navigator.clipboard.writeText(zone.value);
        } catch (e) { // presse-papiers indisponible hors https/localhost : copie classique
            zone.select();
            document.execCommand('copy');
        }
        document.getElementById('copie-ok').classList.remove('d-none');
    });
    document.getElementById('script-google').scrollIntoView();
    </script>
<?php endif; ?>
<?php require __DIR__ . '/templates/footer.php'; ?>
