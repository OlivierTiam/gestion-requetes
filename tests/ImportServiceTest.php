<?php
/** Dépôt de test dont la 2e création échoue (simule une erreur PDO en cours d'enregistrement). */
class RequeteRepositoryEchec2 extends RequeteRepository
{
    private int $appels = 0;

    public function create(array $data): int
    {
        if (++$this->appels === 2) {
            throw new PDOException('Erreur simulée à la 2e création');
        }
        return parent::create($data);
    }
}

function import_repo_vide(): RequeteRepository
{
    db()->exec('TRUNCATE TABLE requetes');
    return new RequeteRepository(db());
}

function import_entete(): array
{
    return array_map(fn($def) => $def['label'], array_values(Referentiel::CHAMPS));
}

/** Ligne de fichier complète (ordre de Referentiel::CHAMPS) ; $v surcharge par nom de champ. */
function import_ligne(array $v = []): array
{
    $base = [
        'numero' => '', 'date_depot' => '2026-01-15', 'matricule' => 'M001', 'nom' => 'Diallo', 'prenom' => 'Awa',
        'filiere' => 'Informatique', 'niveau' => 'L2', 'annee_academique' => '2025-2026', 'semestre' => 'S3',
        'matiere' => 'Algorithmique', 'type_evaluation' => 'Examen', 'motif' => 'Erreur de calcul',
        'description' => '', 'note_initiale' => '8,5', 'note_finale' => '', 'statut' => 'En attente',
        'decision' => '', 'date_traitement' => '',
    ];
    return array_values(array_merge($base, $v));
}

function test_analyse_resume(): void
{
    $repo = import_repo_vide();
    $existant = $repo->create(requete_exemple(['matricule' => 'E1']));
    $numero = $repo->find($existant)['numero'];
    $svc = new ImportService($repo);

    $analyse = $svc->analyser([
        2 => import_entete(),
        3 => import_ligne(['matricule' => 'N1']),
        4 => import_ligne(['matricule' => 'N2', 'niveau' => 'L9']),
        5 => import_ligne(['matricule' => 'E1', 'matiere' => 'Algorithmique', 'semestre' => 'S3']),
        6 => import_ligne(['numero' => $numero, 'statut' => 'En cours']),
    ]);

    assert_eq(['creer' => 1, 'maj' => 1, 'doublon' => 1, 'erreur' => 1], $analyse['resume'], 'resume');
    assert_eq([3, 4, 5, 6], array_column($analyse['lignes'], 'numLigne'), 'numLigne = clé du fichier');
    assert_eq(['creer', 'erreur', 'doublon', 'maj'], array_column($analyse['lignes'], 'action'), 'actions');
    assert_eq([], $analyse['manquants'], 'aucun manquant');
    assert_eq('numero', $analyse['entete'][0], 'entete = position => champ');
    assert_eq($existant, $analyse['lignes'][3]['data']['id'], 'id sur maj');
    assert_true(count($analyse['lignes'][1]['erreurs']) === 1, 'erreur niveau');
    assert_true(str_contains($analyse['lignes'][2]['erreurs'][0], $numero), 'doublon cite le numéro existant');
    assert_eq($analyse, json_decode(json_encode($analyse), true), 'JSON aller-retour identique');
}

function test_aller_retour_export_import(): void
{
    $repo = import_repo_vide();
    $a = $repo->create(requete_exemple(['matricule' => 'A1']));
    $b = $repo->create(requete_exemple(['matricule' => 'A2', 'statut' => 'En cours']));
    $lignes = [1 => import_entete()];
    foreach ([$a, $b] as $i => $id) {
        $r = $repo->find($id);
        $lignes[$i + 2] = array_map(fn($c) => (string)($r[$c] ?? ''), array_keys(Referentiel::CHAMPS));
    }
    // changer un statut dans le « fichier » exporté
    $posStatut = array_search('statut', array_keys(Referentiel::CHAMPS), true);
    $lignes[2][$posStatut] = 'Rejetée';

    $svc = new ImportService($repo);
    $analyse = $svc->analyser($lignes);
    assert_eq(2, $analyse['resume']['maj'], 'maj = 2');
    assert_eq(0, $analyse['resume']['creer'], 'creer = 0');
    assert_eq(0, $analyse['resume']['erreur'], 'aucune erreur');

    $res = $svc->enregistrer($analyse);
    assert_eq(['crees' => 0, 'maj' => 2], $res, 'enregistrement');
    assert_eq(2, $repo->search([])['total'], 'total inchangé');
    assert_eq('Rejetée', $repo->find($a)['statut'], 'statut modifié');
    assert_eq('En cours', $repo->find($b)['statut'], 'autre ligne inchangée');
}

