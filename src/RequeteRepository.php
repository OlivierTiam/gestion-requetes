<?php
class RequeteRepository
{
    private const COLONNES_FILTRE = ['statut', 'filiere', 'niveau', 'semestre', 'annee_academique'];
    private const COLONNES_DISTINCTES = ['filiere', 'annee_academique', 'semestre', 'matiere'];
    private const COLONNES_NULLABLES = ['prenom', 'description', 'note_initiale', 'note_finale', 'decision', 'date_traitement'];
    /** Valeurs de $filtres['vue'] : requêtes courantes (défaut), archivées, ou toutes. */
    public const VUES = ['courantes', 'archives', 'toutes'];

    public function __construct(private PDO $pdo)
    {
    }

    public function create(array $data): int
    {
        $data = $this->preparer($data);
        $data = $this->remplirDateTraitement($data, null);
        $cols = array_keys($data);
        $sql = 'INSERT INTO requetes (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')';
        $this->pdo->prepare($sql)->execute($data);
        $id = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('UPDATE requetes SET numero = ? WHERE id = ?')
            ->execute([sprintf('REQ-%s-%04d', date('Y'), $id), $id]);
        return $id;
    }

    public function update(int $id, array $data): void
    {
        $data = $this->preparer($data);
        $data = $this->remplirDateTraitement($data, $this->find($id));
        if ($data === []) {
            return;
        }
        if (in_array($data['statut'] ?? null, ['En attente', 'En cours'], true)) {
            $data['archivee_le'] = null; // une requête rouverte revient dans la liste courante
        }
        $set = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($data)));
        $data['id'] = $id;
        $this->pdo->prepare("UPDATE requetes SET $set WHERE id = :id")->execute($data);
    }

    /** Exécute $fn dans une transaction : commit si tout va bien, sinon rollback et relance de l'exception. */
    public function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $resultat = $fn();
            $this->pdo->commit();
            return $resultat;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM requetes WHERE id = ?')->execute([$id]);
    }

    public function find(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM requetes WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByNumero(string $numero): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM requetes WHERE numero = ?');
        $st->execute([$numero]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * @param array $filtres q, statut, filiere, niveau, semestre, annee_academique et vue (voir VUES)
     * @return array{rows: array, total: int}
     */
    public function search(array $filtres, int $page = 1, int $parPage = 20): array
    {
        $where = [];
        $params = [];
        $vue = in_array($filtres['vue'] ?? '', self::VUES, true) ? $filtres['vue'] : 'courantes';
        if ($vue === 'courantes') {
            $where[] = 'archivee_le IS NULL';
        } elseif ($vue === 'archives') {
            $where[] = 'archivee_le IS NOT NULL';
        }
        $q = trim((string) ($filtres['q'] ?? ''));
        if ($q !== '') {
            $parts = [];
            foreach (['matricule', 'nom', 'prenom', 'matiere', 'numero'] as $i => $col) {
                $parts[] = "$col LIKE :q$i";
                $params["q$i"] = '%' . addcslashes($q, '\\%_') . '%';
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        foreach (self::COLONNES_FILTRE as $col) {
            $v = (string) ($filtres[$col] ?? '');
            if ($v !== '') {
                $where[] = "$col = :$col";
                $params[$col] = $v;
            }
        }
        $cond = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $st = $this->pdo->prepare("SELECT COUNT(*) FROM requetes$cond");
        $st->execute($params);
        $total = (int) $st->fetchColumn();

        $ordre = $vue === 'archives' ? 'archivee_le DESC, date_depot DESC, id DESC' : 'date_depot DESC, id DESC';
        $sql = "SELECT * FROM requetes$cond ORDER BY $ordre";
        if ($parPage > 0) {
            $sql .= ' LIMIT ' . $parPage . ' OFFSET ' . (max(1, $page) - 1) * $parPage;
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return ['rows' => $st->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** @return array<string,int> nombre de requêtes courantes (non archivées) par statut */
    public function countByStatut(): array
    {
        $counts = array_fill_keys(Referentiel::STATUTS, 0);
        $rows = $this->pdo->query('SELECT statut, COUNT(*) AS n FROM requetes WHERE archivee_le IS NULL GROUP BY statut')
            ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $counts[$r['statut']] = (int) $r['n'];
        }
        return $counts;
    }

    public function countArchives(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM requetes WHERE archivee_le IS NOT NULL')->fetchColumn();
    }

    /**
     * Archive les requêtes acceptées ou rejetées traitées (ou restaurées) depuis au moins $jours jours.
     * $jours <= 0 : archivage désactivé. Renvoie le nombre de requêtes archivées.
     */
    public function archiverAutomatiquement(int $jours, ?string $aujourdhui = null): int
    {
        if ($jours <= 0) {
            return 0;
        }
        $st = $this->pdo->prepare(
            "UPDATE requetes SET archivee_le = :aujourdhui
             WHERE archivee_le IS NULL AND statut IN ('Acceptée','Rejetée')
               AND GREATEST(COALESCE(date_traitement, DATE(updated_at)), COALESCE(restauree_le, '1000-01-01'))
                   <= DATE_SUB(:aujourdhui2, INTERVAL :jours DAY)"
        );
        $jour = $aujourdhui ?? date('Y-m-d');
        $st->execute(['aujourdhui' => $jour, 'aujourdhui2' => $jour, 'jours' => $jours]);
        return $st->rowCount();
    }

    /** Date (Y-m-d) à laquelle une requête courante sera archivée automatiquement ; null si elle ne le sera pas. */
    public static function dateArchivagePrevue(array $requete, int $jours): ?string
    {
        if ($jours <= 0 || !empty($requete['archivee_le']) || !in_array($requete['statut'] ?? '', ['Acceptée', 'Rejetée'], true)) {
            return null;
        }
        $depart = max((string) ($requete['date_traitement'] ?? ''), (string) ($requete['restauree_le'] ?? ''));
        if ($depart === '') {
            $depart = substr((string) ($requete['updated_at'] ?? date('Y-m-d')), 0, 10);
        }
        return (new DateTimeImmutable($depart))->modify("+$jours days")->format('Y-m-d');
    }

    /** Sort une requête des archives ; son prochain archivage automatique part de la date de restauration. */
    public function restaurer(int $id, ?string $aujourdhui = null): void
    {
        $this->pdo->prepare('UPDATE requetes SET archivee_le = NULL, restauree_le = ? WHERE id = ?')
            ->execute([$aujourdhui ?? date('Y-m-d'), $id]);
    }

    /** Cherche aussi dans les archives : une requête archivée ne doit pas être recréée par un import. */
    public function findDuplicate(array $data): ?array
    {
        $st = $this->pdo->prepare(
            'SELECT * FROM requetes WHERE matricule = ? AND matiere = ? AND semestre = ?'
            . ' AND annee_academique = ? AND type_evaluation = ? ORDER BY id LIMIT 1'
        );
        $st->execute([
            $data['matricule'] ?? '', $data['matiere'] ?? '', $data['semestre'] ?? '',
            $data['annee_academique'] ?? '', $data['type_evaluation'] ?? '',
        ]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<string> */
    public function distinctValues(string $champ): array
    {
        if (!in_array($champ, self::COLONNES_DISTINCTES, true)) {
            throw new InvalidArgumentException("Champ non autorisé : $champ");
        }
        return $this->pdo->query("SELECT DISTINCT $champ FROM requetes WHERE $champ <> '' ORDER BY $champ")
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Ne garde que les colonnes de données autorisées, normalise les vides et applique date_traitement. */
    private function preparer(array $data): array
    {
        $autorises = array_diff(array_keys(Referentiel::CHAMPS), ['numero']);
        $data = array_intersect_key($data, array_flip($autorises));
        foreach (self::COLONNES_NULLABLES as $col) {
            if (array_key_exists($col, $data) && $data[$col] === '') {
                $data[$col] = null;
            }
        }
        return $data;
    }

    /**
     * Statut Acceptée/Rejetée : date_traitement = date déjà en base, sinon aujourd'hui, si elle est vide.
     * Statut En attente/En cours : pas de date de traitement.
     */
    private function remplirDateTraitement(array $data, ?array $actuel): array
    {
        if (in_array($data['statut'] ?? null, ['En attente', 'En cours'], true)) {
            $data['date_traitement'] = null;
            return $data;
        }
        if (in_array($data['statut'] ?? null, ['Acceptée', 'Rejetée'], true) && empty($data['date_traitement'])) {
            $data['date_traitement'] = $actuel['date_traitement'] ?? date('Y-m-d');
        }
        return $data;
    }
}
