<?php
require_once __DIR__ . '/src/bootstrap.php';
require_login();

$filtres = filtres_statistiques_depuis_get();
$par = granularite_depuis_get();
$repo = new RequeteRepository(db());
$stats = new Statistiques(db(), $filtres, DELAI_ALERTE_JOURS);
$periode = $stats->periode();

$resume = $stats->resume();
$parMatiere = $stats->parDimension('matiere');
$parMotif = $stats->parDimension('motif');
$parFiliere = $stats->parDimension('filiere');
$parNiveau = $stats->parDimension('niveau');
$parType = $stats->parDimension('type_evaluation');
$evolution = $stats->evolution($par);
$enRetard = $stats->enRetard();

$selects = [
    'annee_academique' => ['Année académique', $repo->distinctValues('annee_academique')],
    'semestre' => ['Semestre', $repo->distinctValues('semestre')],
    'filiere' => ['Filière', $repo->distinctValues('filiere')],
    'niveau' => ['Niveau', Referentiel::NIVEAUX],
];
$filtresActifs = array_filter($filtres, fn($v) => $v !== '');
$exportQuery = http_build_query($filtresActifs + ($par !== 'auto' ? ['par' => $par] : []));
$libellesFiltres = libelles_filtres_statistiques($filtres);
/** Lien vers ces statistiques avec une autre période (les autres filtres et la granularité sont conservés). */
$lienPeriode = function (Periode $p) use ($filtres, $par): string {
    $params = array_filter($p->parametres() + $filtres, fn($v) => $v !== '') + ($par !== 'auto' ? ['par' => $par] : []);
    return 'statistiques.php' . ($params ? '?' . http_build_query($params) : '');
};
$precedente = $periode->decaler(-1);
$suivante = $periode->decaler(1);
$nomsGranularite = ['jour' => 'par jour', 'semaine' => 'par semaine', 'mois' => 'par mois'];

$couleurs = ['En attente' => 'secondary', 'En cours' => 'primary', 'Acceptée' => 'success', 'Rejetée' => 'danger'];
$pct = fn(int $n, int $sur): float => $sur > 0 ? round($n * 100 / $sur, 1) : 0.0;

/** Tableau d'une répartition (matière, motif, filière…), avec barre proportionnelle au nombre de requêtes. */
$tableau = function (string $titreColonne, array $lignes) use ($pct): void {
    $max = max(array_column($lignes, 'total') ?: [1]);
    ?>
    <div class="table-responsive">
        <table class="table table-sm mb-0 stats-table">
            <thead class="table-light">
                <tr>
                    <th><?= e($titreColonne) ?></th>
                    <th class="text-end">Requêtes</th>
                    <th class="text-end">Acceptées</th>
                    <th class="text-end">Rejetées</th>
                    <th class="text-end" title="En attente ou en cours">Non traitées</th>
                    <th class="text-end">Taux d'acceptation</th>
                    <th class="text-end">Gain moyen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lignes as $l): ?>
                    <tr>
                        <td>
                            <?= e($l['valeur']) ?>
                            <div class="progress stats-barre mt-1" role="presentation">
                                <div class="progress-bar bg-info" style="width: <?= $pct($l['total'], $max) ?>%"></div>
                            </div>
                        </td>
                        <td class="text-end fw-semibold"><?= $l['total'] ?></td>
                        <td class="text-end"><?= $l['acceptees'] ?></td>
                        <td class="text-end"><?= $l['rejetees'] ?></td>
                        <td class="text-end"><?= $l['ouvertes'] ?></td>
                        <td class="text-end"><?= $l['taux'] === null ? '—' : fmt_nombre($l['taux']) . ' %' ?></td>
                        <td class="text-end"><?= fmt_gain($l['gain_moyen']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php
};

$titre = 'Statistiques';
require __DIR__ . '/templates/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h3 mb-0">Statistiques</h1>
    <div class="d-flex flex-wrap gap-2 no-print">
        <a class="btn btn-outline-success" href="statistiques_export.php<?= $exportQuery !== '' ? '?' . e($exportQuery) : '' ?>">Exporter Excel</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()">Imprimer</button>
    </div>
</div>

<p class="print-only text-muted">
    Édité le <?= e(date('d/m/Y')) ?> — Période : <?= e($periode->libelle()) ?> — <?= $libellesFiltres ? e(implode(' · ', $libellesFiltres)) : 'Toutes les requêtes' ?>
