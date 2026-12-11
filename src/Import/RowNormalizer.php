<?php
use PhpOffice\PhpSpreadsheet\Shared\Date;

/** Nettoie et valide une ligne (valeurs brutes indexées par nom de champ). */
class RowNormalizer
{
    private const ENUMS = [
        'statut' => Referentiel::STATUTS,
        'motif' => Referentiel::MOTIFS,
        'type_evaluation' => Referentiel::TYPES_EVALUATION,
        'niveau' => Referentiel::NIVEAUX,
    ];
    private const NOTES = ['note_initiale', 'note_finale'];
    /** Longueurs maximales des colonnes texte (database/tables.sql) : [caractères, accord de « long »]. */
    private const LONGUEURS = [
        'numero' => [20, 'long'],
        'matricule' => [50, 'long'],
        'nom' => [100, 'long'],
        'prenom' => [100, 'long'],
        'filiere' => [100, 'longue'],
        'matiere' => [150, 'longue'],
    ];
    private const DATES = ['date_depot', 'date_traitement'];

    /** @return array{data: array, erreurs: string[]} */
    public static function normalize(array $brut): array
    {
        $data = [];
        $erreurs = [];

        foreach (Referentiel::CHAMPS as $champ => $def) {
            $valeur = trim((string)($brut[$champ] ?? ''));
            $label = $def['label'];

            if ($valeur === '') {
                $data[$champ] = self::valeurVide($champ);
                if ($def['obligatoire']) {
                    $erreurs[] = "Champ obligatoire manquant : $label";
                }
                continue;
            }

            if ($champ === 'semestre') {
                $data[$champ] = self::semestre($valeur, $erreurs);
            } elseif ($champ === 'annee_academique') {
                $data[$champ] = self::anneeAcademique($valeur, $erreurs);
            } elseif ($champ === 'numero') {
                $data[$champ] = self::longueur($champ, mb_strtoupper($valeur, 'UTF-8'), $label, $erreurs);
            } elseif (isset(self::ENUMS[$champ])) {
                $data[$champ] = self::enumeration($champ, $valeur, $label, $erreurs);
            } elseif (in_array($champ, self::NOTES, true)) {
                $data[$champ] = self::note($valeur, $label, $erreurs);
            } elseif (in_array($champ, self::DATES, true)) {
                $data[$champ] = self::date($valeur, $label, $erreurs);
            } else {
                $data[$champ] = self::longueur($champ, $valeur, $label, $erreurs);
            }
        }

        $noteFinaleSaisie = trim((string)($brut['note_finale'] ?? '')) !== '';
        if ($data['statut'] === 'Acceptée' && $data['note_finale'] === null && !$noteFinaleSaisie) {
            $erreurs[] = 'Une requête acceptée doit avoir une note finale.';
        }
        return ['data' => $data, 'erreurs' => $erreurs];
    }

    /** « Semestre 1 », « s1 », « 1 » => « S1 » ; le reste ne doit pas dépasser 3 caractères (colonne VARCHAR(3)). */
    private static function semestre(string $valeur, array &$erreurs): ?string
    {
        if (preg_match('/^(?:s(?:emestre)?\s*)?(\d{1,2})$/i', $valeur, $m) === 1) {
            return 'S' . $m[1];
        }
        if (mb_strlen($valeur, 'UTF-8') > 3) {
            $erreurs[] = "Semestre invalide : « $valeur » (exemple : S1)";
            return null;
        }
        return mb_strtoupper($valeur, 'UTF-8');
    }

    /** « 2025-2026 », « 2025 / 2026 », « 2025/2026 » => « 2025-2026 ». */
    private static function anneeAcademique(string $valeur, array &$erreurs): ?string
    {
        if (preg_match('#^(\d{4})\s*[-/]\s*(\d{4})$#', $valeur, $m) === 1) {
            return $m[1] . '-' . $m[2];
        }
        $erreurs[] = "Année académique invalide : « $valeur » (exemple : 2025-2026)";
        return null;
    }

    private static function longueur(string $champ, string $valeur, string $label, array &$erreurs): string
    {
        if (isset(self::LONGUEURS[$champ]) && mb_strlen($valeur, 'UTF-8') > self::LONGUEURS[$champ][0]) {
            [$max, $adjectif] = self::LONGUEURS[$champ];
            $erreurs[] = "$label trop $adjectif ($max caractères maximum)";
        }
        return $valeur;
    }

    private static function valeurVide(string $champ): ?string
    {
        return match ($champ) {
            'statut' => 'En attente',
            'motif' => 'Autre',
            'date_depot' => date('Y-m-d'),
            default => null,
        };
    }

    private static function enumeration(string $champ, string $valeur, string $label, array &$erreurs): ?string
    {
        $cle = HeaderMapper::normalize($valeur);
        foreach (self::ENUMS[$champ] as $officielle) {
            if (HeaderMapper::normalize($officielle) === $cle) {
                return $officielle;
            }
        }
        if ($champ === 'motif') {
            return 'Autre';
        }
        $erreurs[] = "$label invalide : « $valeur » (valeurs autorisées : " . implode(', ', self::ENUMS[$champ]) . ')';
        return null;
    }

    private static function note(string $valeur, string $label, array &$erreurs): ?float
    {
        $v = str_replace([' ', "\u{00A0}"], '', $valeur);
        if (preg_match('/^\d+(?:[.,]\d+)?$/', $v) === 1) {
            $note = (float)str_replace(',', '.', $v);
            if ($note <= 20) {
                return round($note, 2);
            }
            $erreurs[] = "$label invalide : « $valeur » (doit être entre 0 et 20)";
        } else {
            $erreurs[] = "$label invalide : « $valeur » (doit être un nombre entre 0 et 20)";
        }
        return null;
    }

    private static function date(string $valeur, string $label, array &$erreurs): ?string
    {
        $v = $valeur;
        if (preg_match('/^\d+(?:[.,]\d+)?$/', $v) === 1) {
            $serie = (float)str_replace(',', '.', $v);
            if ($serie >= 20000 && $serie <= 80000) {
                return Date::excelToDateTimeObject($serie)->format('Y-m-d');
            }
        } elseif (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})(?:\s.*)?$#', $v, $m) === 1) {
            [$j, $mo, $a] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        } elseif (preg_match('#^(\d{4})[/\-.](\d{1,2})[/\-.](\d{1,2})(?:[T\s].*)?$#', $v, $m) === 1) {
            [$a, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
        }
        if (isset($a) && checkdate($mo, $j, $a)) {
            return sprintf('%04d-%02d-%02d', $a, $mo, $j);
        }
        $erreurs[] = "$label invalide : « $valeur »";
        return null;
    }
}
