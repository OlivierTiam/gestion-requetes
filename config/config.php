<?php
// Réglages propres à ce poste (optionnel, ignoré par git) : copiez-y seulement les constantes à changer,
// par exemple define('DB_PORT', 3307);
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

$defauts = [
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => 3306,
    'DB_NAME' => 'gestion_requetes',
    'DB_USER' => 'root',
    'DB_PASS' => '',
    'APP_NAME' => 'Gestion des requêtes',
    'APP_TIMEZONE' => 'Europe/Paris',
];
foreach ($defauts as $nom => $valeur) {
    if (!defined($nom)) {
        define($nom, $valeur);
    }
}
unset($defauts, $nom, $valeur);
