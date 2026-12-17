# Archivage automatique et statistiques par période — Conception

Date : 17/12/2026 · Suite de [2026-12-11-gestion-requetes-design.md](2026-12-11-gestion-requetes-design.md)

Choix de l'utilisateur : archivage **automatique** ; statistiques sur une **plage de dates** avec une évolution
**par jour, semaine ou mois**. (Le formulaire Google pour les étudiants fera l'objet d'une conception séparée.)

## 1. Archivage automatique

### Règle

- Une requête **Acceptée** ou **Rejetée** est archivée automatiquement **`DELAI_ARCHIVAGE_JOURS` jours**
  (30 par défaut, réglable dans `config/config.local.php` ; 0 = archivage désactivé) après sa date de traitement.
- Les requêtes En attente / En cours ne sont jamais archivées.
- L'archivage a lieu à chaque page de l'application ouverte par l'enseignant connecté (une seule requête SQL) ;
  un message indique combien de requêtes viennent d'être archivées.
- **Restaurer** une requête la remet dans la liste courante et repousse son prochain archivage automatique de
  `DELAI_ARCHIVAGE_JOURS` jours à partir de la restauration.
- Une requête archivée repassée En attente / En cours (fiche ou import) sort automatiquement des archives.

### Données

`requetes` reçoit deux colonnes : `archivee_le DATE NULL` (null = requête courante) et `restauree_le DATE NULL`,
avec un index sur `archivee_le`. Les bases déjà installées sont mises à jour automatiquement (ajout des colonnes
à la première page ouverte après la mise à jour, une fois par session) : rien à faire chez le professeur.

### Écrans

- **Requêtes** et **tableau de bord** : uniquement les requêtes courantes. Le tableau de bord affiche en plus le
  nombre de requêtes archivées.
- Nouvelle page **Archives** (menu) : mêmes recherche, filtres, pagination et exports Excel/CSV que la liste,
  avec la date d'archivage et un bouton **Restaurer**.
- **Fiche** : une requête archivée affiche « Archivée le … » et le bouton Restaurer ; une requête traitée indique
  la date à laquelle elle sera archivée.
- **Import** : la détection de doublons couvre aussi les archives (un même fichier de réponses réimporté ne recrée
  pas d'anciennes requêtes) ; un numéro de requête archivée met à jour cette requête.
- **Statistiques** : incluent toujours les requêtes archivées (sinon les anciennes décisions disparaîtraient des
  taux et des gains).

## 2. Statistiques par période

### Période

- Filtre **Du … Au …** sur la **date de dépôt** (bornes incluses, l'une ou l'autre peut rester vide).
- Raccourcis : Aujourd'hui, Cette semaine (lundi → dimanche), Ce mois, Cette année, Tout.
- Boutons **‹ précédent / suivant ›** : décalent d'un jour, d'une semaine, d'un mois ou d'une année quand la
  période correspond exactement à l'une de ces unités, sinon de la durée de la période.
- Dates invalides ignorées ; si Du > Au, elles sont inversées.

### Évolution

- Le graphique « Évolution mensuelle » devient **Évolution des dépôts**, **par jour, par semaine ou par mois**
  (choix « Automatique » par défaut : jour jusqu'à 31 jours, semaine jusqu'à 6 mois, mois au-delà).
- Les jours / semaines / mois sans requête apparaissent avec 0 (axe continu).
- Au-delà de 370 colonnes, la granularité passe automatiquement à la suivante (signalé à l'écran).

### Ce qui suit la période

Tous les indicateurs, répartitions et la liste des retards ; l'impression (période rappelée en en-tête) ;
l'export Excel (période dans le Résumé, feuille « Évolution » avec son graphique par jour / semaine / mois).

## Tests

- Archivage : délai respecté (pile / dépassé), statuts ouverts jamais archivés, restauration et nouveau délai,
  réouverture qui désarchive, filtres de recherche courantes / archives, mise à jour du schéma idempotente.
- Période : validation et inversion des dates, décalages (jour, semaine, mois, année, plage libre, fin de mois),
  granularité automatique, évolution avec zéros, filtre de période sur le résumé, export Excel.

## 3. Formulaire Google pour les étudiants

Choix de l'utilisateur : **script Google Apps Script + import du fichier de réponses** (pas d'API ni de compte
Google Cloud). Filières et matières : listes saisies par l'enseignant ; une liste vide devient une réponse libre.

- Page **Formulaire Google** : l'enseignant configure années académiques, semestres, filières, matières (une valeur
  par ligne), niveaux et types d'évaluation ; l'application génère un script (`FormulaireGoogle::script`) à coller et
  exécuter une fois sur script.google.com. Le script crée le formulaire, la feuille de réponses (paramètres régionaux
  fr_FR, colonne Matricule au format texte) et affiche les liens dans le journal d'exécution.
- Les titres des questions sont les libellés de `Referentiel::CHAMPS` : la feuille de réponses s'importe telle quelle.
  « Horodateur » / « Timestamp » sont des synonymes de la date de dépôt ; « Adresse e-mail » est ignorée.
- Réimporter la feuille complète ne recrée rien : la détection de doublons (archives comprises) ignore les requêtes déjà
  importées.
- Note obtenue facultative, contrôlée dans Google Forms (expression régulière `FormulaireGoogle::MOTIF_NOTE`, même
  règle que l'import) ; motif à choix unique parmi `Referentiel::MOTIFS`.
