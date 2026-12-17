<?php
/**
 * Statistiques sur les requêtes (archivées comprises), éventuellement filtrées (année, semestre, filière, niveau)
 * et limitées à une période de dépôt (clés du / au de $filtres, voir Periode).
 * Taux d'acceptation = acceptées / (acceptées + rejetées), en %, arrondi à 0,1 ; null si aucune requête décidée.
 */
final class Statistiques
{
    public const FILTRES = ['annee_academique', 'semestre', 'filiere', 'niveau'];
    public const DIMENSIONS = ['matiere', 'motif', 'filiere', 'niveau', 'type_evaluation'];
    private const OUVERTS = "('En attente','En cours')";

    private string $where;
    private array $params;
    private string $aujourdhui;
    private Periode $periode;

    /**
     * @param int         $seuilRetard nombre de jours au-delà duquel une requête non traitée est « en retard »
     * @param string|null $aujourdhui  date du jour (Y-m-d) ; aujourd'hui par défaut, fixée dans les tests
     */
    public function __construct(
        private PDO $pdo,
        array $filtres = [],
        private int $seuilRetard = 15,
        ?string $aujourdhui = null
    ) {
        $this->aujourdhui = $aujourdhui ?? date('Y-m-d');
        $conds = [];
        $this->params = [];
        foreach (self::FILTRES as $col) {
            $v = trim((string) ($filtres[$col] ?? ''));
            if ($v !== '') {
                $conds[] = "$col = :$col";
                $this->params[$col] = $v;
            }
        }
        $this->periode = Periode::depuis($filtres['du'] ?? null, $filtres['au'] ?? null);
        if ($this->periode->du !== null) {
            $conds[] = 'date_depot >= :du';
            $this->params['du'] = $this->periode->du;
        }
        if ($this->periode->au !== null) {
            $conds[] = 'date_depot <= :au';
            $this->params['au'] = $this->periode->au;
        }
        $this->where = $conds === [] ? '1 = 1' : implode(' AND ', $conds);
    }

    public function periode(): Periode
    {
        return $this->periode;
    }

    public function seuilRetard(): int
    {
        return $this->seuilRetard;
    }

    /**
     * @return array{total:int, par_statut:array<string,int>, taux_acceptation:?float, gain_moyen:?float,
     *               passes_moyenne:int, delai_moyen:?float, en_retard:int}
     */
    public function resume(): array
    {
        $parStatut = array_fill_keys(Referentiel::STATUTS, 0);
        foreach ($this->lignes("SELECT statut, COUNT(*) AS n FROM requetes WHERE {$this->where} GROUP BY statut") as $r) {
            $parStatut[$r['statut']] = (int) $r['n'];
        }
        $acceptees = $parStatut['Acceptée'];
        $decidees = $acceptees + $parStatut['Rejetée'];

        $notes = $this->lignes(
            "SELECT AVG(note_finale - note_initiale) AS gain,
                    SUM(note_initiale < 10 AND note_finale >= 10) AS passes
             FROM requetes WHERE {$this->where} AND statut = 'Acceptée'
               AND note_initiale IS NOT NULL AND note_finale IS NOT NULL"
        )[0];
        $delai = $this->lignes(
            "SELECT AVG(DATEDIFF(date_traitement, date_depot)) AS d FROM requetes
             WHERE {$this->where} AND statut IN ('Acceptée','Rejetée') AND date_traitement IS NOT NULL"
        )[0]['d'];
        $enRetard = $this->lignes(
            "SELECT COUNT(*) AS n FROM requetes WHERE {$this->where} AND statut IN " . self::OUVERTS
            . ' AND DATEDIFF(:aujourdhui, date_depot) > :seuil',
            ['aujourdhui' => $this->aujourdhui, 'seuil' => $this->seuilRetard]
        )[0]['n'];

        return [
            'total' => array_sum($parStatut),
            'par_statut' => $parStatut,
            'taux_acceptation' => $decidees > 0 ? round($acceptees * 100 / $decidees, 1) : null,
            'gain_moyen' => $notes['gain'] === null ? null : round((float) $notes['gain'], 2),
            'passes_moyenne' => (int) $notes['passes'],
            'delai_moyen' => $delai === null ? null : round((float) $delai, 1),
            'en_retard' => (int) $enRetard,
        ];
    }

