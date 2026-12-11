# Gestion des requêtes

Application web locale pour suivre les requêtes (réclamations) de notes déposées par les étudiants : saisie, traitement, export Excel/CSV et import de fichiers.

## Présentation

- Tableau de bord avec le nombre de requêtes par statut.
- Liste des requêtes avec recherche et filtres (statut, filière, niveau, semestre, année académique).
- Fiche de traitement : statut, note finale, décision, date de traitement.
- Export de la liste (filtrée ou non) en Excel (.xlsx) ou CSV.
- Import d'un fichier Excel ou CSV avec aperçu avant enregistrement.

## Prérequis

- Laragon (Apache + MySQL).
- PHP 8.3 (64 bits), avec l'extension **zip** activée. Dans Laragon : `Menu > PHP > Extensions > zip` (cocher « zip »), puis redémarrer Laragon.
- MySQL (fourni par Laragon).

## Installation

1. Dézippez `gestion-requetes.zip` et copiez le dossier `gestion-requetes` dans `laragon/www`.
2. Les bibliothèques (dossier `vendor/`) sont incluses dans le zip construit par `outils/creer-livrable.ps1`. Si vous partez du dépôt git (qui ne contient pas `vendor/`), ouvrez un terminal dans le dossier et lancez `composer install`.
3. Ouvrez `config/config.php` et vérifiez :
   - `DB_PORT` : **3306** par défaut, ce qui convient à un Laragon standard. Si votre MySQL écoute sur un autre port (par exemple 3307), ne modifiez pas `config.php` : créez le fichier `config/config.local.php` (ignoré par git) contenant `<?php define('DB_PORT', 3307);` ; il peut redéfinir toute constante de `config.php` ;
   - `APP_TIMEZONE` : votre fuseau horaire (par défaut `Europe/Paris`).
4. Démarrez Laragon (« Démarrer tout »).
5. Ouvrez `http://localhost/gestion-requetes/install.php` (ou `http://gestion-requetes.test/install.php`).
6. Remplissez le formulaire pour créer votre compte : la base et les tables sont créées automatiquement, avec quelques requêtes d'exemple. La page d'installation se verrouille ensuite.

Connectez-vous ensuite sur `http://localhost/gestion-requetes/`.

## Utilisation

- **Tableau de bord** : compteurs par statut et dernières requêtes déposées. Un clic sur un statut ouvre la liste filtrée.
- **Requêtes** : recherche libre (matricule, nom, prénom, matière, numéro) et filtres. Le bouton « Nouvelle requête » ouvre le formulaire de saisie.
- **Traitement** : sur la fiche d'une requête, choisissez le statut, saisissez la note finale et la décision. Le statut « Acceptée » exige une note finale ; passer à « Acceptée » ou « Rejetée » renseigne la date de traitement si elle est vide.
- **Export** : boutons « Exporter Excel » / « Exporter CSV » de la liste. L'export respecte les filtres affichés.
- **Import** : menu « Importer », choisissez le fichier (5 Mo maximum), puis contrôlez l'**aperçu** : nombre de lignes à créer, à mettre à jour, doublons ignorés, erreurs ; colonnes reconnues, ignorées ou manquantes ; détail ligne par ligne. Rien n'est enregistré tant que vous n'avez pas cliqué sur « Confirmer l'import ». « Annuler » abandonne l'import. Les lignes en erreur ne sont jamais enregistrées.
- **Cycle export → décisions dans Excel → réimport** : exportez la liste, remplissez dans Excel les colonnes Statut, Note finale, Décision (sans toucher à la colonne Numéro), puis réimportez le fichier. Les lignes qui portent un Numéro existant **mettent à jour** les requêtes correspondantes ; aucun doublon n'est créé. Les cellules laissées vides ne modifient pas la requête.

Des fichiers d'essai sont dans le dossier `exemples/` (un .xlsx valide, et un CSV « Excel français » avec 2 lignes volontairement en erreur). Le menu Importer propose aussi un modèle à télécharger.

