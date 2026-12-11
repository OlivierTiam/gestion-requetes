<?php
function test_synonymes_en_tetes(): void
{
    $r = HeaderMapper::detect([0 => ['N° matricule', "Nom de l'étudiant", 'UE', 'Note obtenue']]);
    assert_eq([0 => 'matricule', 1 => 'nom', 2 => 'matiere', 3 => 'note_initiale'], $r['map']);
    assert_eq(0, $r['ligneEntete']);
    assert_true(in_array('filiere', $r['manquants'], true), 'filiere manquante');
    assert_true(!in_array('matricule', $r['manquants'], true), 'matricule présent');
}

function test_synonymes_etendus(): void
{
    $cas = ['Matricule étudiant' => 'matricule', 'Prénoms' => 'prenom', 'Cours' => 'matiere', 'Module' => 'matiere',
        'Note actuelle' => 'note_initiale', 'Nouvelle note' => 'note_finale', 'Note corrigée' => 'note_finale',
        'Observation' => 'decision', 'Commentaire' => 'decision', 'Réponse' => 'decision', 'Année' => 'annee_academique',
        'Année universitaire' => 'annee_academique', 'Date' => 'date_depot', 'Type' => 'type_evaluation',
        'Évaluation' => 'type_evaluation', 'Épreuve' => 'type_evaluation', 'Objet' => 'motif', 'Raison' => 'motif',
        'Parcours' => 'filiere', 'Département' => 'filiere', 'Spécialité' => 'filiere', 'Classe' => 'niveau',
        'Promotion' => 'niveau', 'Etat' => 'statut', 'Situation' => 'statut'];
    foreach ($cas as $entete => $champ) {
        $r = HeaderMapper::detect([1 => ['Code', 'Semestre', 'Mystère', $entete, 'Nom', 'Matricule']]);
        assert_eq($champ, array_search($champ, $r['map'], true) === 3 ? $champ : null, $entete);
    }
}

function test_entete_sous_un_titre(): void
{
    $r = HeaderMapper::detect([0 => ['Liste des requêtes'], 1 => ['Matricule', 'Nom', 'Matière', 'Statut']]);
    assert_eq(1, $r['ligneEntete']);
}

function test_cle_de_ligne_conservee(): void
{
    $r = HeaderMapper::detect([3 => ['Titre'], 5 => ['Matricule', 'Nom', 'Matière']]);
    assert_eq(5, $r['ligneEntete']);
}

function test_aucun_entete_exception(): void
{
    try {
        HeaderMapper::detect([0 => ['a', 'b', 'c'], 1 => ['1', '2', '3']]);
    } catch (ImportException $e) {
        assert_true(str_starts_with($e->getMessage(), "Aucune ligne d'en-tête reconnue"), $e->getMessage());
        return;
    }
    throw new AssertionError('exception attendue');
}

function test_colonne_inconnue_signalee(): void
{
    $r = HeaderMapper::detect([0 => ['Matricule', 'Nom', 'Matière', 'Couleur préférée', '', 'Note']]);
    assert_eq(['Couleur préférée', 'Note'], $r['inconnues']);
    assert_eq(3, count($r['map']));
}

function test_champ_deja_attribue_et_normalize(): void
{
    $r = HeaderMapper::detect([0 => ['Matricule', 'Nom', 'Matière', 'Nom']]);
    assert_eq(['Nom'], $r['inconnues']);
    assert_eq('n matricule', HeaderMapper::normalize('N° Matricule '));
    assert_eq('annee d etude', HeaderMapper::normalize("Année d'étude"));
}

function test_contient_et_plus_long_terme(): void
{
    $r = HeaderMapper::detect([0 => ['Matricule de l\'étudiant', "Année d'étude", 'Nom', 'Date de dépôt (jj/mm)']]);
    assert_eq('matricule', $r['map'][0]);
    assert_eq('niveau', $r['map'][1]);
    assert_eq('date_depot', $r['map'][3]);
}

function test_labels_aller_retour(): void
{
    $r = HeaderMapper::detect([1 => array_column(Referentiel::CHAMPS, 'label')]);
    assert_eq(array_keys(Referentiel::CHAMPS), array_values($r['map']));
    assert_eq(18, count($r['map']));
    assert_eq([], $r['manquants']);
    assert_eq([], $r['inconnues']);
}

function test_exact_prioritaire_sur_contient(): void
{
    $r = HeaderMapper::detect([0 => ["Nom et prénom de l'étudiant", 'Nom', 'Matricule', 'Matière']]);
    assert_eq('nom', $r['map'][1]);
    assert_true(($r['map'][0] ?? null) !== 'nom', 'cellule 0 ne prend pas nom');
    assert_eq([0 => 'prenom', 1 => 'nom', 2 => 'matricule', 3 => 'matiere'], $r['map']);
}

function test_date_decision_vers_date_traitement(): void
{
    foreach (['Date de la décision', 'Date décision', 'Date de réponse'] as $h) {
        $r = HeaderMapper::detect([0 => ['Matricule', 'Nom', 'Réponse', $h]]);
        assert_eq('date_traitement', $r['map'][3], $h);
        assert_eq('decision', $r['map'][2], $h);
    }
}

function test_cellule_vide_positions(): void
{
    $r = HeaderMapper::detect([0 => ['Matricule', '', 'Nom', 'Note obtenue']]);
    assert_eq([0 => 'matricule', 2 => 'nom', 3 => 'note_initiale'], $r['map']);
    assert_eq([], $r['inconnues']);
}

function test_date_generique_exacte_seulement(): void
{
    $r = HeaderMapper::detect([1 => ['Matricule', 'Nom', 'Matière', 'Date de naissance']]);
    assert_eq([0 => 'matricule', 1 => 'nom', 2 => 'matiere'], $r['map']);
    assert_eq(['Date de naissance'], $r['inconnues']);
    $r = HeaderMapper::detect([1 => ['Matricule', 'Nom', 'Matière', 'Date']]);
    assert_eq('date_depot', $r['map'][3]);
}
