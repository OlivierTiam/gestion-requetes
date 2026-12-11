<?php
/** Repère la ligne d'en-têtes d'un fichier importé et associe chaque colonne à un champ. */
class HeaderMapper
{
    private const LIGNES_SCANNEES = 10;
    private const MIN_CHAMPS = 3;
    /** Longueur minimale d'un terme pour le rapprochement par « contient » (évite « n », « ue »...). */
    private const MIN_CONTIENT = 3;

    /** Termes trop génériques pour le rapprochement par « contient » (« Date de naissance » n'est pas une date de dépôt). */
    private const EXACT_SEULEMENT = ['date'];

    /** Minuscules, sans accents, sans ponctuation, espaces simples ("N° Matricule " => "n matricule"). */
    public static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'ç' => 'c',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae',
            "\u{FEFF}" => '', "\u{00A0}" => ' ',
        ]);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim($s);
    }

    /**
     * @param array<int, list<string>> $lignes lignes indexées par leur numéro d'origine
     * @return array{ligneEntete: int, map: array<int,string>, inconnues: string[], manquants: string[]}
     * @throws ImportException
     */
    public static function detect(array $lignes): array
    {
        $meilleur = null;
        $vues = 0;
        foreach ($lignes as $numero => $cellules) {
            if ($vues++ >= self::LIGNES_SCANNEES) {
                break;
            }
            $resultat = self::analyser(array_values($cellules));
            $nb = count($resultat['map']);
            if ($nb >= self::MIN_CHAMPS && ($meilleur === null || $nb > count($meilleur['map']))) {
                $meilleur = ['ligneEntete' => (int)$numero] + $resultat;
            }
        }
        if ($meilleur === null) {
            throw new ImportException("Aucune ligne d'en-tête reconnue dans les 10 premières lignes du fichier.");
        }

        $manquants = [];
        foreach (Referentiel::CHAMPS as $champ => $def) {
            if ($def['obligatoire'] && !in_array($champ, $meilleur['map'], true)) {
                $manquants[] = $champ;
            }
        }
        $meilleur['manquants'] = $manquants;
        return $meilleur;
    }

    /** @return array{map: array<int,string>, inconnues: string[]} */
    private static function analyser(array $cellules): array
    {
        $termes = self::termes();
        $map = [];
        $inconnues = [];
        $pris = [];
        $normalises = [];
        foreach ($cellules as $i => $texte) {
            $n = self::normalize((string)$texte);
            if ($n !== '') {
                $normalises[$i] = $n;
            }
        }
        // Passe 1 : égalité exacte sur toute la ligne.
        foreach ($normalises as $i => $n) {
            $champ = self::trouverExact($n, $termes, $pris);
            if ($champ !== null) {
                $pris[$champ] = true;
                $map[$i] = $champ;
            }
        }
        // Passe 2 : « contient » sur les cellules restantes.
        foreach ($normalises as $i => $n) {
            if (isset($map[$i])) {
                continue;
            }
            $champ = self::trouverContenu($n, $termes, $pris);
            if ($champ === null) {
                $inconnues[] = trim((string)$cellules[$i]);
                continue;
            }
            $pris[$champ] = true;
            $map[$i] = $champ;
        }
        ksort($map);
        return ['map' => $map, 'inconnues' => $inconnues];
    }

    /** @return list<array{0:string,1:string}> paires [terme normalisé, champ], label et synonymes */
    private static function termes(): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (Referentiel::CHAMPS as $champ => $def) {
                foreach (array_merge([$def['label']], $def['synonymes']) as $t) {
                    $cache[] = [self::normalize($t), $champ];
                }
            }
        }
        return $cache;
    }

    private static function trouverExact(string $n, array $termes, array $pris): ?string
    {
        foreach ($termes as [$terme, $champ]) {
            if ($terme === $n && !isset($pris[$champ])) {
                return $champ;
            }
        }
        return null;
    }

    private static function trouverContenu(string $n, array $termes, array $pris): ?string
    {
        $meilleur = null;
        $longueur = 0;
        $entoure = ' ' . $n . ' ';
        foreach ($termes as [$terme, $champ]) {
            if (isset($pris[$champ]) || in_array($terme, self::EXACT_SEULEMENT, true) || strlen($terme) < self::MIN_CONTIENT || strlen($terme) <= $longueur) {
                continue;
            }
            if (str_contains($entoure, ' ' . $terme . ' ')) {
                $meilleur = $champ;
                $longueur = strlen($terme);
            }
        }
        return $meilleur;
    }
}
