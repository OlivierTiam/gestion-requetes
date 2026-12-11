# Gestion des requêtes de notes — Conception

Date : 11/12/2026 · Échéance : 12/12/2026 au soir

## Intention

Un professeur a demandé une application web pour **gérer les réclamations de notes des étudiants** (requêtes) :
les enregistrer, les suivre, les traiter, et surtout **importer / exporter** les données en **Excel (.xlsx)** et
**CSV**, en « comprenant » les fichiers importés (colonnes, séparateur, accents, erreurs).
Seul le professeur utilise l'application (les étudiants n'y ont pas accès).

## Objectifs

- Saisir, consulter, modifier, supprimer et traiter des requêtes.
- Suivre chaque requête par statut : **En attente → En cours → Acceptée / Rejetée**.
- Exporter la liste (filtrée ou complète) en .xlsx et en .csv.
- Importer des requêtes depuis un .xlsx ou un .csv, avec aperçu et contrôle avant enregistrement.
- Interface propre, en français, simple à présenter.

## Non-objectifs (hors périmètre pour demain)

- Comptes étudiants, dépôt en ligne par les étudiants.
- Plusieurs rôles (admin / scolarité / enseignants), envoi d'e-mails, notifications.
- Pièces jointes, export PDF, historique détaillé des modifications.

## Anti-objectifs (ce qui serait un échec même si « ça marche »)

- Un import qui casse les accents (« Ã© » au lieu de « é ») ou qui mélange les colonnes.
- Un import qui enregistre à moitié un fichier en cas d'erreur, ou qui ajoute des lignes fausses sans prévenir.
- Une appli qui ne tourne pas sur le Laragon du prof sans manipulations compliquées.

## Contraintes (vérifiées sur ce PC)

- Laragon installé dans `D:\laragon` : **PHP 8.3**, **MySQL 8.4**, Composer, Apache, phpMyAdmin.
- L'extension PHP **zip** (nécessaire pour lire / écrire les .xlsx) est **désactivée** dans `php.ini` :
  il faudra l'activer (Laragon → PHP → Extensions → zip, ou décommenter `extension=zip`).
- Pas d'Internet supposé chez le prof : tout (Bootstrap, bibliothèques) est **embarqué** dans le projet.

## Approches envisagées

| | Approche | Pour | Contre |
|---|---|---|---|
| **A ✅ retenue** | PHP simple + PDO + PhpSpreadsheet (Composer) + Bootstrap | Rapide, fiable, Excel complet, facile à expliquer | Moins structuré qu'un framework (sans impact à cette taille) |
| B | Laravel + Laravel Excel | Très structuré | Trop lourd et risqué pour un délai d'un jour |
| C | PHP simple + SimpleXLSX (sans Composer) | Zéro installation | Excel limité, bibliothèques moins connues |

Choisie par l'utilisateur : **A**.

## Données

### Table `requetes`

| Champ | Type | Obligatoire | Remarque |
|---|---|---|---|
| id | INT auto | — | clé interne |
| numero | VARCHAR | auto | ex. `REQ-2026-0001`, unique, sert aussi pour les mises à jour par import |
| date_depot | DATE | oui | par défaut : aujourd'hui |
| matricule | VARCHAR | oui | |
| nom, prenom | VARCHAR | nom oui | |
| filiere | VARCHAR | oui | ex. Informatique |
| niveau | VARCHAR | oui | L1, L2, L3, M1, M2 |
| annee_academique | VARCHAR | oui | ex. 2025-2026 |
| semestre | VARCHAR | oui | S1 … S10 |
| matiere | VARCHAR | oui | matière / UE |
| type_evaluation | ENUM | oui | Contrôle continu, Examen, Rattrapage, TP |
| motif | ENUM | oui | Erreur de saisie, Erreur de calcul, Copie non corrigée entièrement, Note absente, Autre |
| description | TEXT | non | explication de l'étudiant |
| note_initiale | DECIMAL(5,2) | non | sur 20 |
| note_finale | DECIMAL(5,2) | non | renseignée au traitement |
| statut | ENUM | oui | En attente, En cours, Acceptée, Rejetée |
| decision | TEXT | non | commentaire du prof |
| date_traitement | DATE | non | rempli quand statut = Acceptée / Rejetée |
| created_at, updated_at | DATETIME | auto | |

