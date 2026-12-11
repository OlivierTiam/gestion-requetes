<?php
function test_champs_ordre_et_nombre(): void
{
    $cles = array_keys(Referentiel::CHAMPS);
    assert_eq(18, count($cles), 'nombre de champs');
    assert_eq('numero', $cles[0], 'premier champ');
    assert_eq('date_traitement', $cles[17], 'dernier champ');
}

function test_tables_creees(): void
{
    $tables = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    assert_true(in_array('requetes', $tables, true), 'table requetes');
    assert_true(in_array('utilisateurs', $tables, true), 'table utilisateurs');
}