    /**
     * Répartition selon une colonne, triée par nombre de requêtes décroissant.
     *
     * @return list<array{valeur:string, total:int, acceptees:int, rejetees:int, ouvertes:int, taux:?float, gain_moyen:?float}>
     */
    public function parDimension(string $colonne): array
    {
        if (!in_array($colonne, self::DIMENSIONS, true)) {
            throw new InvalidArgumentException("Dimension non autorisée : $colonne");
        }
        $rows = $this->lignes(
            "SELECT $colonne AS valeur, COUNT(*) AS total,
                    SUM(statut = 'Acceptée') AS acceptees,
                    SUM(statut = 'Rejetée') AS rejetees,
                    SUM(statut IN " . self::OUVERTS . ") AS ouvertes,
                    AVG(CASE WHEN statut = 'Acceptée' THEN note_finale - note_initiale END) AS gain
             FROM requetes WHERE {$this->where}
             GROUP BY $colonne ORDER BY total DESC, valeur"
        );
        return array_map(function (array $r): array {
            $acc = (int) $r['acceptees'];
            $dec = $acc + (int) $r['rejetees'];
            return [
                'valeur' => (string) $r['valeur'],
                'total' => (int) $r['total'],
                'acceptees' => $acc,
                'rejetees' => (int) $r['rejetees'],
                'ouvertes' => (int) $r['ouvertes'],
                'taux' => $dec > 0 ? round($acc * 100 / $dec, 1) : null,
                'gain_moyen' => $r['gain'] === null ? null : round((float) $r['gain'], 2),
            ];
        }, $rows);
    }

    /**
     * Nombre de requêtes déposées par jour, semaine ou mois, sur des colonnes continues (0 si aucun dépôt) :
     * de la période choisie, ou du premier au dernier dépôt quand une borne manque.
     *
     * @param string $par auto, jour, semaine ou mois (voir Periode::granularite)
     * @return array{par: string, ajustee: bool, colonnes: list<array{cle: string, libelle: string, court: string, total: int}>}
     */
    public function evolution(string $par = 'auto'): array
    {
        $bornes = $this->lignes("SELECT MIN(date_depot) AS debut, MAX(date_depot) AS fin FROM requetes WHERE {$this->where}")[0];
        $debut = $this->periode->du ?? $bornes['debut'];
        $fin = $this->periode->au ?? $bornes['fin'];
        if ($debut === null || $fin === null) {
            return ['par' => $par === 'auto' ? 'mois' : $par, 'ajustee' => false, 'colonnes' => []];
        }
        [$par, $ajustee] = Periode::granularite($par, $debut, $fin);
        $cle = match ($par) {
            'jour' => "DATE_FORMAT(date_depot, '%Y-%m-%d')",
            'semaine' => "DATE_FORMAT(DATE_SUB(date_depot, INTERVAL WEEKDAY(date_depot) DAY), '%Y-%m-%d')",
            default => "DATE_FORMAT(date_depot, '%Y-%m')",
        };
        $totaux = [];
        foreach ($this->lignes("SELECT $cle AS cle, COUNT(*) AS total FROM requetes WHERE {$this->where} GROUP BY cle") as $r) {
            $totaux[$r['cle']] = (int) $r['total'];
        }
        $colonnes = array_map(fn(array $c) => $c + ['total' => $totaux[$c['cle']] ?? 0], Periode::colonnes($par, $debut, $fin));
        return ['par' => $par, 'ajustee' => $ajustee, 'colonnes' => $colonnes];
    }

    /** Requêtes non traitées déposées depuis plus de seuilRetard jours, les plus anciennes d'abord. */
    public function enRetard(): array
    {
        $rows = $this->lignes(
            "SELECT id, numero, date_depot, matricule, nom, prenom, matiere, statut,
                    DATEDIFF(:aujourdhui, date_depot) AS jours
             FROM requetes WHERE {$this->where} AND statut IN " . self::OUVERTS . '
               AND DATEDIFF(:aujourdhui2, date_depot) > :seuil
             ORDER BY date_depot, id',
            ['aujourdhui' => $this->aujourdhui, 'aujourdhui2' => $this->aujourdhui, 'seuil' => $this->seuilRetard]
        );
        return array_map(fn(array $r) => ['id' => (int) $r['id'], 'jours' => (int) $r['jours']] + $r, $rows);
    }

    private function lignes(string $sql, array $extra = []): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($this->params + $extra);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
