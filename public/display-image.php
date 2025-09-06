<?php
// Remove debug information for production
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

// Accepted extensions and MIME types
$accepted = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'webp' => 'image/webp',
    'gif'  => 'image/gif'
];

$type = $_GET['type'] ?? 'products'; // e.g., 'products', 'avatars', 'categories'
$file = $_GET['file'] ?? '';

// Define base directories - matching uploadImage() function
$baseDirs = [
    'products' => realpath(__DIR__ . '/../images/uploads'), // uploadImage() saves here when targetDir='uploads'
    'categories' => realpath(__DIR__ . '/../images/categories'), // uploadImage() saves here when targetDir='categories'
    'avatars' => realpath(__DIR__ . '/../images/uploads'), // uploadImage() saves avatars here too
];

$baseDir = $baseDirs[$type] ?? $baseDirs['products'];

// Fallbacks
$fallbacks = [
    'products' => realpath(__DIR__ . '/../assets/images/default-product.png'),
    'categories' => realpath(__DIR__ . '/../assets/images/default-product.png'),
    'avatars' => realpath(__DIR__ . '/../assets/images/default-avatar.png'),
];
$fallback = $fallbacks[$type] ?? $fallbacks['products'];

// Security: Only allow filenames (no directory traversal)
if (!$file || !preg_match('/^[a-zA-Z0-9._-]+$/', $file)) {
    header('Content-Type: image/png');
    readfile($fallback);
    exit;
}

$imagePath = $baseDir . '/' . $file;
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

if (file_exists($imagePath) && isset($accepted[$ext])) {
    header('Content-Type: ' . $accepted[$ext]);
    header('Cache-Control: public, max-age=31536000'); // Cache for 1 year
    header('Expires: ' . gmdate('D, d M Y H:i:s \G\M\T', time() + 31536000));
    readfile($imagePath);
} else {
    header('Content-Type: image/png');
    readfile($fallback);
}
exit; 