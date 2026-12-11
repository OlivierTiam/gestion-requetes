# Gestion des requêtes de notes — Plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Application web PHP/MySQL (Laragon) permettant à un professeur de gérer les réclamations de notes, avec import/export Excel et CSV « intelligents ».

**Architecture:** Pages PHP à la racine du projet (une page = un écran), logique métier dans `src/` (dépôt PDO, import, export), sans framework. L'import se fait en deux temps : analyse → aperçu stocké en JSON dans `storage/imports/` → confirmation en transaction.

**Tech Stack:** PHP 8.3, MySQL 8.4 (PDO), phpoffice/phpspreadsheet, Bootstrap 5 (local), Apache de Laragon.

**Spec:** `docs/superpowers/specs/2026-12-11-gestion-requetes-design.md`

## Global Constraints

- Emplacement : le dépôt est `C:\Users\USER\Desktop\professionnel\gestion-requetes`, relié par une jonction à `D:\laragon\www\gestion-requetes` ; URL `http://gestion-requetes.test` et `http://localhost/gestion-requetes` doivent toutes deux marcher (liens relatifs, pas de `/` absolu).
- PHP : `D:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe` ; activer `extension=zip` dans son `php.ini` (ligne 832).
- Base : `gestion_requetes` (tests : `gestion_requetes_test`), hôte `127.0.0.1`, **port 3307** (MySQL de Laragon ; le 3306 est pris par un autre MySQL du PC), utilisateur `root`, mot de passe vide (défaut Laragon), utf8mb4. Hôte, port, utilisateur et mot de passe sont des constantes de `config/config.php` (le prof pourra avoir le port 3306).
- Client MySQL en ligne de commande : `D:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe`.
- Interface entièrement en français ; tout est embarqué (aucun CDN).
- Statuts : `En attente`, `En cours`, `Acceptée`, `Rejetée`.
- Motifs : `Erreur de saisie`, `Erreur de calcul`, `Copie non corrigée entièrement`, `Note absente`, `Autre`.
- Types d'évaluation : `Contrôle continu`, `Examen`, `Rattrapage`, `TP`.
- Niveaux : `L1`, `L2`, `L3`, `M1`, `M2`. Notes : 0 à 20, 2 décimales.
- Numéro : `REQ-AAAA-NNNN` (AAAA = année de création, NNNN = id sur 4 chiffres).
- Statut `Acceptée` exige une note finale ; passer à `Acceptée`/`Rejetée` remplit `date_traitement` (aujourd'hui) si vide.
- Sécurité : PDO préparé partout, `password_hash`, CSRF sur tout POST, `htmlspecialchars` sur tout affichage, upload ≤ 5 Mo, extensions `xlsx`, `xls`, `csv`, `txt`.
- Dépôt git local (branche `dev`) : un commit par tâche, message en français, terminé par la ligne `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Ne jamais pousser.

## Review Focus

1. CSV enregistré par Excel français (Windows-1252, séparateur `;`) → accents intacts, colonnes correctes.
2. Réimport d'un fichier exporté (BOM sur le 1er en-tête, colonne Numéro) → mises à jour, aucun doublon créé.
3. Lignes vides, colonnes en trop, en-tête qui n'est pas sur la 1re ligne (titre au-dessus) → ignorés / détecté.
4. Cellules Excel : date en numéro de série, note numérique ou texte `12,5`, statut écrit `acceptee` → normalisés.
5. Fichier vide, illisible ou sans en-tête reconnaissable → message clair, rien n'est enregistré.

Chacun est testé dans la tâche qui possède le code (tâches 3 à 5).

---

## Structure des fichiers

```
gestion-requetes/
  .htaccess                 refuse l'accès web à src/ config/ database/ storage/ tests/ vendor/ exemples/sources
  composer.json             phpoffice/phpspreadsheet, twbs/bootstrap
  config/config.php         constantes DB_*, APP_NAME
  database/tables.sql       DDL seul (sans CREATE DATABASE)
  database/seed.sql         ~15 requêtes d'exemple
  install.php               crée la base + tables + seed + compte prof (formulaire), puis se verrouille
  src/bootstrap.php         session, autoload Composer, require des fichiers src
  src/db.php                db(): PDO
  src/helpers.php           e(), redirect(), flash(), url()
  src/auth.php              login/logout/require_login/csrf
  src/Referentiel.php       listes autorisées + définition des champs (libellés, synonymes)
  src/RequeteRepository.php accès table requetes
  src/Import/FileReader.php      fichier → lignes de chaînes UTF-8
  src/Import/HeaderMapper.php    en-têtes → champs
  src/Import/RowNormalizer.php   nettoyage + validation d'une ligne
  src/Import/ImportService.php   analyse + enregistrement
  src/Export/Exporter.php        xlsx / csv
  templates/header.php, templates/footer.php
  login.php logout.php index.php requetes.php requete_form.php requete.php requete_delete.php
  export.php import.php modele.php
  assets/css/bootstrap.min.css assets/js/bootstrap.bundle.min.js assets/css/app.css
  storage/imports/          aperçus JSON temporaires
  exemples/requetes_exemple.xlsx, exemples/requetes_exemple_excel_fr.csv
  tests/run.php             mini-lanceur : exécute tests/*Test.php, affiche OK/ÉCHEC, code retour ≠ 0 si échec
  tests/bootstrap.php       recrée gestion_requetes_test depuis tables.sql
  tests/fixtures/           fichiers CSV de test
  README.md
```

Lancement des tests (tout le plan) : `D:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe tests\run.php` depuis le dossier du projet. Format d'un test : fonction `test_xxx()` ; helpers `assert_eq($attendu, $obtenu, $msg)`, `assert_true($cond, $msg)` fournis par `run.php`.

---

### Task 1: Socle (environnement, base, référentiel, lanceur de tests)

**Files:** Create `composer.json`, `.htaccess`, `config/config.php`, `database/tables.sql`, `database/seed.sql`, `src/bootstrap.php`, `src/db.php`, `src/helpers.php`, `src/Referentiel.php`, `tests/run.php`, `tests/bootstrap.php`, `tests/ReferentielTest.php`. Modify `php.ini` (zip).

**Interfaces — Produces:**
- `db(): PDO` (ERRMODE_EXCEPTION, FETCH_ASSOC, utf8mb4 ; base = constante `DB_NAME`, surchargeable par `getenv('DB_NAME')` pour les tests).
- `e(?string $s): string`, `redirect(string $page): never`, `flash(string $type, string $msg): void`, `flashes(): array`.
- `Referentiel::STATUTS`, `::MOTIFS`, `::TYPES_EVALUATION`, `::NIVEAUX` (arrays de chaînes).
- `Referentiel::CHAMPS` : `['numero' => ['label' => 'Numéro', 'synonymes' => ['n°', 'num', 'reference', 'n° requete']], ...]` pour les 18 champs exportés, dans l'ordre d'export : numero, date_depot, matricule, nom, prenom, filiere, niveau, annee_academique, semestre, matiere, type_evaluation, motif, description, note_initiale, note_finale, statut, decision, date_traitement.
- Table `requetes` selon le spec (numero `VARCHAR(20) NULL UNIQUE`, enums MySQL avec les valeurs exactes ci-dessus), table `utilisateurs(id, login UNIQUE, mot_de_passe, nom, created_at)`.

- [ ] **Step 1:** Activer `extension=zip` dans le `php.ini` ; vérifier `php -m` liste `zip`.
- [ ] **Step 2:** `composer require phpoffice/phpspreadsheet twbs/bootstrap` (Composer de `D:\laragon\bin\composer`) ; copier `bootstrap.min.css` et `bootstrap.bundle.min.js` de `vendor/twbs/bootstrap/dist` vers `assets/`.
- [ ] **Step 3:** Écrire `tests/ReferentielTest.php` : `test_champs_ordre_et_nombre` (18 champs, premier `numero`, dernier `date_traitement`), `test_tables_creees` (après `tests/bootstrap.php`, `SHOW TABLES` contient `requetes` et `utilisateurs`).
- [ ] **Step 4:** Lancer `php tests\run.php` → ÉCHEC (fichiers absents).
- [ ] **Step 5:** Écrire config, SQL, `db()`, helpers, Referentiel, run.php, tests/bootstrap.php.
- [ ] **Step 6:** Lancer `php tests\run.php` → tout OK.

### Task 2: Dépôt des requêtes

**Files:** Create `src/RequeteRepository.php`, `tests/RequeteRepositoryTest.php`.

**Interfaces — Produces (classe `RequeteRepository`, constructeur `__construct(PDO $pdo)`):**
- `create(array $data): int` — insère, puis fixe `numero = sprintf('REQ-%s-%04d', date('Y'), $id)` ; applique la règle date_traitement.
- `update(int $id, array $data): void` — même règle date_traitement.
- `delete(int $id): void`, `find(int $id): ?array`, `findByNumero(string $numero): ?array`.
- `search(array $filtres, int $page = 1, int $parPage = 20): array{rows: array, total: int}` — filtres : `q` (LIKE sur matricule, nom, prenom, matiere, numero), `statut`, `filiere`, `niveau`, `semestre`, `annee_academique` ; tri `date_depot DESC, id DESC` ; `$parPage = 0` = sans limite (export).
- `countByStatut(): array` — clé = chaque statut de `Referentiel::STATUTS` (0 si aucun).
- `findDuplicate(array $data): ?array` — même matricule + matiere + semestre + annee_academique + type_evaluation.
- `distinctValues(string $champ): array` — pour remplir les filtres (champ ∈ filiere, annee_academique, semestre).

- [ ] **Step 1:** Tests : `test_create_genere_numero` (`REQ-2026-0001` pour le 1er id, avec `date('Y')`), `test_statut_traite_remplit_date`, `test_search_filtre_statut_et_q`, `test_count_by_statut_toutes_cles`, `test_find_duplicate`.
- [ ] **Step 2:** Lancer → ÉCHEC. **Step 3:** Implémenter. **Step 4:** Lancer → OK.

(La règle « Acceptée exige une note finale » est validée par `RowNormalizer` et le formulaire, pas par le dépôt.)

### Task 3: Lecture de fichiers (FileReader)

**Files:** Create `src/Import/FileReader.php`, `tests/FileReaderTest.php`, `tests/fixtures/excel_fr_ansi.csv` (Windows-1252, `;`, accents), `tests/fixtures/utf8_bom_virgule.csv`, `tests/fixtures/vide.csv`.

**Interfaces — Produces (méthodes statiques):**
- `FileReader::read(string $chemin, string $nomOriginal): array` — liste de lignes, chaque ligne = liste de chaînes UTF-8 trimées ; supprime les lignes entièrement vides. Lève `ImportException` (créée ici, `src/Import/ImportException.php`) avec message français si extension non autorisée, fichier vide ou illisible.
- `FileReader::detectEncoding(string $octets): string` — `'UTF-8'` (BOM retiré ou UTF-8 valide) sinon `'Windows-1252'`.
- `FileReader::detectSeparator(string $texte): string` — parmi `;` `,` `\t` `|`, celui qui donne le nombre de colonnes le plus élevé **et** constant sur les 10 premières lignes non vides.
- xlsx/xls : PhpSpreadsheet, première feuille, `getFormattedValue` **sauf** cellules date → `Y-m-d`, nombres → chaîne avec `.`.

- [ ] **Step 1:** Tests : `test_csv_excel_fr_ansi_accents` (« Écriture », « Génie » intacts, 18 colonnes), `test_csv_bom_virgule` (1er en-tête sans BOM), `test_separateur_point_virgule_avec_virgules_dans_notes` (`12,5;Examen` → 2 colonnes), `test_xlsx_date_et_nombre` (xlsx généré dans le test avec une date Excel et `12.5` → `2026-11-03` et `12.5`), `test_fichier_vide_exception`, `test_extension_pdf_exception`.
- [ ] **Step 2:** ÉCHEC. **Step 3:** Implémenter. **Step 4:** OK.

### Task 4: Compréhension des en-têtes et des valeurs

**Files:** Create `src/Import/HeaderMapper.php`, `src/Import/RowNormalizer.php`, `tests/HeaderMapperTest.php`, `tests/RowNormalizerTest.php`.

**Interfaces — Produces:**
- `HeaderMapper::normalize(string $s): string` — minuscules, sans accents, sans ponctuation, espaces simples (`"N° Matricule "` → `"n matricule"`).
- `HeaderMapper::detect(array $lignes): array{ligneEntete: int, map: array<int,string>, inconnues: string[], manquants: string[]}` — teste les 10 premières lignes, garde celle qui reconnaît le plus de champs (label ou synonyme normalisés, égalité exacte d'abord, puis « contient »), minimum 3 champs sinon `ImportException("Aucune ligne d'en-tête reconnue…")`. `manquants` = champs obligatoires absents.
- `RowNormalizer::normalize(array $brut): array{data: array, erreurs: string[]}` — `$brut` indexé par nom de champ.
  - Notes : `12,5`/`12.5`/`"12"` → float ; hors 0–20 ou non numérique → erreur `"Note initiale invalide : « x »"`.
  - Dates : `jj/mm/aaaa`, `jj-mm-aaaa`, `aaaa-mm-jj`, numéro de série Excel → `Y-m-d` ; `date_depot` vide → aujourd'hui.
  - Énumérations (statut, motif, type_evaluation, niveau) : comparaison via `HeaderMapper::normalize` avec les valeurs de `Referentiel` → valeur officielle ; `statut` vide → `En attente` ; `motif` inconnu → `Autre` ; autres inconnus → erreur listant les valeurs autorisées.
  - Obligatoires : matricule, nom, filiere, niveau, annee_academique, semestre, matiere, type_evaluation → erreur `"Champ obligatoire manquant : Matière"` (libellé du Referentiel).
  - `Acceptée` sans note finale → erreur.

- [ ] **Step 1:** Tests : `test_synonymes_en_tetes` (`["N° matricule", "Nom de l'étudiant", "UE", "Note obtenue"]` → matricule, nom, matiere, note_initiale), `test_entete_sous_un_titre` (ligne 0 = « Liste des requêtes », ligne 1 = en-têtes → `ligneEntete = 1`), `test_aucun_entete_exception`, `test_colonne_inconnue_signalee`, `test_note_virgule`, `test_note_hors_bornes`, `test_date_formats_et_serie_excel` (`45964` → `2025-11-03`), `test_statut_approximatif` (`"acceptee"` → `Acceptée`), `test_obligatoire_manquant`, `test_acceptee_sans_note_finale`.
- [ ] **Step 2:** ÉCHEC. **Step 3:** Implémenter. **Step 4:** OK.

### Task 5: Service d'import (analyse + enregistrement)

**Files:** Create `src/Import/ImportService.php`, `tests/ImportServiceTest.php`.

**Interfaces:**
- Consumes : `FileReader::read`, `HeaderMapper::detect`, `RowNormalizer::normalize`, `RequeteRepository` (`findByNumero`, `findDuplicate`, `create`, `update`).
- Produces : `ImportService::__construct(RequeteRepository $repo)` ;
  `analyser(array $lignes): array{entete: array, inconnues: string[], manquants: string[], lignes: list<array{numLigne: int, action: 'creer'|'maj'|'doublon'|'erreur', data: array, erreurs: string[]}>, resume: array{creer:int, maj:int, doublon:int, erreur:int}}` — `numLigne` = numéro de ligne dans le fichier (1-based) ; numéro présent et existant → `maj` ; numéro présent mais inconnu → `erreur` ; sinon doublon → `doublon` ; sinon `creer`.
  `enregistrer(array $analyse): array{crees:int, maj:int}` — seules `creer` et `maj`, dans une transaction PDO (rollback + relance en cas d'exception).

- [ ] **Step 1:** Tests : `test_analyse_resume`, `test_aller_retour_export_import` (créer 2 requêtes, exporter en CSV via la logique d'en-têtes du Referentiel, changer un statut, réimporter → `maj = 2`, `creer = 0`, total en base inchangé), `test_doublon_ignore`, `test_numero_inconnu_erreur`, `test_transaction_rollback` (2e ligne provoque une exception PDO simulée → 0 ligne en base).
- [ ] **Step 2:** ÉCHEC. **Step 3:** Implémenter. **Step 4:** OK.

### Task 6: Export

**Files:** Create `src/Export/Exporter.php`, `tests/ExporterTest.php`.

**Interfaces — Produces:**
- `Exporter::versXlsx(array $rows, string $cheminSortie): void` — en-têtes = labels du Referentiel dans l'ordre ; en-têtes gras, fond `#1F4E79`, texte blanc ; largeur auto ; `setAutoFilter` ; `freezePane('A2')` ; notes numériques au format `0.00` ; dates en vraies dates `dd/mm/yyyy` ; nom de feuille `Requêtes`.
- `Exporter::versCsv(array $rows, string $cheminSortie): void` — BOM UTF-8, séparateur `;`, notes avec virgule décimale, dates `jj/mm/aaaa`.
- `Exporter::nomFichier(string $ext): string` → `requetes_AAAA-MM-JJ.ext`.

- [ ] **Step 1:** Tests : `test_xlsx_relu_identique` (relire avec FileReader → mêmes valeurs), `test_csv_bom_et_point_virgule`, `test_csv_relu_par_import` (FileReader + HeaderMapper reconnaissent les 18 champs).
- [ ] **Step 2:** ÉCHEC. **Step 3:** Implémenter. **Step 4:** OK.

### Task 7: Interface — connexion, tableau de bord, CRUD, traitement

**Files:** Create `install.php`, `src/auth.php`, `templates/header.php`, `templates/footer.php`, `assets/css/app.css`, `login.php`, `logout.php`, `index.php`, `requetes.php`, `requete_form.php`, `requete.php`, `requete_delete.php`.

**Interfaces:**
- Consumes : `RequeteRepository`, `Referentiel`, `RowNormalizer::normalize` (validation du formulaire), helpers.
- Produces : `require_login(): void`, `csrf_field(): string`, `csrf_check(): void` (403 si invalide), `current_user(): ?array`.
- `install.php` : si `storage/installed.lock` existe → message « déjà installé » ; sinon formulaire (nom, login, mot de passe ×2) → crée la base, exécute `tables.sql` + `seed.sql`, crée le compte, écrit le lock.
- Barre de navigation : Tableau de bord · Requêtes · Nouvelle requête · Importer · Déconnexion.
- `requetes.php` : filtres en GET conservés dans la pagination et transmis tels quels aux boutons d'export ; badge de couleur par statut (attente gris, en cours bleu, acceptée vert, rejetée rouge).
- `requete_delete.php` : POST + CSRF seulement, confirmation JS.

- [ ] **Step 1:** Implémenter les pages.
- [ ] **Step 2:** Vérifier dans le navigateur (`http://gestion-requetes.test`) : install → connexion → tableau de bord (compteurs = seed) → filtre statut + recherche → création (numéro généré) → erreur si champ obligatoire vide → traitement `Acceptée` sans note finale refusé, avec note accepté et date de traitement remplie → suppression → déconnexion redirige vers login sur toute page.
- [ ] **Step 3:** `php tests\run.php` → toujours OK.

### Task 8: Interface — import, export, modèle, exemples, README

**Files:** Create `import.php`, `export.php`, `modele.php`, `exemples/requetes_exemple.xlsx`, `exemples/requetes_exemple_excel_fr.csv`, `README.md`, `storage/imports/.htaccess`.

**Interfaces — Consumes:** `FileReader`, `HeaderMapper`, `ImportService`, `Exporter`, `RequeteRepository::search(..., 0)`.

- `import.php` : étape 1 envoi (contrôle taille/extension) ; étape 2 aperçu (résumé en cartes, colonnes reconnues/inconnues/manquantes, tableau des lignes avec badge d'action et erreurs, analyse sauvée en `storage/imports/<jeton>.json`, jeton en session) ; étape 3 confirmation POST → `enregistrer` → flash « X créées, Y mises à jour » → liste. Fichiers d'aperçu de plus de 24 h supprimés à chaque passage.
- `export.php?format=xlsx|csv&…filtres` : fichier temporaire → téléchargement avec bons en-têtes HTTP.
- `modele.php?format=xlsx|csv` : en-têtes + 1 ligne d'exemple.
- Exemples : générés par un script ponctuel (non livré) — le CSV en Windows-1252 avec `;` pour simuler Excel français, avec 2 lignes en erreur volontaires.
- README : prérequis, activer zip, copier le dossier dans `www`, ouvrir `install.php`, utilisation, format d'import.

- [ ] **Step 1:** Implémenter.
- [ ] **Step 2:** Navigateur : export xlsx et csv filtrés (ouvrir/relire le contenu) ; import des deux fichiers exemples (aperçu correct, accents OK, 2 erreurs affichées) ; confirmation ; réimport d'un export modifié → mises à jour sans doublon ; fichier .pdf renommé et fichier vide → message clair.
- [ ] **Step 3:** `php tests\run.php` → OK.
