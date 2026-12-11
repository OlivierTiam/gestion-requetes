<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

const PAR_PAGE = 20;
$repo = new RequeteRepository(db());

$filtres = [];
foreach (['q', 'statut', 'filiere', 'niveau', 'semestre', 'annee_academique'] as $cle) {
    $v = $_GET[$cle] ?? '';
    $filtres[$cle] = is_string($v) ? trim($v) : '';
}
$filtresActifs = array_filter($filtres, fn($v) => $v !== '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$resultat = $repo->search($filtres, $page, PAR_PAGE);
$total = $resultat['total'];
$nbPages = max(1, (int) ceil($total / PAR_PAGE));
if ($page > $nbPages) {
    $page = $nbPages;
    $resultat = $repo->search($filtres, $page, PAR_PAGE);
}
$lien = fn(array $extra) => '?' . http_build_query($extra + $filtresActifs);
$exportQuery = http_build_query($filtresActifs);

$selects = [
    'statut' => ['Statut', Referentiel::STATUTS],
    'filiere' => ['Filière', $repo->distinctValues('filiere')],
    'niveau' => ['Niveau', Referentiel::NIVEAUX],
    'semestre' => ['Semestre', $repo->distinctValues('semestre')],
    'annee_academique' => ['Année académique', $repo->distinctValues('annee_academique')],
];

$titre = 'Requêtes';
require __DIR__ . '/templates/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Requêtes</h1>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="requete_form.php">Nouvelle requête</a>
        <a class="btn btn-outline-success" href="export.php?format=xlsx<?= $exportQuery !== '' ? '&amp;' . e($exportQuery) : '' ?>">Exporter Excel</a>
        <a class="btn btn-outline-success" href="export.php?format=csv<?= $exportQuery !== '' ? '&amp;' . e($exportQuery) : '' ?>">Exporter CSV</a>
    </div>
</div>

<form method="get" action="requetes.php" class="card card-body shadow-sm mb-3">
    <div class="row g-2">
        <div class="col-12 col-lg-4">
            <label for="q" class="form-label small mb-1">Recherche</label>
            <input type="search" class="form-control" id="q" name="q" value="<?= e($filtres['q']) ?>" placeholder="Matricule, nom, prénom, matière, numéro">
        </div>
        <?php foreach ($selects as $cle => [$label, $options]): ?>
            <div class="col-6 col-md-4 col-lg">
                <label for="<?= $cle ?>" class="form-label small mb-1"><?= e($label) ?></label>
                <select class="form-select" id="<?= $cle ?>" name="<?= $cle ?>">
                    <option value="">Tous</option>
                    <?php foreach ($options as $o): ?>
                        <option value="<?= e($o) ?>"<?= $filtres[$cle] === $o ? ' selected' : '' ?>><?= e($o) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="mt-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Filtrer</button>
        <a href="requetes.php" class="btn btn-outline-secondary">Réinitialiser</a>
    </div>
</form>

<p class="text-muted"><?= $total ?> requête<?= $total > 1 ? 's' : '' ?> trouvée<?= $total > 1 ? 's' : '' ?></p>

<?php if ($total === 0): ?>
    <div class="alert alert-light border">Aucune requête ne correspond à votre recherche.</div>
<?php else: ?>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Numéro</th><th>Date de dépôt</th><th>Matricule</th><th>Étudiant</th><th>Filière / Niveau</th>
                        <th>Matière</th><th>Type</th><th class="text-end">Note initiale</th><th>Statut</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($resultat['rows'] as $r): ?>
                    <tr>
                        <td class="text-nowrap"><?= e($r['numero']) ?></td>
                        <td class="text-nowrap"><?= e(fmt_date($r['date_depot'])) ?></td>
                        <td><?= e($r['matricule']) ?></td>
                        <td><?= e(trim($r['nom'] . ' ' . $r['prenom'])) ?></td>
                        <td><?= e($r['filiere'] . ' / ' . $r['niveau']) ?></td>
                        <td><?= e($r['matiere']) ?></td>
                        <td><?= e($r['type_evaluation']) ?></td>
                        <td class="text-end"><?= e(fmt_note($r['note_initiale'])) ?></td>
                        <td><?= statut_badge($r['statut']) ?></td>
                        <td class="text-nowrap text-end">
                            <a class="btn btn-sm btn-outline-primary" href="requete.php?id=<?= (int) $r['id'] ?>">Voir</a>
                            <a class="btn btn-sm btn-outline-secondary" href="requete_form.php?id=<?= (int) $r['id'] ?>">Modifier</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($nbPages > 1): ?>
        <nav class="mt-3" aria-label="Pagination">
            <ul class="pagination justify-content-center flex-wrap">
                <li class="page-item<?= $page <= 1 ? ' disabled' : '' ?>">
                    <a class="page-link" href="<?= e($lien(['page' => $page - 1])) ?>">Précédent</a>
                </li>
                <?php for ($p = 1; $p <= $nbPages; $p++): ?>
                    <li class="page-item<?= $p === $page ? ' active' : '' ?>">
                        <a class="page-link" href="<?= e($lien(['page' => $p])) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item<?= $page >= $nbPages ? ' disabled' : '' ?>">
                    <a class="page-link" href="<?= e($lien(['page' => $page + 1])) ?>">Suivant</a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/templates/footer.php'; ?>