### Table `utilisateurs`

Un compte professeur (login + mot de passe haché). Compte par défaut créé par le script SQL,
identifiants indiqués dans le README (à changer à la première utilisation).

## Écrans

1. **Connexion**.
2. **Tableau de bord** : nombre de requêtes par statut + dernières requêtes.
3. **Liste des requêtes** : recherche (matricule, nom, matière), filtres (statut, filière, niveau, semestre,
   année), pagination, boutons *Exporter Excel* / *Exporter CSV* (exportent **ce qui est filtré**).
4. **Ajouter / Modifier** une requête (formulaire).
5. **Fiche requête** : détail + bloc **Traiter** (statut, note finale, décision).
6. **Importer** : envoi du fichier → **page d'aperçu** → bouton *Confirmer l'import*.
7. **Télécharger un modèle** d'import (.xlsx et .csv) avec les bons en-têtes et une ligne d'exemple.

## Import : comment l'application « comprend » le fichier

1. **Format** : détecté par l'extension + le contenu (.xlsx, .xls, .csv, .txt).
2. **CSV** :
   - **Encodage** détecté (UTF-8, UTF-8 avec BOM, Windows-1252/ANSI d'Excel) et converti en UTF-8.
   - **Séparateur** détecté automatiquement parmi `;` `,` tabulation `|`.
3. **Ligne d'en-tête** reconnue même si l'écriture varie : casse, accents, espaces, et synonymes
   (ex. « N° matricule », « Matricule étudiant » → `matricule` ; « UE », « Cours » → `matiere` ;
   « Note obtenue » → `note_initiale`). Les colonnes inconnues sont ignorées et signalées.
4. **Nettoyage** : espaces superflus, notes avec virgule (`12,5` → 12.5), dates en `jj/mm/aaaa`,
   `aaaa-mm-jj` ou date Excel, statuts / motifs écrits approximativement (« acceptee », « ACCEPTÉE »).
5. **Validation ligne par ligne** : champs obligatoires, note entre 0 et 20, valeurs autorisées.
6. **Aperçu** : tableau des lignes avec ✅ valide / ❌ erreur (message précis par ligne) / 🔁 mise à jour,
   et un résumé (X à créer, Y à mettre à jour, Z rejetées).
7. **Règle création / mise à jour** : si la ligne contient un **numéro** de requête existant → mise à jour ;
   sinon → nouvelle requête. Ça permet le cycle *exporter → le prof remplit les décisions dans Excel →
   réimporter*.
8. **Doublons** : une ligne sans numéro identique à une requête existante (même matricule + matière +
   semestre + année + type d'évaluation) est signalée et **ignorée**.
9. **Enregistrement en transaction** : seules les lignes valides sont enregistrées, tout ou rien
   en cas de panne.

## Export

- **Excel** : en-têtes en gras et colorés, largeur des colonnes ajustée, filtre automatique,
  première ligne figée, notes au format numérique.
- **CSV** : séparateur `;` + UTF-8 avec BOM → s'ouvre directement et proprement dans Excel en français.
- Nom de fichier daté : `requetes_2026-12-11.xlsx`.

## Technique

- PHP 8.3, MySQL 8.4 via **PDO** (requêtes préparées), **PhpSpreadsheet** via Composer
  (dossier `vendor` livré avec le projet), **Bootstrap 5** en local.
- Sécurité de base : mots de passe hachés, sessions, jeton CSRF sur les formulaires,
  échappement de l'affichage, vérification du type et de la taille des fichiers envoyés.
- Emplacement : `D:\laragon\www\gestion-requetes` → accessible sur `http://gestion-requetes.test`
  (hôte virtuel automatique de Laragon) ou `http://localhost/gestion-requetes`.
- Livrables : code + `database/schema.sql` (création de la base + données d'exemple) +
  `README.md` (installation en quelques étapes) + fichiers exemples d'import (.xlsx et .csv).

## Choix faits par Claude (à vérifier)

- La liste des champs, des motifs, des types d'évaluation et des statuts ci-dessus.
- La règle « numéro existant = mise à jour, sinon création » et l'ignorance des doublons.
- Notes sur 20, niveaux L1 à M2.
- Un seul compte professeur.

## Laissé au développeur

- Organisation exacte des fichiers, style visuel détaillé, nombre de lignes par page.
