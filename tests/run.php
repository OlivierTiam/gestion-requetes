<?php
// Lanceur de tests : php tests/run.php
putenv('DB_NAME=gestion_requetes_test');
error_reporting(E_ALL);

require __DIR__ . '/bootstrap.php';

function assert_eq($attendu, $obtenu, string $msg = ''): void
{
    if ($attendu !== $obtenu) {
        throw new AssertionError(($msg !== '' ? $msg . ' : ' : '')
            . 'attendu ' . var_export($attendu, true) . ', obtenu ' . var_export($obtenu, true));
    }
}

function assert_true($cond, string $msg = ''): void
{
    if ($cond !== true) {
        throw new AssertionError($msg !== '' ? $msg : 'condition fausse');
    }
}

$fichiers = glob(__DIR__ . '/*Test.php');
sort($fichiers);
foreach ($fichiers as $f) {
    require_once $f;
}

$tests = array_filter(get_defined_functions()['user'], fn($n) => str_starts_with($n, 'test_'));
$ok = 0;
$echecs = 0;
foreach ($tests as $nom) {
    try {
        $nom();
        echo "OK     $nom\n";
        $ok++;
    } catch (Throwable $e) {
        echo "ÉCHEC  $nom : " . $e->getMessage() . "\n";
        $echecs++;
    }
}
echo "\n$ok réussi(s), $echecs échec(s)\n";
exit($echecs > 0 ? 1 : 0);
