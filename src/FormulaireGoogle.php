<?php
/**
 * Génère le script Google Apps Script qui crée, dans le compte Google de l'enseignant, le formulaire de dépôt des
 * requêtes et sa feuille de réponses. Les titres des questions sont les libellés de Referentiel::CHAMPS : la feuille
 * de réponses téléchargée en .xlsx s'importe telle quelle (la colonne « Horodateur » donne la date de dépôt).
 */
final class FormulaireGoogle
{
    /** Note sur 20, virgule ou point, deux décimales au plus (même règle que RowNormalizer). */
    public const MOTIF_NOTE = '^\s*(20([.,]0{1,2})?|1?[0-9]([.,][0-9]{1,2})?)\s*$';
    private const TITRE_MAX = 120;
    private const LONGUEURS = ['filieres' => [100, 'Filière'], 'matieres' => [150, 'Matière']];

    /** @return array{titre: string, description: string, annees: list<string>, semestres: list<string>, filieres: list<string>, matieres: list<string>, niveaux: list<string>, types: list<string>} */
    public static function configurationParDefaut(RequeteRepository $repo, string $aujourdhui): array
    {
        $j = new DateTimeImmutable($aujourdhui);
        $debut = (int) $j->format('Y') - ((int) $j->format('n') >= 9 ? 0 : 1); // l'année académique commence en septembre
        return [
            'titre' => 'Requête de note',
            'description' => "Remplissez ce formulaire pour déposer une requête (réclamation) sur une note.\n"
                . 'Une requête par matière et par évaluation. Vérifiez votre matricule avant d\'envoyer.',
            'annees' => [$debut . '-' . ($debut + 1)],
            'semestres' => $repo->distinctValues('semestre') ?: ['S1', 'S2'],
            'filieres' => $repo->distinctValues('filiere'),
            'matieres' => $repo->distinctValues('matiere'),
            'niveaux' => Referentiel::NIVEAUX,
            'types' => Referentiel::TYPES_EVALUATION,
        ];
    }

    /**
     * Lit le formulaire de configuration (listes : une valeur par ligne). Les doublons et lignes vides sont retirés,
     * les semestres et années normalisés (« s1 » → « S1 », « 2025/2026 » → « 2025-2026 »).
     *
     * @return array{config: array, erreurs: list<string>}
     */
    public static function depuisSaisie(array $saisie): array
    {
        $erreurs = [];
        $texte = fn(string $cle) => is_string($saisie[$cle] ?? null) ? trim($saisie[$cle]) : '';
        $config = [
            'titre' => $texte('titre'),
            'description' => $texte('description'),
            'annees' => [],
            'semestres' => [],
            'filieres' => self::liste($texte('filieres')),
            'matieres' => self::liste($texte('matieres')),
            'niveaux' => self::cochees($saisie['niveaux'] ?? [], Referentiel::NIVEAUX),
            'types' => self::cochees($saisie['types'] ?? [], Referentiel::TYPES_EVALUATION),
        ];

        if ($config['titre'] === '') {
            $erreurs[] = 'Le titre du formulaire est obligatoire.';
        } elseif (mb_strlen($config['titre']) > self::TITRE_MAX) {
            $erreurs[] = 'Le titre du formulaire est trop long (' . self::TITRE_MAX . ' caractères maximum).';
        }
        foreach (self::liste($texte('annees')) as $annee) {
            if (preg_match('#^(\d{4})\s*[-/]\s*(\d{4})$#', $annee, $m) === 1) {
                $config['annees'][] = $m[1] . '-' . $m[2];
            } else {
                $erreurs[] = "Année académique invalide : « $annee » (exemple : 2025-2026).";
            }
        }
        foreach (self::liste($texte('semestres')) as $semestre) {
            if (preg_match('/^(?:s(?:emestre)?\s*)?(\d{1,2})$/i', $semestre, $m) === 1) {
                $config['semestres'][] = 'S' . (int) $m[1];
            } else {
                $erreurs[] = "Semestre invalide : « $semestre » (exemple : S1).";
            }
        }
        $config['annees'] = array_values(array_unique($config['annees']));
        $config['semestres'] = array_values(array_unique($config['semestres']));
        foreach (['annees' => 'une année académique', 'semestres' => 'un semestre', 'niveaux' => 'un niveau', 'types' => "un type d'évaluation"] as $cle => $nom) {
            if ($config[$cle] === [] && !self::aErreurSur($erreurs, $cle)) {
                $erreurs[] = "Indiquez au moins $nom.";
            }
        }
        foreach (self::LONGUEURS as $cle => [$max, $label]) {
            foreach ($config[$cle] as $valeur) {
                if (mb_strlen($valeur) > $max) {
                    $erreurs[] = "$label trop longue ($max caractères maximum) : « $valeur ».";
                }
            }
        }
        return ['config' => $config, 'erreurs' => $erreurs];
    }

