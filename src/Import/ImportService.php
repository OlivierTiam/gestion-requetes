<?php
/** Analyse un fichier importé (aperçu ligne par ligne) puis enregistre les lignes valides en une transaction. */
class ImportService
{
    public function __construct(private RequeteRepository $repo)
    {
    }

    /**
     * @param array<int, list<string>> $lignes sortie de FileReader::read (clés = numéros de ligne du fichier)
     * @return array{entete: array<int,string>, inconnues: string[], manquants: string[],
     *     lignes: list<array{numLigne: int, action: string, data: array, erreurs: string[]}>,
     *     resume: array{creer:int, maj:int, doublon:int, erreur:int}}
     * @throws ImportException
     */
    public function analyser(array $lignes): array
    {
        $entete = HeaderMapper::detect($lignes);
        $resultat = [
            'entete' => $entete['map'],
            'inconnues' => $entete['inconnues'],
            'manquants' => $entete['manquants'],
            'lignes' => [],
            'resume' => ['creer' => 0, 'maj' => 0, 'doublon' => 0, 'erreur' => 0],
        ];

        $vus = []; // clé de doublon => numéro de ligne (lignes « creer » déjà vues dans le fichier)
        foreach ($lignes as $numLigne => $cellules) {
            if ($numLigne <= $entete['ligneEntete']) {
                continue;
            }
            $brut = $this->brut($entete['map'], array_values($cellules));
            if (implode('', $brut) === '') {
                continue;
            }
            $ligne = ['numLigne' => (int)$numLigne] + $this->analyserLigne($brut, $vus, (int)$numLigne);
            $resultat['lignes'][] = $ligne;
            $resultat['resume'][$ligne['action']]++;
        }
        return $resultat;
    }

    /**
     * Enregistre les lignes « creer » et « maj » dans une transaction (rollback et relance en cas d'exception).
     * @return array{crees:int, maj:int}
     */
    public function enregistrer(array $analyse): array
    {
        return $this->repo->transaction(function () use ($analyse): array {
            $crees = 0;
            $maj = 0;
            foreach ($analyse['lignes'] as $ligne) {
                $data = $ligne['data'];
                if ($ligne['action'] === 'creer') {
                    unset($data['id']);
                    $this->repo->create($data);
                    $crees++;
                } elseif ($ligne['action'] === 'maj') {
                    $id = (int)$data['id'];
                    unset($data['id']);
                    $this->repo->update($id, $data);
                    $maj++;
                }
            }
            return ['crees' => $crees, 'maj' => $maj];
        });
    }

    /** @return array<string,string> champ => valeur de la cellule ('' si la ligne est plus courte) */
    private function brut(array $map, array $cellules): array
    {
        $brut = [];
        foreach ($map as $position => $champ) {
            $brut[$champ] = trim((string)($cellules[$position] ?? ''));
        }
        return $brut;
    }

    /** @return array{action: string, data: array, erreurs: string[]} */
    private function analyserLigne(array $brut, array &$vus, int $numLigne): array
    {
        $numero = mb_strtoupper(trim($brut['numero'] ?? ''), 'UTF-8');
        if ($numero !== '') {
            $existante = $this->repo->findByNumero($numero);
            if ($existante === null) {
                return ['action' => 'erreur', 'data' => RowNormalizer::normalize($brut)['data'],
                    'erreurs' => ["Numéro de requête inconnu : $numero"]];
            }
            return $this->analyserMaj($existante, $brut);
        }

        $n = RowNormalizer::normalize($brut);
        if ($n['erreurs'] !== []) {
            return ['action' => 'erreur', 'data' => $n['data'], 'erreurs' => $n['erreurs']];
        }
        $doublon = $this->repo->findDuplicate($n['data']);
        if ($doublon !== null) {
            return ['action' => 'doublon', 'data' => $n['data'], 'erreurs' => [
                'Doublon : une requête existe déjà pour ce matricule, cette matière, ce semestre, cette année'
                . " et ce type d'évaluation ({$doublon['numero']}" . (empty($doublon['archivee_le']) ? '' : ', archivée') . ').',
            ]];
        }
        $cle = implode("\x1f", array_map(fn($c) => mb_strtolower((string)$n['data'][$c], 'UTF-8'),
            ['matricule', 'matiere', 'semestre', 'annee_academique', 'type_evaluation']));
        if (isset($vus[$cle])) {
            return ['action' => 'doublon', 'data' => $n['data'], 'erreurs' => ["Doublon de la ligne {$vus[$cle]} du fichier."]];
        }
        $vus[$cle] = $numLigne;
        return ['action' => 'creer', 'data' => $n['data'], 'erreurs' => []];
    }

    /** Fusionne la ligne existante avec les seules cellules non vides du fichier, puis valide. */
    private function analyserMaj(array $existante, array $brut): array
    {
        $fusion = [];
        foreach (array_keys(Referentiel::CHAMPS) as $champ) {
            $fusion[$champ] = (string)($existante[$champ] ?? '');
            if (($brut[$champ] ?? '') !== '') {
                $fusion[$champ] = $brut[$champ];
            }
        }
        $n = RowNormalizer::normalize($fusion);
        if ($n['erreurs'] !== []) {
            return ['action' => 'erreur', 'data' => $n['data'], 'erreurs' => $n['erreurs']];
        }
        return ['action' => 'maj', 'data' => ['id' => (int)$existante['id']] + $n['data'], 'erreurs' => []];
    }
}
