<?php
function repo_vide(): RequeteRepository
{
    db()->exec('TRUNCATE TABLE requetes');
    return new RequeteRepository(db());
}

function requete_exemple(array $surcharge = []): array
{
    return array_merge([
        'date_depot' => '2026-01-15',
        'matricule' => 'M001',
        'nom' => 'Diallo',
        'prenom' => 'Awa',
        'filiere' => 'Informatique',
        'niveau' => 'L2',
        'annee_academique' => '2025-2026',
        'semestre' => 'S3',
        'matiere' => 'Algorithmique',
        'type_evaluation' => 'Examen',
        'motif' => 'Erreur de calcul',
        'description' => '',
        'note_initiale' => '8.50',
        'note_finale' => '',
        'statut' => 'En attente',
        'decision' => '',
        'date_traitement' => '',
    ], $surcharge);
}

function test_create_genere_numero(): void
{
    $repo = repo_vide();
    $id = $repo->create(requete_exemple());
    assert_eq(1, $id, 'premier id');
    $r = $repo->find($id);
    assert_eq(sprintf('REQ-%s-0001', date('Y')), $r['numero'], 'numero genere');
    assert_eq($r['id'], $repo->findByNumero($r['numero'])['id'], 'findByNumero');
    assert_eq('Awa', $r['prenom'], 'prenom conserve');
    assert_eq(null, $r['description'], 'chaine vide -> NULL');
    assert_eq(null, $r['note_finale'], 'note finale vide -> NULL');
    $autre = $repo->create(requete_exemple(['numero' => 'REQ-1999-9999']));
    assert_eq(sprintf('REQ-%s-0002', date('Y')), $repo->find($autre)['numero'], 'numero ignore dans data');
}

function test_statut_traite_remplit_date(): void
{
    $repo = repo_vide();
    $id = $repo->create(requete_exemple(['statut' => 'Rejetée']));
    assert_eq(date('Y-m-d'), $repo->find($id)['date_traitement'], 'create Rejetée');

    $id2 = $repo->create(requete_exemple());
    assert_eq(null, $repo->find($id2)['date_traitement'], 'en attente sans date');
    $repo->update($id2, requete_exemple(['statut' => 'Acceptée', 'note_finale' => '12']));
    $r = $repo->find($id2);
    assert_eq(date('Y-m-d'), $r['date_traitement'], 'update Acceptée');
    assert_eq('12.00', $r['note_finale'], 'note finale');

    $id3 = $repo->create(requete_exemple(['statut' => 'Rejetée', 'date_traitement' => '2026-02-01']));
    assert_eq('2026-02-01', $repo->find($id3)['date_traitement'], 'date fournie conservee');

    $repo->delete($id3);
    assert_eq(null, $repo->find($id3), 'delete');
}

function test_search_filtre_statut_et_q(): void
{
    $repo = repo_vide();
    $repo->create(requete_exemple(['matricule' => 'A1', 'nom' => 'Ba', 'date_depot' => '2026-01-01']));
    $repo->create(requete_exemple(['matricule' => 'A2', 'nom' => 'Sow', 'statut' => 'En cours', 'date_depot' => '2026-01-02']));
    $repo->create(requete_exemple(['matricule' => 'A3', 'nom' => 'Sow', 'statut' => 'En cours', 'niveau' => 'L3', 'date_depot' => '2026-01-03']));

    $res = $repo->search(['statut' => 'En cours', 'q' => 'Sow']);
    assert_eq(2, $res['total'], 'total');
    assert_eq('A3', $res['rows'][0]['matricule'], 'tri date_depot DESC');

    assert_eq(1, $repo->search(['q' => 'A1'])['total'], 'q matricule');
    assert_eq(1, $repo->search(['niveau' => 'L3'])['total'], 'niveau');
    assert_eq(3, $repo->search([])['total'], 'sans filtre');
    assert_eq(3, $repo->search([], 1, 2)['total'], 'total independant de la pagination');
    assert_eq(2, count($repo->search([], 1, 2)['rows']), 'page 1');
    assert_eq(1, count($repo->search([], 2, 2)['rows']), 'page 2');
    assert_eq(3, count($repo->search([], 1, 0)['rows']), 'sans limite');
    assert_eq(0, $repo->search(['q' => "x' OR '1'='1"])['total'], 'injection neutralisee');
}

function test_count_by_statut_toutes_cles(): void
{
    $repo = repo_vide();
    $repo->create(requete_exemple(['statut' => 'En cours']));
    $repo->create(requete_exemple(['statut' => 'En cours']));
    $c = $repo->countByStatut();
    assert_eq(Referentiel::STATUTS, array_keys($c), 'cles');
    assert_eq(2, $c['En cours'], 'En cours');
    assert_eq(0, $c['Acceptée'], 'Acceptée');
}

function test_find_duplicate(): void
{
    $repo = repo_vide();
    $id = $repo->create(requete_exemple());
    assert_eq($id, $repo->findDuplicate(requete_exemple())['id'], 'doublon trouve');
    assert_eq(null, $repo->findDuplicate(requete_exemple(['matiere' => 'Autre'])), 'matiere differente');
    assert_eq(null, $repo->findDuplicate(requete_exemple(['type_evaluation' => 'TP'])), 'type different');
}

function test_distinct_values(): void
{
    $repo = repo_vide();
    $repo->create(requete_exemple(['filiere' => 'Physique']));
    $repo->create(requete_exemple(['filiere' => 'Informatique']));
    $repo->create(requete_exemple(['filiere' => 'Informatique']));
    assert_eq(['Informatique', 'Physique'], $repo->distinctValues('filiere'), 'filieres triees');
    try {
        $repo->distinctValues('nom; DROP TABLE requetes');
        assert_true(false, 'exception attendue');
    } catch (InvalidArgumentException $e) {
        assert_true(true);
    }
}

function test_update_statut_seul_conserve_date_existante(): void
{
    $repo = repo_vide();
    $id = $repo->create(requete_exemple(['statut' => 'Acceptée', 'note_finale' => '12', 'date_traitement' => '2026-02-01']));
    $repo->update($id, ['statut' => 'Rejetée']);
    assert_eq('2026-02-01', $repo->find($id)['date_traitement'], 'date en base conservée');
    assert_eq('Rejetée', $repo->find($id)['statut'], 'statut modifié');
}

function test_update_statut_seul_remplit_date_vide(): void
{
    $repo = repo_vide();
    $id = $repo->create(requete_exemple());
    $repo->update($id, ['statut' => 'Rejetée']);
    assert_eq(date('Y-m-d'), $repo->find($id)['date_traitement'], 'date du jour');
}

function test_date_traitement_effacee_si_statut_non_final(): void
{
    $repo = repo_vide();
    $id = $repo->create(requete_exemple(['statut' => 'Rejetée']));
    assert_true($repo->find($id)['date_traitement'] !== null, 'date remplie pour Rejetée');
    $repo->update($id, ['statut' => 'En cours', 'date_traitement' => '2026-02-01']);
    assert_eq(null, $repo->find($id)['date_traitement'], 'En cours => pas de date');
    $id2 = $repo->create(requete_exemple(['statut' => 'En attente', 'date_traitement' => '2026-02-01']));
    assert_eq(null, $repo->find($id2)['date_traitement'], 'En attente => pas de date');
    $repo->update($id, ['statut' => 'Acceptée', 'note_finale' => '12']);
    assert_eq(date('Y-m-d'), $repo->find($id)['date_traitement'], 'Acceptée => aujourd\'hui');
}
