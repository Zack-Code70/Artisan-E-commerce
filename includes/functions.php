<?php
// artisan-ecommerce/includes/functions.php
require_once 'db.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Fonction pour sécuriser les données
function sanitize($data) {
    return htmlspecialchars(strip_tags(trim($data)));
}

// Fonction pour vérifier si un utilisateur est connecté
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Fonction pour vérifier si un utilisateur est admin
function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

// Vérifie si l'utilisateur est un artisan
function isArtisan() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'artisan';
}

// Vérifie si l'utilisateur est un client
function isClient() {
    return isLoggedIn() && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'client';
}

/**
 * Check if user has a specific role
 */
function hasRole($role) {
    if (!isLoggedIn()) return false;
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
}

/**
 * Redirect if doesn't have required role
 */
function requireRole($role) {
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit();
    }
    if (!hasRole($role)) {
        header('Location: /unauthorized.php');
        exit();
    }
}

//require login
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit();
    }
}

// Check if user account is active
function isAccountActive() {
    if (!isLoggedIn()) return false;
    
    global $db;
    $stmt = $db->prepare("SELECT status FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $status = $stmt->fetchColumn();
    
    return $status === 'active';
}

// Require active account
function requireActiveAccount() {
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit();
    }
    
    if (!isAccountActive()) {
        // Include the account status page which will handle the display
        require_once __DIR__ . '/../public/account_status.php';
        exit();
    }
}

// Update all require functions to include account status check
function requireAdmin() {
    requireLogin();
    requireActiveAccount();
    if (!isAdmin()) {
        header('Location: /unauthorized.php');
        exit();
    }
}

function requireArtisan() {
    requireLogin();
    requireActiveAccount();
    if (!isArtisan()) {
        header('Location: /unauthorized.php');
        exit();
    }
}

function requireClient() {
    requireLogin();
    requireActiveAccount();
    if (!isClient()) {
        header('Location: /unauthorized.php');
        exit();
    }
}

// Hachage des mots de passe
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}