</p>

<form method="get" action="statistiques.php" class="card card-body shadow-sm mb-4 no-print">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="small text-muted me-1">Période :</span>
        <?php foreach (Periode::raccourcis(date('Y-m-d')) as $label => $raccourci): ?>
            <?php $actif = $raccourci->parametres() === $periode->parametres(); ?>
            <a class="btn btn-sm <?= $actif ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e($lienPeriode($raccourci)) ?>"<?= $actif ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <?php if ($precedente !== null): ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e($lienPeriode($precedente)) ?>" title="<?= e($precedente->libelle()) ?>">‹ Précédent</a>
        <?php endif; ?>
        <strong class="mx-1"><?= e($periode->libelle()) ?></strong>
        <?php if ($suivante !== null): ?>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e($lienPeriode($suivante)) ?>" title="<?= e($suivante->libelle()) ?>">Suivant ›</a>
        <?php endif; ?>
    </div>
    <div class="row g-2 align-items-end mb-2">
        <div class="col-6 col-md-3">
            <label for="du" class="form-label small mb-1">Déposées du</label>
            <input type="date" class="form-control" id="du" name="du" value="<?= e($periode->du ?? '') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="au" class="form-label small mb-1">au</label>
            <input type="date" class="form-control" id="au" name="au" value="<?= e($periode->au ?? '') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="par" class="form-label small mb-1">Évolution</label>
            <select class="form-select" id="par" name="par">
                <?php foreach (Periode::GRANULARITES as $valeur => $label): ?>
                    <option value="<?= e($valeur) ?>"<?= $par === $valeur ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="row g-2 align-items-end">
        <?php foreach ($selects as $cle => [$label, $options]): ?>
            <div class="col-6 col-md-3">
                <label for="<?= $cle ?>" class="form-label small mb-1"><?= e($label) ?></label>
                <select class="form-select" id="<?= $cle ?>" name="<?= $cle ?>">
                    <option value="">Tous</option>
                    <?php foreach ($options as $o): ?>
                        <option value="<?= e($o) ?>"<?= ($filtres[$cle] ?? '') === $o ? ' selected' : '' ?>><?= e($o) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="mt-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Filtrer</button>
        <a href="statistiques.php" class="btn btn-outline-secondary">Réinitialiser</a>
    </div>
</form>

<?php if ($resume['total'] === 0): ?>
    <div class="alert alert-light border">Aucune requête déposée sur cette période ne correspond à ces filtres : pas de statistiques à afficher.</div>
<?php else: ?>

