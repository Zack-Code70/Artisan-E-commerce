<?php
// SOLUTION DEFINITIVE POUR WINDOWS/XAMPP
define('APP_ROOT', str_replace('\\', '/', dirname(__DIR__)));

// Vérification de l'existence des fichiers
$db_file = APP_ROOT . '/includes/db.php';
if (!file_exists($db_file)) {
    die("ERREUR: Fichier db.php introuvable à l'emplacement: " . $db_file);
}

require_once $db_file;
require_once APP_ROOT . '/includes/functions.php';
require_once APP_ROOT . '/includes/auth.php';