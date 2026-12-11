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

            if ($champ === 'numero' || $champ === 'semestre') {
                $data[$champ] = mb_strtoupper($valeur, 'UTF-8');
            } elseif (isset(self::ENUMS[$champ])) {
                $data[$champ] = self::enumeration($champ, $valeur, $label, $erreurs);
            } elseif (in_array($champ, self::NOTES, true)) {
                $data[$champ] = self::note($valeur, $label, $erreurs);
            } elseif (in_array($champ, self::DATES, true)) {
                $data[$champ] = self::date($valeur, $label, $erreurs);
            } else {
                $data[$champ] = $valeur;
            }
        }

        $noteFinaleSaisie = trim((string)($brut['note_finale'] ?? '')) !== '';
        if ($data['statut'] === 'Acceptée' && $data['note_finale'] === null && !$noteFinaleSaisie) {
            $erreurs[] = 'Une requête acceptée doit avoir une note finale.';
        }
        return ['data' => $data, 'erreurs' => $erreurs];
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