<div class="row g-3 mb-4">
    <?php
    $cartes = [
        ['Requêtes', (string) $resume['total'], 'dark', ''],
        ["Taux d'acceptation", $resume['taux_acceptation'] === null ? '—' : fmt_nombre($resume['taux_acceptation']) . ' %', 'success', 'parmi les requêtes décidées'],
        ['Gain moyen', fmt_gain($resume['gain_moyen']), 'info', 'points par requête acceptée'],
        ['Passent la moyenne', (string) $resume['passes_moyenne'], 'primary', 'étudiants passés de moins de 10 à 10 ou plus'],
        ['Délai moyen', $resume['delai_moyen'] === null ? '—' : fmt_nombre($resume['delai_moyen']) . ' j', 'secondary', 'entre dépôt et décision'],
        ['En retard', (string) $resume['en_retard'], $resume['en_retard'] > 0 ? 'danger' : 'secondary', 'non traitées depuis plus de ' . $stats->seuilRetard() . ' jours'],
    ];
    foreach ($cartes as [$label, $valeur, $couleur, $aide]): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="card stat-card border-<?= $couleur ?> h-100">
                <div class="card-body">
                    <div class="text-muted small"><?= e($label) ?></div>
                    <div class="display-6 text-<?= $couleur ?>"><?= e($valeur) ?></div>
                    <?php if ($aide !== ''): ?><div class="small text-muted"><?= e($aide) ?></div><?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Répartition par statut <span class="text-muted fw-normal small">— archives comprises</span></div>
            <div class="card-body">
                <div class="progress stats-empilee mb-3" role="img" aria-label="Répartition par statut">
                    <?php foreach ($resume['par_statut'] as $statut => $n): if ($n === 0) { continue; } ?>
                        <div class="progress-bar bg-<?= $couleurs[$statut] ?>" style="width: <?= $pct($n, $resume['total']) ?>%" title="<?= e($statut) ?> : <?= $n ?>"></div>
                    <?php endforeach; ?>
                </div>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($resume['par_statut'] as $statut => $n): ?>
                        <li class="d-flex justify-content-between border-bottom py-1">
                            <span><span class="legende bg-<?= $couleurs[$statut] ?>"></span><?= e($statut) ?></span>
                            <span><strong><?= $n ?></strong> <span class="text-muted">(<?= fmt_nombre($pct($n, $resume['total'])) ?> %)</span></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Motifs de réclamation</div>
            <div class="card-body">
                <?php foreach ($parMotif as $m): ?>
                    <div class="mb-2">
                        <div class="d-flex justify-content-between small">
                            <span><?= e($m['valeur']) ?></span>
                            <span><strong><?= $m['total'] ?></strong> requête<?= $m['total'] > 1 ? 's' : '' ?> · taux d'acceptation : <?= $m['taux'] === null ? '—' : fmt_nombre($m['taux']) . ' %' ?></span>
                        </div>
                        <div class="progress stats-barre" role="presentation">
                            <div class="progress-bar bg-warning" style="width: <?= $pct($m['total'], $resume['total']) ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Par matière <span class="text-muted fw-normal small">— les plus réclamées en premier</span></div>
    <?php $tableau('Matière', $parMatiere); ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Par filière</div>
            <?php $tableau('Filière', $parFiliere); ?>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Par niveau</div>
            <?php $tableau('Niveau', $parNiveau); ?>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Par type d'évaluation</div>
    <?php $tableau("Type d'évaluation", $parType); ?>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">
        Évolution des dépôts <span class="text-muted fw-normal small">— <?= e($nomsGranularite[$evolution['par']]) ?></span>
    </div>
    <div class="card-body">
        <?php if ($evolution['ajustee']): ?>
            <p class="small text-muted">Période trop longue pour un affichage <?= e($nomsGranularite[$par]) ?> : affichage <?= e($nomsGranularite[$evolution['par']]) ?>.</p>
        <?php endif; ?>
        <?php $maxEvolution = max(array_column($evolution['colonnes'], 'total') ?: [1]) ?: 1; ?>
        <div class="stats-mois stats-evolution-<?= e($evolution['par']) ?>">
            <?php foreach ($evolution['colonnes'] as $c): ?>
                <div class="stats-mois-col" title="<?= e($c['libelle']) ?> : <?= $c['total'] ?>">
                    <div class="small fw-semibold<?= $c['total'] === 0 ? ' text-body-tertiary' : '' ?>"><?= $c['total'] ?></div>
                    <div class="stats-mois-zone">
                        <div class="stats-mois-barre bg-primary" style="height: <?= $pct($c['total'], $maxEvolution) ?>%"></div>
                    </div>
                    <div class="small text-muted text-nowrap"><?= e($c['court']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white fw-semibold">
        Requêtes non traitées depuis plus de <?= $stats->seuilRetard() ?> jours
        <span class="badge text-bg-<?= $enRetard ? 'danger' : 'secondary' ?> ms-1"><?= count($enRetard) ?></span>
    </div>
    <?php if (!$enRetard): ?>
        <div class="card-body text-muted">Aucune requête en retard.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light">
                    <tr><th>Numéro</th><th>Déposée le</th><th>Étudiant</th><th>Matière</th><th>Statut</th><th class="text-end">Attente</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($enRetard as $r): ?>
                        <tr>
                            <td><a href="requete.php?id=<?= $r['id'] ?>"><?= e($r['numero']) ?></a></td>
                            <td><?= e(fmt_date($r['date_depot'])) ?></td>
                            <td><?= e(trim($r['nom'] . ' ' . $r['prenom'])) ?> <span class="text-muted small"><?= e($r['matricule']) ?></span></td>
                            <td><?= e($r['matiere']) ?></td>
                            <td><?= statut_badge($r['statut']) ?></td>
                            <td class="text-end fw-semibold text-danger"><?= $r['jours'] ?> j</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php endif; ?>
<?php require __DIR__ . '/templates/footer.php'; ?>
