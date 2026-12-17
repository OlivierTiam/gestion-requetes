<?php
/** Requête acceptée (ou du statut donné) traitée le $traitee ; renvoie son id. */
function archivage_requete(RequeteRepository $repo, string $matricule, string $statut = 'Acceptée', string $traitee = '2026-01-01'): int
{
    return $repo->create(requete_exemple([
        'matricule' => $matricule, 'statut' => $statut, 'note_finale' => $statut === 'Acceptée' ? '12' : '',
        'date_depot' => '2025-12-20', 'date_traitement' => in_array($statut, ['Acceptée', 'Rejetée'], true) ? $traitee : '',
    ]));
}

function test_archivage_apres_le_delai(): void
{
    $repo = repo_vide();
    $a = archivage_requete($repo, 'ACC');
    $r = archivage_requete($repo, 'REJ', 'Rejetée');
    archivage_requete($repo, 'ATT', 'En attente');
    archivage_requete($repo, 'COU', 'En cours');

    assert_eq(0, $repo->archiverAutomatiquement(30, '2026-01-30'), '29 jours : trop tôt');
    assert_eq(2, $repo->archiverAutomatiquement(30, '2026-01-31'), '30 jours pile : acceptée et rejetée');
    assert_eq('2026-01-31', $repo->find($a)['archivee_le']);
    assert_eq('2026-01-31', $repo->find($r)['archivee_le']);
    assert_eq(0, $repo->archiverAutomatiquement(30, '2027-06-01'), 'requêtes ouvertes jamais archivées, archives non retouchées');
    assert_eq('2026-01-31', $repo->find($a)['archivee_le'], "date d'archivage conservée");
}

function test_archivage_desactive(): void
{
    $repo = repo_vide();
    archivage_requete($repo, 'ACC');
    assert_eq(0, $repo->archiverAutomatiquement(0, '2027-01-01'));
    assert_eq(0, $repo->countArchives());
}

function test_archivage_vues_et_compteurs(): void
{
    $repo = repo_vide();
    $a = archivage_requete($repo, 'ACC');
    archivage_requete($repo, 'ATT', 'En attente');
    $repo->archiverAutomatiquement(30, '2026-03-01');

    assert_eq(['ATT'], array_column($repo->search([])['rows'], 'matricule'), 'par défaut : requêtes courantes');
    assert_eq(['ACC'], array_column($repo->search(['vue' => 'archives'])['rows'], 'matricule'));
    assert_eq(2, $repo->search(['vue' => 'toutes'])['total']);
    assert_eq(1, $repo->search(['vue' => 'nimporte'])['total'], 'vue inconnue = courantes');
    assert_eq(1, $repo->countArchives());
    assert_eq(['En attente' => 1, 'En cours' => 0, 'Acceptée' => 0, 'Rejetée' => 0], $repo->countByStatut(),
        'le tableau de bord ne compte pas les archives');
    assert_eq('ACC', $repo->findDuplicate($repo->find($a))['matricule'], "la détection de doublons d'import voit les archives");
}

function test_archivage_restauration_repousse_le_delai(): void
{
    $repo = repo_vide();
    $a = archivage_requete($repo, 'ACC');
    $repo->archiverAutomatiquement(30, '2026-02-01');
    $repo->restaurer($a, '2026-02-10');
    $r = $repo->find($a);
    assert_eq(null, $r['archivee_le']);
    assert_eq('2026-03-12', RequeteRepository::dateArchivagePrevue($r, 30));
    assert_eq(0, $repo->archiverAutomatiquement(30, '2026-03-11'), 'nouveau délai depuis la restauration');
    assert_eq(1, $repo->archiverAutomatiquement(30, '2026-03-12'));
}

function test_archivage_reouverture_desarchive(): void
{
    $repo = repo_vide();
    $a = archivage_requete($repo, 'ACC');
    $repo->archiverAutomatiquement(30, '2026-03-01');
    $repo->update($a, ['decision' => 'Précision ajoutée']);
    assert_eq('2026-03-01', $repo->find($a)['archivee_le'], 'une modification sans changement de statut garde l\'archive');
    $repo->update($a, ['statut' => 'En cours']);
    assert_eq(null, $repo->find($a)['archivee_le'], 'requête rouverte : de retour dans la liste');
}

function test_archivage_date_prevue(): void
{
    assert_eq('2026-01-31', RequeteRepository::dateArchivagePrevue(['statut' => 'Rejetée', 'date_traitement' => '2026-01-01'], 30));
    assert_eq(null, RequeteRepository::dateArchivagePrevue(['statut' => 'En cours', 'date_traitement' => null], 30));
    assert_eq(null, RequeteRepository::dateArchivagePrevue(['statut' => 'Acceptée', 'date_traitement' => '2026-01-01'], 0));
    assert_eq(null, RequeteRepository::dateArchivagePrevue(
        ['statut' => 'Acceptée', 'date_traitement' => '2026-01-01', 'archivee_le' => '2026-02-01'], 30), 'déjà archivée');
}

function test_mise_a_jour_schema_base_ancienne(): void
{
    db()->exec('ALTER TABLE requetes DROP INDEX idx_archivee, DROP COLUMN archivee_le, DROP COLUMN restauree_le');
    assert_eq(true, mettre_a_jour_schema(db()), 'colonnes ajoutées');
    $colonnes = db()->query('SHOW COLUMNS FROM requetes')->fetchAll(PDO::FETCH_COLUMN);
    assert_true(in_array('archivee_le', $colonnes, true) && in_array('restauree_le', $colonnes, true));
    assert_eq(false, mettre_a_jour_schema(db()), 'deuxième appel sans effet');
}
