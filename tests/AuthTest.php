<?php
function auth_tmp_verrou(): string
{
    return sys_get_temp_dir() . '/verrou_test_' . bin2hex(random_bytes(4)) . '.lock';
}

function test_est_installe_verrou_perime_sans_compte(): void
{
    db()->exec('TRUNCATE TABLE utilisateurs');
    $verrou = auth_tmp_verrou();
    file_put_contents($verrou, 'x');
    assert_eq(false, est_installe($verrou, 'db'), 'verrou sans compte');
    assert_true(!is_file($verrou), 'verrou périmé supprimé');
}

function test_est_installe_base_absente_supprime_le_verrou(): void
{
    $verrou = auth_tmp_verrou();
    file_put_contents($verrou, 'x');
    $absente = fn() => throw new PDOException("SQLSTATE[HY000] [1049] Unknown database 'x'", 1049);
    assert_eq(false, est_installe($verrou, $absente));
    assert_true(!is_file($verrou), 'verrou supprimé');
}

function test_est_installe_serveur_injoignable_garde_le_verrou(): void
{
    $verrou = auth_tmp_verrou();
    file_put_contents($verrou, 'x');
    $hs = fn() => throw new PDOException('SQLSTATE[HY000] [2002] Connection refused', 2002);
    assert_eq(true, est_installe($verrou, $hs));
    assert_true(is_file($verrou), 'verrou conservé');
    unlink($verrou);
    assert_eq(false, est_installe($verrou, $hs), 'sans verrou et serveur HS');
}

function test_est_installe_avec_compte(): void
{
    db()->exec('TRUNCATE TABLE utilisateurs');
    db()->exec("INSERT INTO utilisateurs (login, mot_de_passe, nom) VALUES ('t', 'x', 'T')");
    $verrou = auth_tmp_verrou();
    assert_eq(true, est_installe($verrou, 'db'), 'compte sans verrou');
    assert_true(is_file($verrou), 'verrou recréé');
    assert_eq(true, est_installe($verrou, 'db'), 'compte avec verrou');
    unlink($verrou);
    db()->exec('TRUNCATE TABLE utilisateurs');
}

function auth_creer_compte(string $mdp): int
{
    db()->exec('TRUNCATE TABLE utilisateurs');
    db()->prepare('INSERT INTO utilisateurs (login, mot_de_passe, nom) VALUES (?, ?, ?)')
        ->execute(['prof', password_hash($mdp, PASSWORD_DEFAULT), 'Professeur']);
    return (int) db()->lastInsertId();
}

function auth_hash(int $id): string
{
    $st = db()->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = ?');
    $st->execute([$id]);
    return (string) $st->fetchColumn();
}

function test_changer_mot_de_passe_ok(): void
{
    $id = auth_creer_compte('ancienMDP1');
    assert_eq([], changer_mot_de_passe(db(), $id, 'ancienMDP1', 'nouveauMDP2', 'nouveauMDP2'));
    assert_true(password_verify('nouveauMDP2', auth_hash($id)), 'nouveau mot de passe enregistré');
    assert_true(!password_verify('ancienMDP1', auth_hash($id)), 'ancien mot de passe refusé');
}

function test_changer_mot_de_passe_actuel_faux(): void
{
    $id = auth_creer_compte('ancienMDP1');
    assert_eq(['Le mot de passe actuel est incorrect.'], changer_mot_de_passe(db(), $id, 'mauvais', 'nouveauMDP2', 'nouveauMDP2'));
    assert_true(password_verify('ancienMDP1', auth_hash($id)), 'rien changé');
}

function test_changer_mot_de_passe_regles(): void
{
    $id = auth_creer_compte('ancienMDP1');
    assert_eq(['Le nouveau mot de passe doit contenir au moins 8 caractères.'], changer_mot_de_passe(db(), $id, 'ancienMDP1', 'court', 'court'));
    assert_eq(['Les deux nouveaux mots de passe ne sont pas identiques.'], changer_mot_de_passe(db(), $id, 'ancienMDP1', 'nouveauMDP2', 'nouveauMDP3'));
    assert_eq(["Le nouveau mot de passe doit être différent de l'actuel."], changer_mot_de_passe(db(), $id, 'ancienMDP1', 'ancienMDP1', 'ancienMDP1'));
    // 8 caractères accentués = 8 caractères, pas 16 octets
    assert_eq([], changer_mot_de_passe(db(), $id, 'ancienMDP1', 'éééééééé', 'éééééééé'));
    assert_true(password_verify('éééééééé', auth_hash($id)), 'accentué accepté');
}