function test_doublon_ignore(): void
{
    $repo = import_repo_vide();
    $repo->create(requete_exemple());
    $svc = new ImportService($repo);
    $analyse = $svc->analyser([1 => import_entete(), 2 => import_ligne(), 3 => import_ligne(['matricule' => 'Z9'])]);
    assert_eq('doublon', $analyse['lignes'][0]['action'], 'doublon détecté');
    $res = $svc->enregistrer($analyse);
    assert_eq(['crees' => 1, 'maj' => 0], $res, 'seule la ligne valide est créée');
    assert_eq(2, $repo->search([])['total'], 'doublon non inséré');
}

function test_doublon_dans_le_fichier(): void
{
    $repo = import_repo_vide();
    $svc = new ImportService($repo);
    $analyse = $svc->analyser([
        1 => ['Titre'],
        3 => import_entete(),
        4 => import_ligne(),
        5 => import_ligne(['prenom' => 'Autre']),
    ]);
    assert_eq(['creer', 'doublon'], array_column($analyse['lignes'], 'action'), 'actions');
    assert_eq([4, 5], array_column($analyse['lignes'], 'numLigne'), 'lignes après l\'en-tête seulement');
    assert_eq('Doublon de la ligne 4 du fichier.', $analyse['lignes'][1]['erreurs'][0], 'message');
    assert_eq(['crees' => 1, 'maj' => 0], $svc->enregistrer($analyse), 'une seule création');
}

function test_numero_inconnu_erreur(): void
{
    $repo = import_repo_vide();
    $svc = new ImportService($repo);
    $analyse = $svc->analyser([1 => import_entete(), 2 => import_ligne(['numero' => 'REQ-2026-0099'])]);
    assert_eq('erreur', $analyse['lignes'][0]['action'], 'action');
    assert_eq(['Numéro de requête inconnu : REQ-2026-0099'], $analyse['lignes'][0]['erreurs'], 'message');
    assert_eq(['crees' => 0, 'maj' => 0], $svc->enregistrer($analyse), 'rien enregistré');
}

function test_maj_partielle_numero_statut_note(): void
{
    $repo = import_repo_vide();
    $id = $repo->create(requete_exemple(['decision' => 'À revoir']));
    $avant = $repo->find($id);
    $svc = new ImportService($repo);
    $analyse = $svc->analyser([
        1 => ['Numéro', 'Statut', 'Note finale'],
        2 => [$avant['numero'], 'Acceptée', '14'],
    ]);
    assert_true($analyse['manquants'] !== [], 'colonnes obligatoires absentes du fichier');
    assert_eq('maj', $analyse['lignes'][0]['action'], 'maj malgré les manquants');
    assert_eq([], $analyse['lignes'][0]['erreurs'], 'pas d\'erreur');
    assert_eq(['crees' => 0, 'maj' => 1], $svc->enregistrer($analyse), 'enregistrement');

    $apres = $repo->find($id);
    assert_eq('Acceptée', $apres['statut'], 'statut');
    assert_eq('14.00', $apres['note_finale'], 'note finale');
    assert_eq(date('Y-m-d'), $apres['date_traitement'], 'date de traitement remplie');
    foreach (['matricule', 'nom', 'matiere', 'note_initiale', 'decision', 'date_depot', 'numero'] as $c) {
        assert_eq($avant[$c], $apres[$c], "$c conservé");
    }
}

function test_fichier_partiel_sans_numero_donne_erreurs(): void
{
    $svc = new ImportService(import_repo_vide());
    $analyse = $svc->analyser([1 => ['Matricule', 'Nom', 'Statut'], 2 => ['M1', 'Ba', 'En attente']]);
    assert_eq('erreur', $analyse['lignes'][0]['action'], 'création impossible sans champs obligatoires');
}

function test_transaction_rollback(): void
{
    db()->exec('TRUNCATE TABLE requetes');
    $repo = new RequeteRepositoryEchec2(db());
    $svc = new ImportService($repo);
    $analyse = $svc->analyser([
        1 => import_entete(),
        2 => import_ligne(['matricule' => 'R1']),
        3 => import_ligne(['matricule' => 'R2']),
    ]);
    assert_eq(2, $analyse['resume']['creer'], 'deux créations prévues');
    try {
        $svc->enregistrer($analyse);
        assert_true(false, 'exception attendue');
    } catch (PDOException $e) {
        assert_true(true);
    }
    assert_eq(0, (int)db()->query('SELECT COUNT(*) FROM requetes')->fetchColumn(), 'rollback : 0 ligne');
}