// Vérification du mot de passe
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Protection contre les attaques CSRF
function generateCsrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Fonction pour récupérer les catégories
function getCategories() {
    global $db;
    $stmt = $db->query("SELECT * FROM categories ORDER BY nom");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fonction pour récupérer les produits populaires
function getPopularProducts($limit = 4) {
    global $db;
    
    $stmt = $db->prepare("
        SELECT p.*, a.nom_atelier 
        FROM produits p
        JOIN artisans a ON p.artisan_id = a.user_id
        ORDER BY p.created_at DESC
        LIMIT :limit
    ");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Add this function to your functions.php file:
function convertToWebFormat($filePath) {
    $image = null;
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    
    try {
        switch ($extension) {
            case 'jpg':
            case 'jpeg':
                $image = imagecreatefromjpeg($filePath);
                break;
            case 'png':
                $image = imagecreatefrompng($filePath);
                break;
            case 'gif':
                $image = imagecreatefromgif($filePath);
                break;
            case 'webp':
                $image = imagecreatefromwebp($filePath);
                break;
            case 'bmp':
                $image = imagecreatefrombmp($filePath);
                break;
            default:
                return false;
        }
        
        if ($image !== false) {
            $newPath = preg_replace('/\.[^.]+$/', '.webp', $filePath);
            $success = imagewebp($image, $newPath, 80);
            imagedestroy($image);
            
            if ($success && file_exists($newPath)) {
                unlink($filePath);
                return true;
            }
        }
    } catch (Exception $e) {
        error_log("Image conversion error: " . $e->getMessage());
    }
    return false;
}

/**
 * Crée un slug à partir d'une chaîne
 */
function createSlug($string) {
    $slug = strtolower(trim($string));
    $slug = preg_replace('/[^a-z0-9-]/', '-', $slug);
    $slug = preg_replace('/-+/', '-', $slug);
    return $slug;
}

/**
 * Redirige vers une page avec un message flash
 */
function redirectWithMessage($url, $type, $message) {
    $_SESSION[$type] = $message;
    header("Location: $url");
    exit;
}

/**
 * Formate une date en français
 */
function formatFrenchDate($dateString) {
    setlocale(LC_TIME, 'fr_FR.utf8');
    return strftime('%d %B %Y', strtotime($dateString));
}

// Upload une image avec vérification
function uploadImage($file, $targetDir = 'uploads') {
    $result = ['success' => false];
    
    if (!isset($file['error']) || is_array($file['error'])) {
        $result['error'] = "Paramètres de fichier invalides";
        return $result;
    }
    
    // Check upload errors
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            $result['error'] = "Aucun fichier n'a été téléchargé";
            return $result;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            $result['error'] = "Le fichier dépasse la taille maximale autorisée";
            return $result;
        default:
            $result['error'] = "Erreur inconnue lors du téléchargement";
            return $result;
    }
    
    // Check file size
    $maxFileSize = 5 * 1024 * 1024; // 5MB
    if ($file['size'] > $maxFileSize) {
        $result['error'] = "Le fichier est trop volumineux (max 5MB)";
        return $result;
    }
    
    // Allowed types with their extensions
    $allowedTypes = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/pjpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'image/gif' => ['gif'],
        'image/svg+xml' => ['svg']
    ];
    
    // Get MIME type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $fileType = $finfo->file($file['tmp_name']);
    
    // Check if MIME type is allowed
    if (!array_key_exists($fileType, $allowedTypes)) {
        $result['error'] = "Type de fichier non autorisé. Formats acceptés: JPG, PNG, WEBP, GIF, SVG";
        return $result;
    }
    
    // Get file extension
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    // Check if extension is allowed for this MIME type
    if (!in_array($extension, $allowedTypes[$fileType])) {
        $result['error'] = "Extension .$extension non autorisée pour ce type de fichier ($fileType)";
        return $result;
    }
    
    // Prepare target directory
    $targetPath = __DIR__ . "/../../images/$targetDir";
    if (!file_exists($targetPath)) {
        if (!mkdir($targetPath, 0755, true)) {
            $result['error'] = "Impossible de créer le répertoire de destination: $targetPath";
            return $result;
        }
        // Set proper permissions for the created directory
        chmod($targetPath, 0755);
    }
    
    if (!is_writable($targetPath)) {
        $result['error'] = "Le répertoire de destination n'est pas accessible en écriture";
        return $result;
    }
    
    // Generate unique filename
    $filename = uniqid() . '.' . $extension;
    $destination = "$targetPath/$filename";
    
    // Move uploaded file
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        // Verify it's a valid image
        if (@getimagesize($destination)) {
            $result['success'] = true;
            $result['filename'] = $filename;
            $result['filepath'] = $destination;
            $result['mime_type'] = $fileType;
        } else {
            unlink($destination);
            $result['error'] = "Le fichier téléchargé n'est pas une image valide";
        }
    } else {
        $result['error'] = "Erreur lors de l'enregistrement du fichier";
    }
    
    return $result;
}
/*function uploadImage($file, $targetDir = 'uploads') {
    $result = ['success' => false];
    
    if (!isset($file['error']) || is_array($file['error'])) {
        $result['error'] = "Paramètres de fichier invalides";
        return $result;
    }
    
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_NO_FILE:
            $result['error'] = "Aucun fichier n'a été téléchargé";
            return $result;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            $result['error'] = "Le fichier dépasse la taille maximale autorisée";
            return $result;
        default:
            $result['error'] = "Erreur inconnue lors du téléchargement";
            return $result;
    }
    
    $maxFileSize = 5 * 1024 * 1024;
    if ($file['size'] > $maxFileSize) {
        $result['error'] = "Le fichier est trop volumineux (max 5MB)";
        return $result;
    }
    
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg'
    ];
    
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $fileType = $finfo->file($file['tmp_name']);
    
    if (!array_key_exists($fileType, $allowedTypes)) {
        $result['error'] = "Type de fichier non autorisé. Formats acceptés: JPG, PNG, WEBP, GIF, SVG";
        return $result;
    }
    
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedTypes)) {
        $result['error'] = "Extension de fichier non autorisée";
        return $result;
    }
    
    $targetPath = __DIR__ . "/../../images/$targetDir";
    if (!file_exists($targetPath)) {
        if (!mkdir($targetPath, 0755, true)) {
            $result['error'] = "Impossible de créer le répertoire de destination";
            return $result;
        }
    }
    
    if (!is_writable($targetPath)) {
        $result['error'] = "Le répertoire de destination n'est pas accessible en écriture";
        return $result;
    }
    
    $filename = uniqid() . '.' . $allowedTypes[$fileType];
    $destination = "$targetPath/$filename";
    
    if (move_uploaded_file($file['tmp_name'], $destination)) {
        if (@getimagesize($destination)) {
            $result['success'] = true;
            $result['filename'] = $filename;
            $result['filepath'] = $destination;
            $result['mime_type'] = $fileType;
        } else {
            unlink($destination);
            $result['error'] = "Le fichier téléchargé n'est pas une image valide";
        }
    } else {
        $result['error'] = "Erreur lors de l'enregistrement du fichier";
    }
    
    return $result;
}*/
// Add these functions to your functions.php file

