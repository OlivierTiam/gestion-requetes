<?php
final class Referentiel
{
    public const STATUTS = ['En attente', 'En cours', 'Acceptée', 'Rejetée'];
    public const MOTIFS = ['Erreur de saisie', 'Erreur de calcul', 'Copie non corrigée entièrement', 'Note absente', 'Autre'];
    public const TYPES_EVALUATION = ['Contrôle continu', 'Examen', 'Rattrapage', 'TP'];
    public const NIVEAUX = ['L1', 'L2', 'L3', 'M1', 'M2'];

    /** Champs exportés, dans l'ordre d'export. */
    public const CHAMPS = [
        'numero' => ['label' => 'Numéro', 'obligatoire' => false, 'synonymes' => ['num', 'reference', 'n° requete', 'numero requete']],
        'date_depot' => ['label' => 'Date de dépôt', 'obligatoire' => false, 'synonymes' => ['date', 'date depot', 'date de la requete', 'deposee le', 'horodateur', 'horodatage', 'timestamp', 'date et heure', 'marque temporelle']],
        'matricule' => ['label' => 'Matricule', 'obligatoire' => true, 'synonymes' => ['n° matricule', 'matricule etudiant', 'num matricule', 'code etudiant', 'no matricule']],
        'nom' => ['label' => 'Nom', 'obligatoire' => true, 'synonymes' => ['nom etudiant', 'nom de famille', 'nom de l etudiant', 'nom et prenom']],
        'prenom' => ['label' => 'Prénom', 'obligatoire' => false, 'synonymes' => ['prenoms', 'prenom etudiant']],
        'filiere' => ['label' => 'Filière', 'obligatoire' => true, 'synonymes' => ['parcours', 'formation', 'specialite', 'departement']],
        'niveau' => ['label' => 'Niveau', 'obligatoire' => true, 'synonymes' => ['classe', 'annee d etude', 'niveau d etude', 'promotion']],
        'annee_academique' => ['label' => 'Année académique', 'obligatoire' => true, 'synonymes' => ['annee', 'annee universitaire', 'annee scolaire', 'session']],
        'semestre' => ['label' => 'Semestre', 'obligatoire' => true, 'synonymes' => ['sem', 'semestre concerne']],
        'matiere' => ['label' => 'Matière', 'obligatoire' => true, 'synonymes' => ['ue', 'cours', 'module', 'matiere ue', 'unite d enseignement']],
        'type_evaluation' => ['label' => "Type d'évaluation", 'obligatoire' => true, 'synonymes' => ['evaluation', 'type', 'type examen', 'type de controle', 'epreuve']],
        'motif' => ['label' => 'Motif', 'obligatoire' => false, 'synonymes' => ['motif de la requete', 'raison', 'objet', 'motif reclamation']],
        'description' => ['label' => 'Description', 'obligatoire' => false, 'synonymes' => ['explication', 'details', 'commentaire etudiant', 'observation etudiant']],
        'note_initiale' => ['label' => 'Note initiale', 'obligatoire' => false, 'synonymes' => ['note obtenue', 'note actuelle', 'note avant', 'ancienne note']],
        'note_finale' => ['label' => 'Note finale', 'obligatoire' => false, 'synonymes' => ['note apres', 'nouvelle note', 'note corrigee', 'note revisee']],
        'statut' => ['label' => 'Statut', 'obligatoire' => false, 'synonymes' => ['etat', 'situation', 'avancement']],
        'decision' => ['label' => 'Décision', 'obligatoire' => false, 'synonymes' => ['decision du prof', 'avis', 'reponse', 'commentaire prof', 'commentaire', 'observation', 'observations']],
        'date_traitement' => ['label' => 'Date de traitement', 'obligatoire' => false, 'synonymes' => ['traitee le', 'date decision', 'date de decision', 'date de la decision', 'date de reponse']],
    ];
}
