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
