<?php
function ligne_valide(array $sur = []): array
{
    return array_merge([
        'matricule' => ' e123 ', 'nom' => 'Diallo', 'filiere' => 'Informatique', 'niveau' => 'l2',
        'annee_academique' => '2025-2026', 'semestre' => 's1', 'matiere' => 'Algo', 'type_evaluation' => 'examen',
    ], $sur);
}

function test_ligne_valide_et_nettoyage(): void
{
    $r = RowNormalizer::normalize(ligne_valide());
    assert_eq([], $r['erreurs']);
    assert_eq(18, count($r['data']));
    assert_eq('e123', $r['data']['matricule']);
    assert_eq('L2', $r['data']['niveau']);
    assert_eq('S1', $r['data']['semestre']);
    assert_eq('Examen', $r['data']['type_evaluation']);
    assert_eq('En attente', $r['data']['statut']);
    assert_eq('Autre', $r['data']['motif']);
    assert_eq(date('Y-m-d'), $r['data']['date_depot']);
    assert_eq(null, $r['data']['prenom']);
    assert_eq(null, $r['data']['numero']);
    assert_eq('REQ-2026-0001', RowNormalizer::normalize(ligne_valide(['numero' => ' req-2026-0001 ']))['data']['numero']);
}

function test_note_virgule(): void
{
    foreach (['12,5' => 12.5, '12.5' => 12.5, '12' => 12.0, '0' => 0.0, '20' => 20.0] as $in => $out) {
        $r = RowNormalizer::normalize(ligne_valide(['note_initiale' => $in]));
        assert_eq([], $r['erreurs'], $in);
        assert_eq($out, $r['data']['note_initiale'], $in);
    }
}

function test_note_hors_bornes(): void
{
    $r = RowNormalizer::normalize(ligne_valide(['note_initiale' => '25']));
    assert_eq(['Note initiale invalide : « 25 » (doit être entre 0 et 20)'], $r['erreurs']);
    $r = RowNormalizer::normalize(ligne_valide(['note_finale' => 'abc']));
    assert_eq(1, count($r['erreurs']));
    assert_true(str_starts_with($r['erreurs'][0], 'Note finale invalide : « abc »'));
    $r = RowNormalizer::normalize(ligne_valide(['note_initiale' => '-3']));
    assert_eq(1, count($r['erreurs']));
}

function test_date_formats_et_serie_excel(): void
{
    foreach (['03/11/2025', '3-11-2025', '2025-11-03', '45964', '03.11.2025'] as $in) {
        $r = RowNormalizer::normalize(ligne_valide(['date_depot' => $in]));
        assert_eq([], $r['erreurs'], $in);
        assert_eq('2025-11-03', $r['data']['date_depot'], $in);
    }
    $r = RowNormalizer::normalize(ligne_valide(['date_depot' => '31/02/2026']));
    assert_eq(['Date de dépôt invalide : « 31/02/2026 »'], $r['erreurs']);
    $r = RowNormalizer::normalize(ligne_valide(['date_traitement' => 'demain']));
    assert_eq(['Date de traitement invalide : « demain »'], $r['erreurs']);
}

function test_statut_approximatif(): void
{
    foreach (['acceptee', 'ACCEPTÉE', ' Acceptée '] as $in) {
        $r = RowNormalizer::normalize(ligne_valide(['statut' => $in, 'note_finale' => '14']));
        assert_eq('Acceptée', $r['data']['statut'], $in);
        assert_eq([], $r['erreurs']);
    }
    assert_eq('En cours', RowNormalizer::normalize(ligne_valide(['statut' => ' en  cours ']))['data']['statut']);
    $r = RowNormalizer::normalize(ligne_valide(['statut' => 'fini']));
    assert_eq(['Statut invalide : « fini » (valeurs autorisées : En attente, En cours, Acceptée, Rejetée)'], $r['erreurs']);
}

function test_enums_motif_type_niveau(): void
{
    assert_eq('Autre', RowNormalizer::normalize(ligne_valide(['motif' => 'truc']))['data']['motif']);
    assert_eq('Note absente', RowNormalizer::normalize(ligne_valide(['motif' => 'note absente']))['data']['motif']);
    $r = RowNormalizer::normalize(ligne_valide(['type_evaluation' => 'oral', 'niveau' => 'L9']));
    assert_eq(2, count($r['erreurs']));
    assert_true(str_contains($r['erreurs'][0], 'Niveau invalide') || str_contains($r['erreurs'][1], 'Niveau invalide'));
}

function test_obligatoire_manquant(): void
{
    $r = RowNormalizer::normalize(ligne_valide(['matiere' => '  ']));
    assert_eq(['Champ obligatoire manquant : Matière'], $r['erreurs']);
    $r = RowNormalizer::normalize([]);
    assert_eq(8, count($r['erreurs']));
    assert_eq(18, count($r['data']));
}

function test_acceptee_sans_note_finale(): void
{
    $r = RowNormalizer::normalize(ligne_valide(['statut' => 'Acceptée']));
    assert_eq(['Une requête acceptée doit avoir une note finale.'], $r['erreurs']);
}

function test_acceptee_note_finale_invalide_une_seule_erreur(): void
{
    $r = RowNormalizer::normalize(ligne_valide(['statut' => 'Acceptée', 'note_finale' => 'abc']));
    assert_eq(1, count($r['erreurs']));
    assert_true(str_starts_with($r['erreurs'][0], 'Note finale invalide'));
}