## Format d'import

Fichiers acceptés : `.xlsx`, `.xls`, `.csv`, `.txt`. La ligne d'en-têtes est repérée automatiquement (elle peut ne pas être la première : un titre au-dessus est ignoré), les accents et majuscules n'ont pas d'importance, les colonnes inconnues sont ignorées et les lignes vides sautées.

| Colonne | Obligatoire | Autres noms reconnus (exemples) |
|---|---|---|
| Numéro | non | num, référence, n° requête |
| Date de dépôt | non | date, déposée le |
| Matricule | **oui** | n° matricule, code étudiant |
| Nom | **oui** | nom de l'étudiant, nom de famille |
| Prénom | non | prénoms |
| Filière | **oui** | parcours, formation, spécialité |
| Niveau | **oui** | classe, année d'étude |
| Année académique | **oui** | année universitaire, année scolaire |
| Semestre | **oui** | sem |
| Matière | **oui** | UE, cours, module |
| Type d'évaluation | **oui** | évaluation, type, épreuve |
| Motif | non | raison, objet |
| Description | non | explication, détails |
| Note initiale | non | note obtenue, note actuelle |
| Note finale | non | note après, nouvelle note |
| Statut | non | état, situation |
| Décision | non | avis, réponse, commentaire |
| Date de traitement | non | traitée le, date de décision |

Valeurs autorisées :

- Statut : En attente, En cours, Acceptée, Rejetée (vide = En attente ; les accents et majuscules sont tolérés, « acceptee » est compris).
- Motif : Erreur de saisie, Erreur de calcul, Copie non corrigée entièrement, Note absente, Autre.
- Type d'évaluation : Contrôle continu, Examen, Rattrapage, TP.
- Niveau : L1, L2, L3, M1, M2.

Notes sur 20, avec virgule ou point (`12,5` ou `12.5`). Dates au format jj/mm/aaaa (les dates Excel sont aussi comprises). Un CSV peut utiliser `;` ou `,` comme séparateur, en UTF-8 ou en ANSI (Windows-1252, l'enregistrement habituel d'Excel français).

Une ligne dont le Numéro correspond à une requête existante la met à jour ; sans Numéro, une nouvelle requête est créée, sauf s'il existe déjà une requête pour le même matricule, la même matière, le même semestre, la même année et le même type d'évaluation (doublon ignoré).

**Conseil : préférez le format .xlsx.** Un CSV ouvert puis réenregistré dans Excel perd les zéros initiaux des matricules (`0123` devient `123`).

## Tests

Depuis le dossier du projet, avec le PHP de Laragon :

```
php tests/run.php
```

Les tests utilisent une base séparée, `gestion_requetes_test`, recréée à chaque lancement.

## Structure du projet

```
config/        paramètres (base de données, fuseau horaire) ; config.local.php optionnel pour ce poste
outils/        creer-livrable.ps1 : construit livrable/gestion-requetes.zip (fichiers git + vendor/)
database/      tables.sql et seed.sql
src/           code : accès base, référentiel, import (src/Import), export (src/Export)
templates/     en-tête et pied de page communs
assets/        Bootstrap et styles (embarqués, aucun CDN)
storage/       aperçus d'import temporaires (supprimés après 24 h)
exemples/      fichiers d'import d'essai
tests/         tests automatiques
*.php          pages : index, requetes, requete, requete_form, import, export, modele, install, login
```

## Construire le livrable

Depuis le dossier du projet (le dossier `vendor/` doit exister) :

```
powershell -ExecutionPolicy Bypass -File outils\creer-livrable.ps1
```

Le script crée `livrable/gestion-requetes.zip` à partir des fichiers suivis par git (`git archive HEAD`) et du dossier `vendor/` local : le zip ne contient ni `storage/installed.lock`, ni `config/config.local.php`, ni `.git`, ni la documentation interne. Pensez à valider (commit) vos changements avant, car seul le dernier commit est empaqueté.
