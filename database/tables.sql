CREATE TABLE IF NOT EXISTS requetes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    numero VARCHAR(20) NULL UNIQUE,
    date_depot DATE NOT NULL,
    matricule VARCHAR(50) NOT NULL,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NULL,
    filiere VARCHAR(100) NOT NULL,
    niveau ENUM('L1','L2','L3','M1','M2') NOT NULL,
    annee_academique VARCHAR(9) NOT NULL,
    semestre VARCHAR(3) NOT NULL,
    matiere VARCHAR(150) NOT NULL,
    type_evaluation ENUM('Contrôle continu','Examen','Rattrapage','TP') NOT NULL,
    motif ENUM('Erreur de saisie','Erreur de calcul','Copie non corrigée entièrement','Note absente','Autre') NOT NULL,
    description TEXT NULL,
    note_initiale DECIMAL(5,2) NULL,
    note_finale DECIMAL(5,2) NULL,
    statut ENUM('En attente','En cours','Acceptée','Rejetée') NOT NULL DEFAULT 'En attente',
    decision TEXT NULL,
    date_traitement DATE NULL,
    archivee_le DATE NULL,
    restauree_le DATE NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_statut (statut),
    INDEX idx_matricule (matricule),
    INDEX idx_archivee (archivee_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    login VARCHAR(50) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    nom VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