/**
 * Get product details including artisan and category info
 */
function getProductDetails($productId) {
    global $db;
    $stmt = $db->prepare("
        SELECT p.*, c.nom as categorie_nom, a.nom_atelier as artisan_nom
        FROM produits p
        JOIN categories c ON p.categorie_id = c.id
        JOIN artisans a ON p.artisan_id = a.user_id
        WHERE p.id = ?
    ");
    $stmt->execute([$productId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Get product images
 */
function getProductImages($productId) {
    global $db;
    $stmt = $db->prepare("SELECT * FROM produit_images WHERE produit_id = ? ORDER BY id");
    $stmt->execute([$productId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Delete product and related data
 */
function deleteProduct($productId) {
    global $db;
    
    try {
        $db->beginTransaction();
        
        // Get all images to delete
        $images = [];
        
        // Get main image
        $stmt = $db->prepare("SELECT image_principale FROM produits WHERE id = ?");
        $stmt->execute([$productId]);
        $mainImage = $stmt->fetchColumn();
        if ($mainImage) {
            $images[] = "../../../images/products/" . $mainImage;
        }
        
        // Get additional images
        $stmt = $db->prepare("SELECT image_path FROM produit_images WHERE produit_id = ?");
        $stmt->execute([$productId]);
        $additionalImages = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
        foreach ($additionalImages as $image) {
            $images[] = "../../../images/products/" . $image;
        }
        
        // Delete from database
        $db->prepare("DELETE FROM produit_images WHERE produit_id = ?")->execute([$productId]);
        $db->prepare("DELETE FROM avis WHERE produit_id = ?")->execute([$productId]);
        $db->prepare("DELETE FROM produits WHERE id = ?")->execute([$productId]);
        
        $db->commit();
        
        // Delete physical files
        foreach ($images as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
        
        return true;
    } catch (Exception $e) {
        $db->rollBack();
        return false;
    }
}
function getArtisans() {
    global $db;
    
    try {
        $stmt = $db->prepare("
            SELECT u.id as user_id, u.username, a.nom_atelier 
            FROM users u
            JOIN artisans a ON u.id = a.user_id
            WHERE u.role = 'artisan'
            ORDER BY a.nom_atelier ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error fetching artisans: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all products with optional search, category, and sort
 *
 * @param string $search   Search term for product name or artisan
 * @param int    $category Category ID (0 for all)
 * @param string $sort     Sorting option: '', 'price_asc', 'price_desc', 'popular'
 * @return array           List of products
 */
function getAllProducts($search = '', $category = 0, $sort = '') {
    global $db;
    $whereClauses = ["p.stock > 0"];
    $params = [];
    // Add search filter if provided, using unique parameter names
    if (!empty($search)) {
        $whereClauses[] = "(p.nom LIKE :search1 OR a.nom_atelier LIKE :search2)";
        $params[':search1'] = "%$search%";
        $params[':search2'] = "%$search%";
    }
    // Add category filter if provided and valid (must be positive integer)
    $catInt = intval($category);
    if ($catInt > 0) {
        $whereClauses[] = "p.categorie_id = :category";
        $params[':category'] = $catInt;
    }
    $where = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
    // Sorting
    $order = 'p.created_at DESC';
    if ($sort === 'price_asc') $order = 'p.prix ASC';
    if ($sort === 'price_desc') $order = 'p.prix DESC';
    if ($sort === 'popular') $order = '(SELECT COUNT(*) FROM avis WHERE produit_id = p.id) DESC';
    // Build SQL
    $sql = "
        SELECT p.*, a.nom_atelier, c.nom as categorie_nom,
               (SELECT AVG(note) FROM avis WHERE produit_id = p.id) as avg_rating,
               (SELECT COUNT(*) FROM avis WHERE produit_id = p.id) as review_count
        FROM produits p
        JOIN artisans a ON p.artisan_id = a.user_id
        LEFT JOIN categories c ON p.categorie_id = c.id
        $where
        ORDER BY $order
    ";
    // Debugging: log SQL and params
    error_log('SQL: ' . $sql);
    error_log('PARAMS: ' . print_r($params, true));
    // Filter params to only those present in the SQL
    $filteredParams = [];
    foreach ($params as $key => $value) {
        if (strpos($sql, $key) !== false) {
            $filteredParams[$key] = $value;
        }
    }
    $stmt = $db->prepare($sql);
    $stmt->execute($filteredParams);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Save the user's cart to the database (persistent cart)
 */
function saveUserCart($userId, $cart) {
    global $db;
    try {
        $cartData = json_encode($cart);
        $stmt = $db->prepare("REPLACE INTO user_carts (user_id, cart_data) VALUES (?, ?)");
        $stmt->execute([$userId, $cartData]);
    } catch (PDOException $e) {
        // If the table doesn't exist, log the error but don't crash
        error_log("Erreur lors de la sauvegarde du panier: " . $e->getMessage());
        // You could create the table here if needed
        // createUserCartsTable();
    }
}

/**
 * Load the user's cart from the database
 */
function loadUserCart($userId) {
    global $db;
    try {
        $stmt = $db->prepare("SELECT cart_data FROM user_carts WHERE user_id = ?");
        $stmt->execute([$userId]);
        $cartData = $stmt->fetchColumn();
        return $cartData ? json_decode($cartData, true) : [];
    } catch (PDOException $e) {
        // If the table doesn't exist, return empty cart
        error_log("Erreur lors du chargement du panier: " . $e->getMessage());
        return [];
    }
}

/**
 * Returns the display-image.php path for a product image, with fallback
 */
function getProductImage($filename) {
    if (!$filename) return 'display-image.php?type=products&file=default-product.png';
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','webp','gif'];
    if (!in_array($ext, $allowed)) return 'display-image.php?type=products&file=default-product.png';
    $imgPath = __DIR__ . '/../images/uploads/' . $filename;
    if (file_exists($imgPath)) {
        return 'display-image.php?type=products&file=' . urlencode($filename);
    } else {
        return 'display-image.php?type=products&file=default-product.png';
    }
}

/**
 * Returns the display-image.php path for an avatar image, with fallback
 */
function getAvatarImage($filename) {
    if (!$filename) return 'display-image.php?type=avatars&file=default-avatar.png';
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','webp','gif'];
    if (!in_array($ext, $allowed)) return 'display-image.php?type=avatars&file=default-avatar.png';
    $imgPath = __DIR__ . '/../images/uploads/' . $filename;
    if (file_exists($imgPath)) {
        return 'display-image.php?type=avatars&file=' . urlencode($filename);
    } else {
        return 'display-image.php?type=avatars&file=default-avatar.png';
    }
}

function generateUniqueSlug($db, $baseSlug, $table = 'categories', $excludeId = null) {
    $slug = $baseSlug;
    $i = 1;
    do {
        $query = "SELECT COUNT(*) FROM $table WHERE slug = :slug";
        $params = [':slug' => $slug];
        if ($excludeId) {
            $query .= " AND id != :id";
            $params[':id'] = $excludeId;
        }
        $stmt = $db->prepare($query);
        $stmt->execute($params);
        $exists = $stmt->fetchColumn() > 0;
        if ($exists) {
            $slug = $baseSlug . '-' . $i;
            $i++;
        }
    } while ($exists);
    return $slug;
}

function slugify($text) {
    $text = strtolower($text);
    $text = preg_replace('/[^\p{L}\p{Nd}]+/u', '-', $text);
    $text = trim($text, '-');
    return $text;
}
?>