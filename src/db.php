<?php
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $base = getenv('DB_NAME') ?: DB_NAME;
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . $base . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

/**
 * Met à jour une base installée avec une version précédente (colonnes ajoutées depuis). Sans effet si elle est
 * déjà à jour : peut être appelée à chaque session. Renvoie true si la structure a été modifiée.
 */
function mettre_a_jour_schema(PDO $pdo): bool
{
    $colonnes = $pdo->query('SHOW COLUMNS FROM requetes')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('archivee_le', $colonnes, true)) {
        return false;
    }
    $pdo->exec('ALTER TABLE requetes
        ADD COLUMN archivee_le DATE NULL AFTER date_traitement,
        ADD COLUMN restauree_le DATE NULL AFTER archivee_le,
        ADD INDEX idx_archivee (archivee_le)');
    return true;
}