    /**
     * Questions du formulaire, dans l'ordre (le matricule en premier : colonne B de la feuille de réponses).
     * Une liste vide (filières, matières) devient une question à réponse libre.
     *
     * @return list<array{champ: string, titre: string, aide: string, type: string, choix: list<string>, obligatoire: bool, motif?: string, messageMotif?: string}>
     */
    public static function questions(array $config): array
    {
        $label = fn(string $champ) => Referentiel::CHAMPS[$champ]['label'];
        $q = fn(string $champ, string $type, string $aide, array $choix = [], bool $obligatoire = true) => [
            'champ' => $champ, 'titre' => $label($champ), 'aide' => $aide,
            'type' => $choix === [] && in_array($type, ['liste', 'choix'], true) ? 'texte' : $type,
            'choix' => array_values($choix), 'obligatoire' => $obligatoire,
        ];
        $note = $q('note_initiale', 'texte', 'La note que vous avez obtenue, sur 20 (par exemple 9,5). Laissez vide si aucune note n\'est affichée.', [], false);
        $note['motif'] = self::MOTIF_NOTE;
        $note['messageMotif'] = 'Indiquez une note entre 0 et 20, par exemple 9,5.';
        return [
            $q('matricule', 'texte', 'Tel qu\'il figure sur votre carte d\'étudiant.'),
            $q('nom', 'texte', ''),
            $q('prenom', 'texte', '', [], false),
            $q('filiere', 'liste', $config['filieres'] === [] ? 'Écrivez le nom complet de votre filière.' : '', $config['filieres']),
            $q('niveau', 'liste', '', $config['niveaux']),
            $q('annee_academique', 'liste', '', $config['annees']),
            $q('semestre', 'liste', '', $config['semestres']),
            $q('matiere', 'liste', $config['matieres'] === [] ? 'Écrivez le nom complet de la matière (ou UE).' : '', $config['matieres']),
            $q('type_evaluation', 'liste', '', $config['types']),
            $q('motif', 'choix', '', Referentiel::MOTIFS),
            $note,
            $q('description', 'paragraphe', 'Expliquez précisément votre réclamation (exercice concerné, erreur constatée…).', [], false),
        ];
    }

