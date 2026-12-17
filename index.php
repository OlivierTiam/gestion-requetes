<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$repo = new RequeteRepository(db());
$compteurs = $repo->countByStatut();
$total = array_sum($compteurs);
$nbArchives = $repo->countArchives();
$recentes = $repo->search([], 1, 5)['rows'];

$titre = 'Tableau de bord';
require __DIR__ . '/templates/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <h1 class="h3 mb-0">Tableau de bord</h1>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-primary" href="requete_form.php">Nouvelle requête</a>
        <a class="btn btn-outline-primary" href="import.php">Importer</a>
        <a class="btn btn-outline-secondary" href="requetes.php">Voir toutes les requêtes</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($compteurs as $statut => $n): ?>
        <div class="col-6 col-lg">
            <a class="text-decoration-none" href="requetes.php?statut=<?= e(urlencode($statut)) ?>">
                <div class="card stat-card shadow-sm h-100 border-<?= e(STATUT_BADGES[$statut]) ?>">
                    <div class="card-body">
                        <div class="text-muted small"><?= e($statut) ?></div>
                        <div class="display-6 text-<?= e(STATUT_BADGES[$statut]) ?>"><?= $n ?></div>
                    </div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
    <div class="col-6 col-lg">
        <div class="card stat-card shadow-sm h-100 border-dark">
            <div class="card-body">
                <div class="text-muted small">Total en cours de suivi</div>
                <div class="display-6"><?= $total ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg">
        <a class="text-decoration-none" href="archives.php">
            <div class="card stat-card shadow-sm h-100 border-light-subtle">
                <div class="card-body">
                    <div class="text-muted small">Archivées</div>
                    <div class="display-6 text-body-secondary"><?= $nbArchives ?></div>
                </div>
            </div>
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">Dernières requêtes</div>
    <?php if ($recentes === []): ?>
        <div class="card-body text-muted">Aucune requête pour le moment.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr><th>Numéro</th><th>Date de dépôt</th><th>Étudiant</th><th>Matière</th><th>Statut</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($recentes as $r): ?>
                    <tr>
                        <td><?= e($r['numero']) ?></td>
                        <td><?= e(fmt_date($r['date_depot'])) ?></td>
                        <td><?= e(trim($r['nom'] . ' ' . $r['prenom'])) ?></td>
                        <td><?= e($r['matiere']) ?></td>
                        <td><?= statut_badge($r['statut']) ?></td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="requete.php?id=<?= (int) $r['id'] ?>">Voir</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/templates/footer.php'; ?>
