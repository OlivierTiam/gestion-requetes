<?php
const LOCK_FILE = __DIR__ . '/../storage/installed.lock';

/**
 * Installée si un compte existe en base. Le verrou n'est cru que si la base répond et contient un compte :
 * un verrou périmé (base absente, table absente, aucun compte) est supprimé pour que l'installation soit
 * de nouveau proposée. Si le serveur MySQL ne répond pas, le verrou existant est conservé.
 *
 * @param string|null   $verrou    chemin du verrou (LOCK_FILE par défaut)
 * @param callable|null $connexion fournit le PDO (db() par défaut) ; sert aux tests
 */
function est_installe(?string $verrou = null, ?callable $connexion = null): bool
{
    $verrou ??= LOCK_FILE;
    $connexion ??= 'db';
    $verrouPresent = is_file($verrou);
    try {
        $compte = (int) $connexion()->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn() > 0;
    } catch (PDOException $ex) {
        // code MySQL : errorInfo[1] pour une requête (getCode() y donne l'état SQL « 42S02 »), getCode() à la connexion
        $code = (int) ($ex->errorInfo[1] ?? $ex->getCode());
        $absent = in_array($code, [1049, 1146], true) || str_contains($ex->getMessage(), 'Unknown database');
        if ($verrouPresent && $absent) {
            @unlink($verrou);
            return false;
        }
        return $verrouPresent; // serveur injoignable : on garde le verrou, les pages afficheront l'erreur de connexion
    }
    if ($compte && !$verrouPresent) {
        @file_put_contents($verrou, date('c') . "\n");
    } elseif (!$compte && $verrouPresent) {
        @unlink($verrou);
    }
    return $compte;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): void
{
    if (current_user() === null) {
        redirect('login.php');
    }
    preparer_page();
}

/**
 * Avant chaque page de l'enseignant connecté : mise à jour de la structure de la base (une fois par session),
 * puis archivage automatique des requêtes traitées depuis plus de DELAI_ARCHIVAGE_JOURS jours.
 */
function preparer_page(): void
{
    if (($_SESSION['schema_a_jour'] ?? false) !== true) {
        mettre_a_jour_schema(db());
        $_SESSION['schema_a_jour'] = true;
    }
    $n = (new RequeteRepository(db()))->archiverAutomatiquement((int) DELAI_ARCHIVAGE_JOURS);
    if ($n > 0) {
        flash('info', ($n > 1 ? "$n requêtes acceptées ou rejetées ont été archivées" : '1 requête acceptée ou rejetée a été archivée')
            . ' automatiquement (traitées depuis ' . DELAI_ARCHIVAGE_JOURS . ' jours ou plus). Retrouvez-les dans le menu Archives.');
    }
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int) $user['id'], 'login' => $user['login'], 'nom' => $user['nom']];
}

function logout_user(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $envoye = $_POST['csrf'] ?? '';
    if (!is_string($envoye) || !hash_equals(csrf_token(), $envoye)) {
        http_response_code(403);
        exit('Requête refusée : jeton de sécurité invalide. Rechargez la page et réessayez.');
    }
}

/**
 * Change le mot de passe du compte $userId. Renvoie la liste des erreurs (vide si le changement est fait).
 */
function changer_mot_de_passe(PDO $pdo, int $userId, string $actuel, string $nouveau, string $confirmation): array
{
    $st = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = ?');
    $st->execute([$userId]);
    $hash = $st->fetchColumn();
    if ($hash === false || !password_verify($actuel, (string) $hash)) {
        return ['Le mot de passe actuel est incorrect.'];
    }
    if (mb_strlen($nouveau) < 8) {
        return ['Le nouveau mot de passe doit contenir au moins 8 caractères.'];
    }
    if ($nouveau !== $confirmation) {
        return ['Les deux nouveaux mots de passe ne sont pas identiques.'];
    }
    if ($nouveau === $actuel) {
        return ["Le nouveau mot de passe doit être différent de l'actuel."];
    }
    $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?')
        ->execute([password_hash($nouveau, PASSWORD_DEFAULT), $userId]);
    return [];
}