    /** Script Google Apps Script complet, à coller dans un nouveau projet sur script.google.com. */
    public static function script(array $config, string $aujourdhui): string
    {
        $json = fn(mixed $v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $questions = array_map(function (array $q) {
            unset($q['champ']);
            return $q;
        }, self::questions($config));
        $date = (new DateTimeImmutable($aujourdhui))->format('d/m/Y');
        return <<<JS
            /**
             * Formulaire Google de dépôt des requêtes de notes — généré par l'application « Gestion des requêtes » le $date.
             *
             * Mode d'emploi :
             *   1. Sur https://script.google.com, cliquez « Nouveau projet », effacez le contenu et collez ce script.
             *   2. Enregistrez (icône disquette), puis cliquez « Exécuter » (fonction creerFormulaireRequetes).
             *   3. Autorisez l'accès à votre compte : c'est votre propre script, il crée le formulaire et la feuille de réponses
             *      dans votre Google Drive. Si Google affiche « Google n'a pas validé cette application », cliquez
             *      « Paramètres avancés », puis « Accéder à … (non sécurisé) ».
             *   4. Le « Journal d'exécution » affiche le lien à partager aux étudiants et celui de la feuille de réponses.
             *
             * Ne modifiez pas les titres des questions : l'application les utilise pour reconnaître les colonnes à l'import.
             */

            var TITRE = {$json($config['titre'])};
            var DESCRIPTION = {$json($config['description'])};
            var CONFIRMATION = "Votre requête a bien été enregistrée. Elle sera examinée par l'enseignant.";
            var QUESTIONS = {$json($questions)};

            function creerFormulaireRequetes() {
              var formulaire = FormApp.create(TITRE);
              formulaire.setDescription(DESCRIPTION);
              formulaire.setConfirmationMessage(CONFIRMATION);
              formulaire.setShowLinkToRespondAgain(true);

              QUESTIONS.forEach(function (q) {
                var question;
                if (q.type === 'liste') {
                  question = formulaire.addListItem().setChoiceValues(q.choix);
                } else if (q.type === 'choix') {
                  question = formulaire.addMultipleChoiceItem().setChoiceValues(q.choix);
                } else if (q.type === 'paragraphe') {
                  question = formulaire.addParagraphTextItem();
                } else {
                  question = formulaire.addTextItem();
                  if (q.motif) {
                    question.setValidation(FormApp.createTextValidation()
                      .setHelpText(q.messageMotif)
                      .requireTextMatchesPattern(q.motif)
                      .build());
                  }
                }
                question.setTitle(q.titre).setRequired(q.obligatoire);
                if (q.aide) {
                  question.setHelpText(q.aide);
                }
              });

              var classeur = SpreadsheetApp.create(TITRE + ' (réponses)');
              classeur.setSpreadsheetLocale('fr_FR'); // dates jj/mm/aaaa si la feuille est téléchargée en CSV
              formulaire.setDestination(FormApp.DestinationType.SPREADSHEET, classeur.getId());
              try {
                SpreadsheetApp.flush();
                classeur.getSheets().forEach(function (feuille) {
                  if (feuille.getFormUrl()) {
                    feuille.getRange('B:B').setNumberFormat('@'); // matricules en texte : garde les zéros initiaux
                  } else if (feuille.getLastRow() === 0 && classeur.getSheets().length > 1) {
                    classeur.deleteSheet(feuille); // feuille vide créée avec le classeur
                  }
                });
              } catch (e) {
                Logger.log('Mise en forme de la feuille de réponses ignorée : ' + e);
              }

              Logger.log('Lien à partager aux étudiants : ' + formulaire.getPublishedUrl());
              Logger.log('Feuille des réponses (Fichier > Télécharger > Microsoft Excel, puis Importer dans l\'application) : ' + classeur.getUrl());
              Logger.log('Modifier le formulaire : ' + formulaire.getEditUrl());
            }

            JS;
    }

    /** @return list<string> valeurs d'un champ texte (une par ligne ou séparées par « ; »), sans doublon ni vide */
    private static function liste(string $texte): array
    {
        $valeurs = [];
        foreach (preg_split('/[\r\n;]+/', $texte) as $v) {
            $v = trim(preg_replace('/\s+/u', ' ', $v));
            if ($v !== '' && !isset($valeurs[mb_strtolower($v)])) {
                $valeurs[mb_strtolower($v)] = $v;
            }
        }
        return array_values($valeurs);
    }

    /** @return list<string> valeurs cochées, dans l'ordre du référentiel */
    private static function cochees(mixed $cochees, array $autorisees): array
    {
        $cochees = is_array($cochees) ? $cochees : [];
        return array_values(array_filter($autorisees, fn($v) => in_array($v, $cochees, true)));
    }

    private static function aErreurSur(array $erreurs, string $cle): bool
    {
        $mot = ['annees' => 'Année', 'semestres' => 'Semestre'][$cle] ?? null;
        foreach ($erreurs as $e) {
            if ($mot !== null && str_starts_with($e, $mot)) {
                return true;
            }
        }
        return false;
    }
}
