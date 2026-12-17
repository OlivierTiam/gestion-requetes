<?php
function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// $page est une URL relative (sans « / » initial) : l'appli marche sous /gestion-requetes et à la racine.
function redirect(string $page): never
{
    header('Location: ' . $page);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $m = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $m;
}

const STATUT_BADGES = [
    'En attente' => 'secondary',
    'En cours' => 'primary',
    'Acceptée' => 'success',
    'Rejetée' => 'danger',
];

function statut_badge(?string $statut): string
{
    $classe = STATUT_BADGES[$statut ?? ''] ?? 'light';
    return '<span class="badge text-bg-' . $classe . '">' . e($statut) . '</span>';
}

/** Date SQL (Y-m-d) → d/m/Y ; chaîne vide si absente. */
function fmt_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '';
    }
    $d = DateTime::createFromFormat('Y-m-d', substr($date, 0, 10));
    return $d ? $d->format('d/m/Y') : $date;
}

/** Note décimale → « 12,50 » ; chaîne vide si absente. */
function fmt_note(null|string|float $note): string
{
    return ($note === null || $note === '') ? '' : number_format((float) $note, 2, ',', '');
}

/** Filtres de la liste des requêtes lus dans l'URL (partagés par requetes.php et export.php). */
function filtres_depuis_get(): array
{
    $filtres = [];
    foreach (['q', 'statut', 'filiere', 'niveau', 'semestre', 'annee_academique'] as $cle) {
        $v = $_GET[$cle] ?? '';
        $filtres[$cle] = is_string($v) ? trim($v) : '';
    }
    return $filtres;
}

/** Envoie un fichier temporaire en téléchargement puis le supprime. */
function envoyer_fichier(string $chemin, string $nom, string $contentType): never
{
    header('Content-Type: ' . $contentType);
    header('Content-Disposition: attachment; filename="' . $nom . '"');
    header('Content-Length: ' . filesize($chemin));
    header('Cache-Control: no-store');
    readfile($chemin);
    unlink($chemin);
    exit;
}

/** Message d'aide (français) si l'extension PHP « zip » manque (nécessaire pour les fichiers Excel), sinon null. */
function verifier_extension_zip(): ?string
{
    if (class_exists('ZipArchive')) {
        return null;
    }
    return "L'extension PHP « zip » n'est pas activée : les fichiers Excel (.xlsx) ne peuvent pas être lus ni créés. "
        . 'Laragon : Menu > PHP > Extensions > zip. '
        . 'WampServer : icône W > PHP > Extensions PHP > zip. '
        . 'XAMPP : Config Apache > PHP (php.ini), retirer le « ; » devant « extension=zip ». '
        . 'Puis redémarrez Apache. '
        . 'En attendant, vous pouvez utiliser le format CSV.';
}

/** Nombre → format français (« 66,7 ») ; $vide si absent. */
function fmt_nombre(null|int|float $n, int $decimales = 1, string $vide = '—'): string
{
    return $n === null ? $vide : number_format((float) $n, $decimales, ',', ' ');
}

/** « 2026-01 » → « janv. 2026 ». */
function fmt_mois(string $mois): string
{
    $noms = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    [$a, $m] = array_map('intval', explode('-', $mois) + [1 => 0]);
    return ($noms[$m - 1] ?? $mois) . ' ' . $a;
}

/** Filtres de la page Statistiques lus dans l'URL, période (du, au) comprise. */
function filtres_statistiques_depuis_get(): array
{
    $periode = Periode::depuis($_GET['du'] ?? null, $_GET['au'] ?? null);
    return array_intersect_key(filtres_depuis_get(), array_flip(Statistiques::FILTRES)) + $periode->parametres();
}

/** Granularité de l'évolution demandée dans l'URL (auto, jour, semaine ou mois). */
function granularite_depuis_get(): string
{
    $par = $_GET['par'] ?? 'auto';
    return is_string($par) && isset(Periode::GRANULARITES[$par]) ? $par : 'auto';
}

/** ['filiere' => 'Informatique'] → ['Filière : Informatique'] (filtres vides ignorés). */
function libelles_filtres_statistiques(array $filtres): array
{
    $noms = ['annee_academique' => 'Année académique', 'semestre' => 'Semestre', 'filiere' => 'Filière', 'niveau' => 'Niveau'];
    $libelles = [];
    foreach ($noms as $cle => $nom) {
        if (($filtres[$cle] ?? '') !== '') {
            $libelles[] = $nom . ' : ' . $filtres[$cle];
        }
    }
    return $libelles;
}

/** Gain de points : « +2,50 », « 0,00 », « -1,00 » ; « — » si absent. */
function fmt_gain(?float $gain): string
{
    if ($gain === null) {
        return '—';
    }
    return ($gain > 0 ? '+' : '') . number_format($gain, 2, ',', ' ');
}
