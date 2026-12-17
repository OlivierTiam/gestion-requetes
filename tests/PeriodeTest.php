<?php
/** @return array{0: ?string, 1: ?string} */
function periode_bornes(?Periode $p): array
{
    return [$p?->du, $p?->au];
}

function test_periode_validation_et_inversion(): void
{
    assert_eq(['2026-01-01', '2026-01-31'], periode_bornes(Periode::depuis('2026-01-31', '2026-01-01')), 'inversée');
    assert_eq([null, '2026-03-01'], periode_bornes(Periode::depuis('2026-02-30', '2026-03-01')), '30 février ignoré');
    assert_eq([null, null], periode_bornes(Periode::depuis(['x'], '17/12/2026')), 'tableau et format français ignorés');
    assert_eq(false, Periode::depuis('', '')->estDefinie());
    assert_eq(['du' => '2026-01-01', 'au' => ''], Periode::depuis('2026-01-01', null)->parametres());
}

function test_periode_libelles(): void
{
    assert_eq('Toute la période', Periode::toute()->libelle());
    assert_eq('Le 17/12/2026', Periode::depuis('2026-12-17', '2026-12-17')->libelle());
    assert_eq('Semaine du 14/12/2026 au 20/12/2026', Periode::depuis('2026-12-14', '2026-12-20')->libelle());
    assert_eq('Décembre 2026', Periode::depuis('2026-12-01', '2026-12-31')->libelle());
    assert_eq('Année 2026', Periode::depuis('2026-01-01', '2026-12-31')->libelle());
    assert_eq('Du 15/12/2026 au 21/12/2026', Periode::depuis('2026-12-15', '2026-12-21')->libelle(), 'pas un lundi');
    assert_eq('Depuis le 01/09/2026', Periode::depuis('2026-09-01', '')->libelle());
    assert_eq("Jusqu'au 01/09/2026", Periode::depuis('', '2026-09-01')->libelle());
}

function test_periode_decalages(): void
{
    $j = Periode::depuis('2026-12-31', '2026-12-31');
    assert_eq(['2027-01-01', '2027-01-01'], periode_bornes($j->decaler(1)), 'jour suivant');
    assert_eq(['2026-12-07', '2026-12-13'], periode_bornes(Periode::depuis('2026-12-14', '2026-12-20')->decaler(-1)), 'semaine');
    assert_eq(['2026-02-01', '2026-02-28'], periode_bornes(Periode::depuis('2026-01-01', '2026-01-31')->decaler(1)), 'mois : fin février');
    assert_eq(['2026-03-01', '2026-03-31'], periode_bornes(Periode::depuis('2026-02-01', '2026-02-28')->decaler(1)), 'mois : fin mars');
    assert_eq(['2025-12-01', '2025-12-31'], periode_bornes(Periode::depuis('2026-01-01', '2026-01-31')->decaler(-1)), 'mois précédent');
    assert_eq(['2025-01-01', '2025-12-31'], periode_bornes(Periode::depuis('2026-01-01', '2026-12-31')->decaler(-1)), 'année');
    assert_eq(['2026-01-11', '2026-01-20'], periode_bornes(Periode::depuis('2026-01-01', '2026-01-10')->decaler(1)), 'plage libre de 10 jours');
    assert_eq(null, Periode::depuis('2026-01-01', '')->decaler(1), 'borne manquante');
}

function test_periode_raccourcis(): void
{
    $r = Periode::raccourcis('2026-12-17'); // jeudi
    assert_eq(["Aujourd'hui", 'Cette semaine', 'Ce mois', 'Cette année', 'Tout'], array_keys($r));
    assert_eq(['2026-12-17', '2026-12-17'], periode_bornes($r["Aujourd'hui"]));
    assert_eq(['2026-12-14', '2026-12-20'], periode_bornes($r['Cette semaine']));
    assert_eq(['2026-12-01', '2026-12-31'], periode_bornes($r['Ce mois']));
    assert_eq(['2026-01-01', '2026-12-31'], periode_bornes($r['Cette année']));
    assert_eq([null, null], periode_bornes($r['Tout']));
}

function test_periode_granularite(): void
{
    assert_eq(['jour', false], Periode::granularite('auto', '2026-12-01', '2026-12-31'));
    assert_eq(['semaine', false], Periode::granularite('auto', '2026-09-01', '2026-12-31'));
    assert_eq(['mois', false], Periode::granularite('auto', '2026-01-01', '2026-12-31'));
    assert_eq(['jour', false], Periode::granularite('jour', '2026-01-01', '2026-12-31'), '365 jours : encore affichable');
    assert_eq(['semaine', true], Periode::granularite('jour', '2025-01-01', '2026-12-31'), 'trop de jours : par semaine');
    assert_eq(['mois', false], Periode::granularite('n_importe', '2020-01-01', '2026-12-31'));
}

function test_periode_colonnes(): void
{
    assert_eq(['2026-11', '2026-12', '2027-01'], array_column(Periode::colonnes('mois', '2026-11-30', '2027-01-01'), 'cle'));
    $s = Periode::colonnes('semaine', '2026-12-20', '2026-12-21'); // dimanche puis lundi
    assert_eq(['2026-12-14', '2026-12-21'], array_column($s, 'cle'));
    assert_eq('sem. 14/12', $s[0]['court']);
    assert_eq('déc. 2026', Periode::colonnes('mois', '2026-12-05', '2026-12-05')[0]['court']);
}
