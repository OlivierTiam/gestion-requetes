<?php
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/config.php';
date_default_timezone_set(APP_TIMEZONE);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/Referentiel.php';
require_once __DIR__ . '/RequeteRepository.php';
require_once __DIR__ . '/Periode.php';
require_once __DIR__ . '/FormulaireGoogle.php';
require_once __DIR__ . '/Statistiques.php';
require_once __DIR__ . '/Import/ImportException.php';
require_once __DIR__ . '/Import/FileReader.php';
require_once __DIR__ . '/Import/HeaderMapper.php';
require_once __DIR__ . '/Import/RowNormalizer.php';
require_once __DIR__ . '/Import/ImportService.php';
require_once __DIR__ . '/Export/Exporter.php';
require_once __DIR__ . '/Export/StatistiquesExporter.php';
