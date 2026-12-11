<?php
const LOCK_FILE = __DIR__ . '/../storage/installed.lock';

/** Installée si le verrou existe ou si un compte existe ; recrée le verrou manquant quand un compte existe. */
function est_installe(): bool
{
    if (is_file(LOCK_FILE)) {
        return true;
    }
    try {
        $compte = (int) db()->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn() > 0;
    } catch (PDOException) {
        return false; // base ou table absente : pas encore installé
    }
    if ($compte) {
        @file_put_contents(LOCK_FILE, date('c') . "\n");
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
