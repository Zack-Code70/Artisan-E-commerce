<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireActiveAccount();

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is admin
requireAdmin();

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $userId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    // Verify CSRF token
    if (!verifyCsrfToken($csrfToken)) {
        $_SESSION['flash_message'] = "Erreur de sécurité. Veuillez réessayer.";
        $_SESSION['flash_error'] = true;
        header("Location: gestion_utilisateurs.php");
        exit;
    }
    
    switch ($_POST['action']) {
        case 'activate':
            // Get user current status
            $stmt = $db->prepare("SELECT status FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentStatus = $stmt->fetchColumn();
            
            if ($currentStatus !== 'active') {
                $stmt = $db->prepare("UPDATE users SET status = 'active' WHERE id = ?");
                $stmt->execute([$userId]);
                $_SESSION['flash_message'] = "Utilisateur activé avec succès";
            }
            break;
            
        case 'suspend':
            // Get user current status
            $stmt = $db->prepare("SELECT status FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentStatus = $stmt->fetchColumn();
            
            if ($currentStatus !== 'suspended') {
                $stmt = $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ?");
                $stmt->execute([$userId]);
                $_SESSION['flash_message'] = "Utilisateur suspendu avec succès";
            }
            break;
            
        case 'ban':
            // Get user current status
            $stmt = $db->prepare("SELECT status FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentStatus = $stmt->fetchColumn();
            
            if ($currentStatus !== 'banned') {
                $stmt = $db->prepare("UPDATE users SET status = 'banned' WHERE id = ?");
                $stmt->execute([$userId]);
                $_SESSION['flash_message'] = "Utilisateur banni avec succès";
            }
            break;
            
        case 'make_artisan':
            // Get user current role
            $stmt = $db->prepare("SELECT role FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentRole = $stmt->fetchColumn();
            
            if ($currentRole !== 'artisan') {
                $db->beginTransaction();
                try {
                    // Update user role
                    $stmt = $db->prepare("UPDATE users SET role = 'artisan' WHERE id = ?");
                    $stmt->execute([$userId]);
                    
                    // Check if artisan record already exists
                    $checkStmt = $db->prepare("SELECT COUNT(*) FROM artisans WHERE user_id = ?");
                    $checkStmt->execute([$userId]);
                    
                    if ($checkStmt->fetchColumn() == 0) {
                        // Create basic artisan record
                        $stmt = $db->prepare("INSERT INTO artisans (user_id, nom_atelier) VALUES (?, ?)");
                        $stmt->execute([$userId, "Nouvel Atelier"]);
                    }
                    
                    $db->commit();
                    $_SESSION['flash_message'] = "Utilisateur promu artisan avec succès";
                } catch (Exception $e) {
                    $db->rollBack();
                    $_SESSION['flash_message'] = "Erreur lors de la promotion en artisan: " . $e->getMessage();
                    $_SESSION['flash_error'] = true;
                }
            }
            break;
            
        case 'make_client':
            // Get user current role
            $stmt = $db->prepare("SELECT role FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $currentRole = $stmt->fetchColumn();
            
            if ($currentRole !== 'client') {
                $stmt = $db->prepare("UPDATE users SET role = 'client' WHERE id = ?");
                $stmt->execute([$userId]);
                
                // Remove artisan record if exists
                $stmt = $db->prepare("DELETE FROM artisans WHERE user_id = ?");
                $stmt->execute([$userId]);
                
                $_SESSION['flash_message'] = "Utilisateur défini comme client avec succès";
            }
            break;
            
        case 'delete':
            // Soft delete - set status to deleted
            $stmt = $db->prepare("UPDATE users SET status = 'deleted' WHERE id = ?");
            $stmt->execute([$userId]);
            $_SESSION['flash_message'] = "Utilisateur supprimé avec succès";
            break;
            
        case 'hard_delete':
            // Hard delete - remove from database
            $db->beginTransaction();
            try {
                // First delete from artisans table if exists
                $stmt = $db->prepare("DELETE FROM artisans WHERE user_id = ?");
                $stmt->execute([$userId]);
                
                // Then delete from users table
                $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                
                $db->commit();
                $_SESSION['flash_message'] = "Utilisateur supprimé définitivement avec succès";
            } catch (Exception $e) {
                $db->rollBack();
                $_SESSION['flash_message'] = "Erreur lors de la suppression: " . $e->getMessage();
                $_SESSION['flash_error'] = true;
            }
            break;
            
        case 'update_user':
            // Handle user update
            $nom = sanitize($_POST['nom']);
            $prenom = sanitize($_POST['prenom']);
            $email = sanitize($_POST['email']);
            $role = sanitize($_POST['role']);
            $status = sanitize($_POST['status']);
            $password = !empty($_POST['password']) ? password_hash($_POST['password'], PASSWORD_DEFAULT) : null;
            
            $db->beginTransaction();
            try {
                // Update basic user info
                if ($password) {
                    $stmt = $db->prepare("UPDATE users SET nom = ?, prenom = ?, email = ?, role = ?, status = ?, password = ? WHERE id = ?");
                    $stmt->execute([$nom, $prenom, $email, $role, $status, $password, $userId]);
                } else {
                    $stmt = $db->prepare("UPDATE users SET nom = ?, prenom = ?, email = ?, role = ?, status = ? WHERE id = ?");
                    $stmt->execute([$nom, $prenom, $email, $role, $status, $userId]);
                }
                
                // Handle artisan specific fields if role is artisan
                if ($role === 'artisan') {
                    $nomAtelier = sanitize($_POST['nom_atelier'] ?? '');
                    $description = sanitize($_POST['description'] ?? '');
                    $specialite = sanitize($_POST['specialite'] ?? '');
                    $localisation = sanitize($_POST['localisation'] ?? '');
                    $socialFacebook = sanitize($_POST['social_facebook'] ?? '');
                    $socialInstagram = sanitize($_POST['social_instagram'] ?? '');
                    
                    // Check if artisan record exists
                    $checkStmt = $db->prepare("SELECT COUNT(*) FROM artisans WHERE user_id = ?");
                    $checkStmt->execute([$userId]);
                    
                    if ($checkStmt->fetchColumn() > 0) {
                        // Update existing artisan
                        $stmt = $db->prepare("UPDATE artisans SET nom_atelier = ?, description = ?, specialite = ?, localisation = ?, social_facebook = ?, social_instagram = ? WHERE user_id = ?");
                        $stmt->execute([$nomAtelier, $description, $specialite, $localisation, $socialFacebook, $socialInstagram, $userId]);
                    } else {
                        // Create new artisan record
                        $stmt = $db->prepare("INSERT INTO artisans (user_id, nom_atelier, description, specialite, localisation, social_facebook, social_instagram) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$userId, $nomAtelier, $description, $specialite, $localisation, $socialFacebook, $socialInstagram]);
                    }
                }
                
                $db->commit();
                $_SESSION['flash_message'] = "Utilisateur mis à jour avec succès";
            } catch (Exception $e) {
                $db->rollBack();
                $_SESSION['flash_message'] = "Erreur lors de la mise à jour: " . $e->getMessage();
                $_SESSION['flash_error'] = true;
            }
            break;
            
        case 'update_avatar':
            // Handle avatar upload
            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                
                // Generate unique filename
                $fileExt = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
                $fileName = 'avatar_' . $userId . '_' . time() . '.' . $fileExt;
                $uploadPath = $uploadDir . $fileName;
                
                // Check if image file
                $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                if (in_array($_FILES['avatar']['type'], $allowedTypes)) {
                    if (move_uploaded_file($_FILES['avatar']['tmp_name'], $uploadPath)) {
                        // Update database with relative path
                        $relativePath = 'uploads/avatars/' . $fileName;
                        $stmt = $db->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                        $stmt->execute([$relativePath, $userId]);
                        
                        $_SESSION['flash_message'] = "Avatar mis à jour avec succès";
                    } else {
                        $_SESSION['flash_message'] = "Erreur lors du téléchargement de l'avatar";
                        $_SESSION['flash_error'] = true;
                    }
                } else {
                    $_SESSION['flash_message'] = "Type de fichier non autorisé. Seuls JPEG, PNG et GIF sont acceptés.";
                    $_SESSION['flash_error'] = true;
                }
            }
            break;
            
        case 'add_user':
            // Validate required fields
            $requiredFields = ['nom', 'prenom', 'email', 'username', 'password', 'role', 'status'];
            foreach ($requiredFields as $field) {
                if (empty($_POST[$field])) {
                    $_SESSION['flash_message'] = "Le champ $field est requis";
                    $_SESSION['flash_error'] = true;
                    header("Location: gestion_utilisateurs.php");
                    exit;
                }
            }

            // Check if passwords match
            if ($_POST['password'] !== $_POST['password_confirm']) {
                $_SESSION['flash_message'] = "Les mots de passe ne correspondent pas";
                $_SESSION['flash_error'] = true;
                header("Location: gestion_utilisateurs.php");
                exit;
            }

            // Check if username or email already exists
            $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$_POST['username'], $_POST['email']]);
            if ($stmt->fetchColumn() > 0) {
                $_SESSION['flash_message'] = "Un utilisateur avec ce nom d'utilisateur ou email existe déjà";
                $_SESSION['flash_error'] = true;
                header("Location: gestion_utilisateurs.php");
                exit;
            }

            $db->beginTransaction();
            try {
                // Insert user
                $stmt = $db->prepare("INSERT INTO users (
                    username, email, password, role, status, nom, prenom, 
                    adresse, code_postal, ville, telephone
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stmt->execute([
                    sanitize($_POST['username']),
                    sanitize($_POST['email']),
                    password_hash($_POST['password'], PASSWORD_DEFAULT),
                    sanitize($_POST['role']),
                    sanitize($_POST['status']),
                    sanitize($_POST['nom']),
                    sanitize($_POST['prenom']),
                    sanitize($_POST['adresse'] ?? ''),
                    sanitize($_POST['code_postal'] ?? ''),
                    sanitize($_POST['ville'] ?? ''),
                    sanitize($_POST['telephone'] ?? '')
                ]);
                
                $userId = $db->lastInsertId();
                
                // Handle avatar upload
                if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                    $uploadDir = __DIR__ . '/../uploads/avatars/';
                    if (!file_exists($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }
                    
                    $fileExt = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
                    $fileName = 'avatar_' . $userId . '_' . time() . '.' . $fileExt;
                    $uploadPath = $uploadDir . $fileName;
                    
                    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                    if (in_array($_FILES['avatar']['type'], $allowedTypes)) {
                        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $uploadPath)) {
                            $relativePath = 'uploads/avatars/' . $fileName;
                            $stmt = $db->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                            $stmt->execute([$relativePath, $userId]);
                        }
                    }
                }
                
                // If role is artisan, create artisan record
                if ($_POST['role'] === 'artisan') {
                    $stmt = $db->prepare("INSERT INTO artisans (
                        user_id, nom_atelier, description, specialite, 
                        localisation, social_facebook, social_instagram
                    ) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    
                    $stmt->execute([
                        $userId,
                        sanitize($_POST['nom_atelier'] ?? 'Nouvel Atelier'),
                        sanitize($_POST['description'] ?? ''),
                        sanitize($_POST['specialite'] ?? ''),
                        sanitize($_POST['localisation'] ?? ''),
                        sanitize($_POST['social_facebook'] ?? ''),
                        sanitize($_POST['social_instagram'] ?? '')
                    ]);
                }
                
                $db->commit();
                $_SESSION['flash_message'] = "Utilisateur créé avec succès";
            } catch (Exception $e) {
                $db->rollBack();
                $_SESSION['flash_message'] = "Erreur lors de la création de l'utilisateur: " . $e->getMessage();
                $_SESSION['flash_error'] = true;
            }
            break;
    }
    
    header("Location: gestion_utilisateurs.php");
    exit;
}

// Get all users with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Search functionality
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$roleFilter = isset($_GET['role']) ? sanitize($_GET['role']) : '';
$statusFilter = isset($_GET['status']) ? sanitize($_GET['status']) : '';

$query = "SELECT u.id, u.nom, u.prenom, u.email, u.role, u.status, u.created_at, u.avatar, 
                 a.nom_atelier, a.specialite
          FROM users u
          LEFT JOIN artisans a ON u.id = a.user_id
          WHERE u.status != 'deleted'"; // Exclude soft-deleted users by default

$params = [];

if (!empty($search)) {
    $query .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ? OR a.nom_atelier LIKE ?)";
    $searchTerm = "%$search%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
}

if (!empty($roleFilter)) {
    $query .= " AND u.role = ?";
    $params[] = $roleFilter;
}

if (!empty($statusFilter)) {
    $query .= " AND u.status = ?";
    $params[] = $statusFilter;
}

// Count total users for pagination
$countQuery = "SELECT COUNT(*) FROM users u WHERE u.status != 'deleted'";
$countParams = [];

if (!empty($search)) {
    $countQuery .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ?)";
    $searchTerm = "%$search%";
    $countParams = array_merge($countParams, [$searchTerm, $searchTerm, $searchTerm]);
}

if (!empty($roleFilter)) {
    $countQuery .= " AND u.role = ?";
    $countParams[] = $roleFilter;
}

if (!empty($statusFilter)) {
    $countQuery .= " AND u.status = ?";
    $countParams[] = $statusFilter;
}

$stmt = $db->prepare($countQuery);
$stmt->execute($countParams);
$totalUsers = $stmt->fetchColumn();

$totalPages = ceil($totalUsers / $limit);

// Add sorting and pagination to main query
$query .= " ORDER BY u.created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;

$stmt = $db->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Generate CSRF token
$csrfToken = generateCsrfToken();

require_once __DIR__ . '/../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Utilisateurs</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <style>
        :root {
            --primary: #6C63FF;
            --primary-light: #8B85FF;
            --secondary: #FF6584;
            --dark: #2D3748;
            --light: #F7FAFC;
            --gray: #E2E8F0;
            --success: #48BB78;
            --warning: #ED8936;
            --danger: #F56565;
            --info: #4299E1;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #F5F7FA;
            color: var(--dark);
            margin: 0;
            padding: 0;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        h1, h2, h3 {
            color: var(--dark);
        }
        
        h1 {
            font-size: 28px;
            margin-bottom: 30px;
            font-weight: 600;
        }
        
        .card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
            overflow: hidden;
        }
        
        .card-header {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--gray);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .card-title {
            font-size: 1.125rem;
            font-weight: 600;
            margin: 0;
        }
        
        .search-filter {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .search-input, .filter-select {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--gray);
            border-radius: 6px;
            font-size: 0.875rem;
        }
        
        .search-input {
            min-width: 250px;
        }
        
        .filter-select {
            background-color: white;
        }
        
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            border: none;
        }
        
        .btn-primary {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background-color: var(--primary-light);
        }
        
        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.75rem;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--gray);
        }
        
        th {
            font-weight: 600;
            color: var(--dark);
            background-color: #F8F9FA;
            position: sticky;
            top: 0;
        }
        
        tr:hover {
            background-color: rgba(108, 99, 255, 0.05);
        }
        
        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-pending {
            background-color: #FEF3C7;
            color: #92400E;
        }
        
        .status-active {
            background-color: #D1FAE5;
            color: #065F46;
        }
        
        .status-suspended {
            background-color: #FEF3C7;
            color: #92400E;
        }
        
        .status-banned {
            background-color: #FEE2E2;
            color: #92400E;
        }
        
        .status-deleted {
            background-color: #F3F4F6;
            color: #6B7280;
        }
        
        .role {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .role-admin {
            background-color: #DBEAFE;
            color: #1E40AF;
        }
        
        .role-artisan {
            background-color: #E0F2FE;
            color: #075985;
        }
        
        .role-client {
            background-color: #E0E7FF;
            color: #3730A3;
        }
        
        .action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            border: none;
            margin: 2px;
        }
        
        .action-btn i {
            margin-right: 5px;
        }
        
        .btn-activate {
            background-color: var(--success);
            color: white;
        }
        
        .btn-suspend {
            background-color: var(--warning);
            color: white;
        }
        
        .btn-ban {
            background-color: var(--danger);
            color: white;
        }
        
        .btn-delete {
            background-color: var(--dark);
            color: white;
        }
        
        .btn-hard-delete {
            background-color: #DC2626;
            color: white;
        }
        
        .btn-artisan {
            background-color: var(--primary);
            color: white;
        }
        
        .btn-client {
            background-color: var(--secondary);
            color: white;
        }
        
        .btn-edit {
            background-color: var(--info);
            color: white;
        }
        
        .flash-message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 6px;
            background-color: #D1FAE5;
            color: #065F46;
        }
        
        .flash-error {
            background-color: #FEE2E2;
            color: #92400E;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 20px;
        }
        
        .page-item {
            display: inline-block;
        }
        
        .page-link {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--gray);
            border-radius: 6px;
            color: var(--dark);
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .page-link:hover {
            background-color: var(--gray);
        }
        
        .page-link.active {
            background-color: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #718096;
        }
        
        .empty-state i {
            font-size: 3rem;
            color: #CBD5E0;
            margin-bottom: 15px;
        }
        
        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 12px;
            width: 100%;
            max-width: 600px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.15);
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .modal-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin: 0;
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--dark);
        }
        
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }
        
        .form-control {
            width: 100%;
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--gray);
            border-radius: 6px;
            font-size: 0.875rem;
        }
        
        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
            margin-top: 1.5rem;
        }
        
        .user-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--gray);
        }
        
        .avatar-container {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .avatar-preview {
            position: relative;
        }
        
        .avatar-upload-btn {
            display: inline-block;
            padding: 8px 15px;
            background-color: var(--primary);
            color: white;
            border-radius: 6px;
            cursor: pointer;
            transition: background-color 0.3s;
        }
        
        .avatar-upload-btn:hover {
            background-color: var(--primary-light);
        }
        
        .avatar-upload-input {
            display: none;
        }
        
        .avatar-change-text {
            font-size: 0.8rem;
            color: var(--dark);
            margin-top: 5px;
        }
        
        .tab-container {
            margin-bottom: 20px;
        }
        
        .tab-buttons {
            display: flex;
            border-bottom: 1px solid var(--gray);
        }
        
        .tab-btn {
            padding: 10px 20px;
            background: none;
            border: none;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            font-weight: 500;
        }
        
        .tab-btn.active {
            border-bottom-color: var(--primary);
            color: var(--primary);
        }
        
        .tab-content {
            display: none;
            padding: 20px 0;
        }
        
        .tab-content.active {
            display: block;
        }
        
        @media (max-width: 768px) {
            .search-filter {
                flex-direction: column;
                width: 100%;
            }
            
            .search-input, .filter-select {
                width: 100%;
            }
            
            .card-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            table {
                font-size: 0.875rem;
            }
            
            th, td {
                padding: 8px 10px;
            }
            
            .modal-content {
                margin: 1rem;
                padding: 1rem;
            }
            
            .avatar-container {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Gestion des Utilisateurs</h1>
        
        <?php if (isset($_SESSION['flash_message'])): ?>
            <div class="flash-message <?= isset($_SESSION['flash_error']) ? 'flash-error' : '' ?>">
                <?= $_SESSION['flash_message'] ?>
            </div>
            <?php 
                unset($_SESSION['flash_message']); 
                unset($_SESSION['flash_error']);
            ?>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Liste des utilisateurs</h2>
                <div class="search-filter">
                    <input type="text" class="search-input" id="searchInput" placeholder="Rechercher..." value="<?= htmlspecialchars($search) ?>">
                    <select class="filter-select" id="roleFilter">
                        <option value="">Tous les rôles</option>
                        <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                        <option value="artisan" <?= $roleFilter === 'artisan' ? 'selected' : '' ?>>Artisan</option>
                        <option value="client" <?= $roleFilter === 'client' ? 'selected' : '' ?>>Client</option>
                    </select>
                    <select class="filter-select" id="statusFilter">
                        <option value="">Tous les statuts</option>
                        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>En attente</option>
                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Actif</option>
                        <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspendu</option>
                        <option value="banned" <?= $statusFilter === 'banned' ? 'selected' : '' ?>>Banni</option>
                    </select>
                    <button class="btn btn-primary" id="searchBtn">Filtrer</button>
                    <a href="gestion_utilisateurs.php" class="btn btn-primary">Réinitialiser</a>
                    <button class="btn btn-primary" id="addUserBtn">
                        <i class="fas fa-plus"></i> Ajouter un utilisateur
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <?php if (empty($users)): ?>
                    <div class="empty-state">
                        <i class="fas fa-user-slash"></i>
                        <p>Aucun utilisateur trouvé</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Avatar</th>
                                <th>Nom</th>
                                <th>Email</th>
                                <th>Rôle</th>
                                <th>Statut</th>
                                <th>Date d'inscription</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td><?= $user['id'] ?></td>
                                    <td>
                                        <?php if (!empty($user['avatar'])): ?>
                                            <img src="<?= htmlspecialchars($user['avatar']) ?>" alt="Avatar" class="user-avatar">
                                        <?php else: ?>
                                            <div class="avatar-placeholder" style="width:50px;height:50px;background:#eee;border-radius:50%;display:flex;align-items:center;justify-content:center;">
                                                <i class="fas fa-user"></i>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($user['nom'] . ' ' . $user['prenom']) ?>
                                        <?php if ($user['role'] === 'artisan' && !empty($user['nom_atelier'])): ?>
                                            <div style="font-size:0.8rem;color:#666;"><?= htmlspecialchars($user['nom_atelier']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($user['email']) ?></td>
                                    <td>
                                        <span class="role role-<?= strtolower($user['role']) ?>">
                                            <?= ucfirst($user['role']) ?>
                                        </span>
                                        <?php if ($user['role'] === 'artisan' && !empty($user['specialite'])): ?>
                                            <div style="font-size:0.8rem;margin-top:3px;"><?= htmlspecialchars($user['specialite']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="status status-<?= strtolower($user['status']) ?>">
                                            <?= ucfirst($user['status']) ?>
                                        </span>
                                    </td>
                                    <td><?= date('d/m/Y', strtotime($user['created_at'])) ?></td>
                                    <td>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                                            
                                            <?php if ($user['status'] !== 'active'): ?>
                                                <button type="submit" name="action" value="activate" class="action-btn btn-activate" title="Activer">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($user['status'] !== 'suspended'): ?>
                                                <button type="submit" name="action" value="suspend" class="action-btn btn-suspend" title="Suspendre">
                                                    <i class="fas fa-pause"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($user['status'] !== 'banned'): ?>
                                                <button type="submit" name="action" value="ban" class="action-btn btn-ban" title="Bannir">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($user['status'] !== 'deleted'): ?>
                                                <button type="submit" name="action" value="delete" class="action-btn btn-delete" title="Supprimer (soft)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <button type="button" class="action-btn btn-hard-delete delete-user-btn" 
                                                    data-user-id="<?= $user['id'] ?>" title="Supprimer définitivement">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                            
                                            <button type="button" class="action-btn btn-edit edit-user-btn" 
                                                    data-user-id="<?= $user['id'] ?>" 
                                                    data-nom="<?= htmlspecialchars($user['nom']) ?>" 
                                                    data-prenom="<?= htmlspecialchars($user['prenom']) ?>" 
                                                    data-email="<?= htmlspecialchars($user['email']) ?>" 
                                                    data-role="<?= htmlspecialchars($user['role']) ?>" 
                                                    data-status="<?= htmlspecialchars($user['status']) ?>"
                                                    data-nom-atelier="<?= htmlspecialchars($user['nom_atelier'] ?? '') ?>"
                                                    data-description="<?= htmlspecialchars($user['description'] ?? '') ?>"
                                                    data-specialite="<?= htmlspecialchars($user['specialite'] ?? '') ?>"
                                                    data-localisation="<?= htmlspecialchars($user['localisation'] ?? '') ?>"
                                                    data-social-facebook="<?= htmlspecialchars($user['social_facebook'] ?? '') ?>"
                                                    data-social-instagram="<?= htmlspecialchars($user['social_instagram'] ?? '') ?>"
                                                    data-avatar="<?= htmlspecialchars($user['avatar'] ?? '') ?>"
                                                    title="Modifier">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            
                                            <?php if ($user['role'] !== 'artisan'): ?>
                                                <button type="submit" name="action" value="make_artisan" class="action-btn btn-artisan" title="Définir comme artisan">
                                                    <i class="fas fa-hammer"></i>
                                                </button>
                                            <?php endif; ?>
                                            
                                            <?php if ($user['role'] !== 'client'): ?>
                                                <button type="submit" name="action" value="make_client" class="action-btn btn-client" title="Définir comme client">
                                                    <i class="fas fa-user"></i>
                                                </button>
                                            <?php endif; ?>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>&role=<?= $roleFilter ?>&status=<?= $statusFilter ?>" class="page-link">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&role=<?= $roleFilter ?>&status=<?= $statusFilter ?>" class="page-link <?= $i === $page ? 'active' : '' ?>">
                                    <?= $i ?>
                                </a>
                            <?php endfor; ?>
                            
                            <?php if ($page < $totalPages): ?>
                                <a href="?page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>&role=<?= $roleFilter ?>&status=<?= $statusFilter ?>" class="page-link">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal" id="deleteModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Confirmer la suppression</h3>
                <button class="close-btn">&times;</button>
            </div>
            <p>Êtes-vous sûr de vouloir supprimer définitivement cet utilisateur ? Cette action est irréversible.</p>
            <form method="POST" id="deleteForm">
                <input type="hidden" name="user_id" id="deleteUserId">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="action" value="hard_delete">
                <div class="modal-footer">
                    <button type="button" class="btn close-btn">Annuler</button>
                    <button type="submit" class="btn btn-danger">Supprimer définitivement</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Modifier l'utilisateur</h3>
                <button class="close-btn">&times;</button>
            </div>
            <form method="POST" id="editForm" enctype="multipart/form-data">
                <input type="hidden" name="user_id" id="editUserId">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="action" value="update_user">
                
                <div class="avatar-container">
                    <div class="avatar-preview">
                        <img id="avatarPreview" src="" alt="Avatar" class="user-avatar" style="width:80px;height:80px;">
                    </div>
                    <div>
                        <label class="avatar-upload-btn">
                            Changer l'avatar
                            <input type="file" id="avatarUpload" name="avatar" class="avatar-upload-input" accept="image/*">
                        </label>
                        <div class="avatar-change-text">JPEG, PNG ou GIF (max 2MB)</div>
                    </div>
                </div>
                
                <div class="tab-container">
                    <div class="tab-buttons">
                        <button type="button" class="tab-btn active" data-tab="general">Informations Générales</button>
                        <button type="button" class="tab-btn" data-tab="security">Sécurité</button>
                        <button type="button" class="tab-btn" data-tab="artisan" id="artisanTabBtn">Informations Artisan</button>
                    </div>
                    
                    <div class="tab-content active" id="generalTab">
                        <div class="form-group">
                            <label for="editNom" class="form-label">Nom</label>
                            <input type="text" class="form-control" id="editNom" name="nom" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="editPrenom" class="form-label">Prénom</label>
                            <input type="text" class="form-control" id="editPrenom" name="prenom" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="editEmail" class="form-label">Email</label>
                            <input type="email" class="form-control" id="editEmail" name="email" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="editRole" class="form-label">Rôle</label>
                            <select class="form-control" id="editRole" name="role" required>
                                <option value="admin">Admin</option>
                                <option value="artisan">Artisan</option>
                                <option value="client">Client</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="editStatus" class="form-label">Statut</label>
                            <select class="form-control" id="editStatus" name="status" required>
                                <option value="pending">En attente</option>
                                <option value="active">Actif</option>
                                <option value="suspended">Suspendu</option>
                                <option value="banned">Banni</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="tab-content" id="securityTab">
                        <div class="form-group">
                            <label for="editPassword" class="form-label">Nouveau mot de passe</label>
                            <input type="password" class="form-control" id="editPassword" name="password" placeholder="Laisser vide pour ne pas changer">
                            <small class="text-muted">Minimum 8 caractères</small>
                        </div>
                    </div>
                    
                    <div class="tab-content" id="artisanTab">
                        <div class="form-group">
                            <label for="editNomAtelier" class="form-label">Nom de l'atelier</label>
                            <input type="text" class="form-control" id="editNomAtelier" name="nom_atelier">
                        </div>
                        
                        <div class="form-group">
                            <label for="editDescription" class="form-label">Description</label>
                            <textarea class="form-control" id="editDescription" name="description" rows="3"></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="editSpecialite" class="form-label">Spécialité</label>
                            <input type="text" class="form-control" id="editSpecialite" name="specialite">
                        </div>
                        
                        <div class="form-group">
                            <label for="editLocalisation" class="form-label">Localisation</label>
                            <input type="text" class="form-control" id="editLocalisation" name="localisation">
                        </div>
                        
                        <div class="form-group">
                            <label for="editSocialFacebook" class="form-label">Facebook</label>
                            <input type="url" class="form-control" id="editSocialFacebook" name="social_facebook" placeholder="https://facebook.com/votrepage">
                        </div>
                        
                        <div class="form-group">
                            <label for="editSocialInstagram" class="form-label">Instagram</label>
                            <input type="url" class="form-control" id="editSocialInstagram" name="social_instagram" placeholder="https://instagram.com/votrecompte">
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn close-btn">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add User Modal -->
    <div class="modal" id="addUserModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title">Ajouter un nouvel utilisateur</h3>
                <button class="close-btn">&times;</button>
            </div>
            <form method="POST" id="addUserForm" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
                <input type="hidden" name="action" value="add_user">
                
                <div class="avatar-container">
                    <div class="avatar-preview">
                        <img id="addUserAvatarPreview" src="data:image/svg+xml;charset=UTF-8,%3Csvg%20width%3D%2280%22%20height%3D%2280%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2080%2080%22%20preserveAspectRatio%3D%22none%22%3E%3Cdefs%3E%3Cstyle%20type%3D%22text%2Fcss%22%3E%23holder_18d7b8a6e9b%20text%20%7B%20fill%3A%23AAAAAA%3Bfont-weight%3Abold%3Bfont-family%3AArial%2C%20Helvetica%2C%20Open%20Sans%2C%20sans-serif%2C%20monospace%3Bfont-size%3A10pt%20%7D%20%3C%2Fstyle%3E%3C%2Fdefs%3E%3Cg%20id%3D%22holder_18d7b8a6e9b%22%3E%3Crect%20width%3D%2280%22%20height%3D%2280%22%20fill%3D%22%23EEEEEE%22%3E%3C%2Frect%3E%3Cg%3E%3Ctext%20x%3D%2226.5%22%20y%3D%2242.8%22%3E80x80%3C%2Ftext%3E%3C%2Fg%3E%3C%2Fg%3E%3C%2Fsvg%3E" alt="Avatar" class="user-avatar" style="width:80px;height:80px;">
                    </div>
                    <div>
                        <label class="avatar-upload-btn">
                            Ajouter un avatar
                            <input type="file" id="addUserAvatarUpload" name="avatar" class="avatar-upload-input" accept="image/*">
                        </label>
                        <div class="avatar-change-text">JPEG, PNG ou GIF (max 2MB)</div>
                    </div>
                </div>
                
                <div class="tab-container">
                    <div class="tab-buttons">
                        <button type="button" class="tab-btn active" data-tab="generalAdd">Informations Générales</button>
                        <button type="button" class="tab-btn" data-tab="securityAdd">Sécurité</button>
                        <button type="button" class="tab-btn" data-tab="artisanAdd" id="artisanAddTabBtn">Informations Artisan</button>
                    </div>
                    
                    <div class="tab-content active" id="generalAddTab">
                        <div class="form-group">
                            <label for="addNom" class="form-label">Nom</label>
                            <input type="text" class="form-control" id="addNom" name="nom" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="addPrenom" class="form-label">Prénom</label>
                            <input type="text" class="form-control" id="addPrenom" name="prenom" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="addEmail" class="form-label">Email</label>
                            <input type="email" class="form-control" id="addEmail" name="email" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="addUsername" class="form-label">Nom d'utilisateur</label>
                            <input type="text" class="form-control" id="addUsername" name="username" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="addRole" class="form-label">Rôle</label>
                            <select class="form-control" id="addRole" name="role" required>
                                <option value="admin">Admin</option>
                                <option value="artisan">Artisan</option>
                                <option value="client" selected>Client</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="addStatus" class="form-label">Statut</label>
                            <select class="form-control" id="addStatus" name="status" required>
                                <option value="pending">En attente</option>
                                <option value="active" selected>Actif</option>
                                <option value="suspended">Suspendu</option>
                                <option value="banned">Banni</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="addAdresse" class="form-label">Adresse</label>
                            <input type="text" class="form-control" id="addAdresse" name="adresse">
                        </div>
                        
                        <div class="form-group">
                            <label for="addCodePostal" class="form-label">Code Postal</label>
                            <input type="text" class="form-control" id="addCodePostal" name="code_postal">
                        </div>
                        
                        <div class="form-group">
                            <label for="addVille" class="form-label">Ville</label>
                            <input type="text" class="form-control" id="addVille" name="ville">
                        </div>
                        
                        <div class="form-group">
                            <label for="addTelephone" class="form-label">Téléphone</label>
                            <input type="text" class="form-control" id="addTelephone" name="telephone">
                        </div>
                    </div>
                    
                    <div class="tab-content" id="securityAddTab">
                        <div class="form-group">
                            <label for="addPassword" class="form-label">Mot de passe</label>
                            <input type="password" class="form-control" id="addPassword" name="password" required>
                            <small class="text-muted">Minimum 8 caractères</small>
                        </div>
                        
                        <div class="form-group">
                            <label for="addPasswordConfirm" class="form-label">Confirmer le mot de passe</label>
                            <input type="password" class="form-control" id="addPasswordConfirm" name="password_confirm" required>
                        </div>
                    </div>
                    
                    <div class="tab-content" id="artisanAddTab">
                        <div class="form-group">
                            <label for="addNomAtelier" class="form-label">Nom de l'atelier</label>
                            <input type="text" class="form-control" id="addNomAtelier" name="nom_atelier">
                        </div>
                        
                        <div class="form-group">
                            <label for="addDescription" class="form-label">Description</label>
                            <textarea class="form-control" id="addDescription" name="description" rows="3"></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label for="addSpecialite" class="form-label">Spécialité</label>
                            <input type="text" class="form-control" id="addSpecialite" name="specialite">
                        </div>
                        
                        <div class="form-group">
                            <label for="addLocalisation" class="form-label">Localisation</label>
                            <input type="text" class="form-control" id="addLocalisation" name="localisation">
                        </div>
                        
                        <div class="form-group">
                            <label for="addSocialFacebook" class="form-label">Facebook</label>
                            <input type="url" class="form-control" id="addSocialFacebook" name="social_facebook" placeholder="https://facebook.com/votrepage">
                        </div>
                        
                        <div class="form-group">
                            <label for="addSocialInstagram" class="form-label">Instagram</label>
                            <input type="url" class="form-control" id="addSocialInstagram" name="social_instagram" placeholder="https://instagram.com/votrecompte">
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn close-btn">Annuler</button>
                    <button type="submit" class="btn btn-primary">Créer l'utilisateur</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Handle search and filter
            const searchBtn = document.getElementById('searchBtn');
            const searchInput = document.getElementById('searchInput');
            const roleFilter = document.getElementById('roleFilter');
            const statusFilter = document.getElementById('statusFilter');
            
            function applyFilters() {
                const search = searchInput.value.trim();
                const role = roleFilter.value;
                const status = statusFilter.value;
                
                let url = 'gestion_utilisateurs.php?';
                if (search) url += `search=${encodeURIComponent(search)}&`;
                if (role) url += `role=${role}&`;
                if (status) url += `status=${status}`;
                
                // Remove trailing & or ? if no params
                url = url.replace(/[&?]$/, '');
                window.location.href = url;
            }
            
            searchBtn.addEventListener('click', applyFilters);
            
            // Allow pressing Enter in search input
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    applyFilters();
                }
            });
            
            // Modal handling
            const deleteModal = document.getElementById('deleteModal');
            const editModal = document.getElementById('editModal');
            const addUserModal = document.getElementById('addUserModal');
            const closeButtons = document.querySelectorAll('.close-btn');
            const deleteUserButtons = document.querySelectorAll('.delete-user-btn');
            const editUserButtons = document.querySelectorAll('.edit-user-btn');
            const addUserBtn = document.getElementById('addUserBtn');
            const deleteForm = document.getElementById('deleteForm');
            const deleteUserId = document.getElementById('deleteUserId');
            const editForm = document.getElementById('editForm');
            const editUserId = document.getElementById('editUserId');
            const editNom = document.getElementById('editNom');
            const editPrenom = document.getElementById('editPrenom');
            const editEmail = document.getElementById('editEmail');
            const editRole = document.getElementById('editRole');
            const editStatus = document.getElementById('editStatus');
            const avatarPreview = document.getElementById('avatarPreview');
            const avatarUpload = document.getElementById('avatarUpload');
            const artisanTabBtn = document.getElementById('artisanTabBtn');
            const editNomAtelier = document.getElementById('editNomAtelier');
            const editDescription = document.getElementById('editDescription');
            const editSpecialite = document.getElementById('editSpecialite');
            const editLocalisation = document.getElementById('editLocalisation');
            const editSocialFacebook = document.getElementById('editSocialFacebook');
            const editSocialInstagram = document.getElementById('editSocialInstagram');
            const addUserForm = document.getElementById('addUserForm');
            const addUserAvatarPreview = document.getElementById('addUserAvatarPreview');
            const addUserAvatarUpload = document.getElementById('addUserAvatarUpload');
            const artisanAddTabBtn = document.getElementById('artisanAddTabBtn');
            const addRole = document.getElementById('addRole');
            
            // Tab functionality
            const tabButtons = document.querySelectorAll('.tab-btn');
            const tabContents = document.querySelectorAll('.tab-content');
            
            tabButtons.forEach(button => {
                button.addEventListener('click', () => {
                    const tabId = button.getAttribute('data-tab');
                    
                    // Update active tab button
                    tabButtons.forEach(btn => btn.classList.remove('active'));
                    button.classList.add('active');
                    
                    // Update active tab content
                    tabContents.forEach(content => content.classList.remove('active'));
                    document.getElementById(tabId + 'Tab').classList.add('active');
                });
            });
            
            // Avatar preview for edit
            avatarUpload.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    if (file.size > 2 * 1024 * 1024) {
                        alert('Le fichier est trop volumineux (max 2MB)');
                        this.value = '';
                        return;
                    }
                    
                    const reader = new FileReader();
                    reader.onload = function(event) {
                        avatarPreview.src = event.target.result;
                    };
                    reader.readAsDataURL(file);
                }
            });
            
            // Avatar preview for add user
            addUserAvatarUpload.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    if (file.size > 2 * 1024 * 1024) {
                        alert('Le fichier est trop volumineux (max 2MB)');
                        this.value = '';
                        return;
                    }
                    
                    const reader = new FileReader();
                    reader.onload = function(event) {
                        addUserAvatarPreview.src = event.target.result;
                    };
                    reader.readAsDataURL(file);
                }
            });
            
            // Open delete modal
            deleteUserButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const userId = this.getAttribute('data-user-id');
                    deleteUserId.value = userId;
                    deleteModal.style.display = 'flex';
                });
            });
            
            // Open edit modal
            editUserButtons.forEach(button => {
                button.addEventListener('click', function() {
                    const userId = this.getAttribute('data-user-id');
                    editUserId.value = userId;
                    editNom.value = this.getAttribute('data-nom');
                    editPrenom.value = this.getAttribute('data-prenom');
                    editEmail.value = this.getAttribute('data-email');
                    editRole.value = this.getAttribute('data-role');
                    editStatus.value = this.getAttribute('data-status');
                    
                    // Set avatar preview
                    const avatarUrl = this.getAttribute('data-avatar');
                    avatarPreview.src = avatarUrl || 'data:image/svg+xml;charset=UTF-8,%3Csvg%20width%3D%2280%22%20height%3D%2280%22%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%2080%2080%22%20preserveAspectRatio%3D%22none%22%3E%3Cdefs%3E%3Cstyle%20type%3D%22text%2Fcss%22%3E%23holder_18d7b8a6e9b%20text%20%7B%20fill%3A%23AAAAAA%3Bfont-weight%3Abold%3Bfont-family%3AArial%2C%20Helvetica%2C%20Open%20Sans%2C%20sans-serif%2C%20monospace%3Bfont-size%3A10pt%20%7D%20%3C%2Fstyle%3E%3C%2Fdefs%3E%3Cg%20id%3D%22holder_18d7b8a6e9b%22%3E%3Crect%20width%3D%2280%22%20height%3D%2280%22%20fill%3D%22%23EEEEEE%22%3E%3C%2Frect%3E%3Cg%3E%3Ctext%20x%3D%2226.5%22%20y%3D%2242.8%22%3E80x80%3C%2Ftext%3E%3C%2Fg%3E%3C%2Fg%3E%3C%2Fsvg%3E';
                    
                    // Set artisan fields if role is artisan
                    if (this.getAttribute('data-role') === 'artisan') {
                        editNomAtelier.value = this.getAttribute('data-nom-atelier');
                        editDescription.value = this.getAttribute('data-description');
                        editSpecialite.value = this.getAttribute('data-specialite');
                        editLocalisation.value = this.getAttribute('data-localisation');
                        editSocialFacebook.value = this.getAttribute('data-social-facebook');
                        editSocialInstagram.value = this.getAttribute('data-social-instagram');
                    }
                    
                    // Show/hide artisan tab based on role
                    if (this.getAttribute('data-role') === 'artisan') {
                        artisanTabBtn.style.display = 'block';
                    } else {
                        artisanTabBtn.style.display = 'none';
                    }
                    
                    editModal.style.display = 'flex';
                });
            });
            
            // Open add user modal
            addUserBtn.addEventListener('click', function() {
                addUserModal.style.display = 'flex';
            });
            
            // Close modals
            closeButtons.forEach(button => {
                button.addEventListener('click', function() {
                    deleteModal.style.display = 'none';
                    editModal.style.display = 'none';
                    addUserModal.style.display = 'none';
                });
            });
            
            // Close modal when clicking outside
            window.addEventListener('click', function(event) {
                if (event.target === deleteModal) {
                    deleteModal.style.display = 'none';
                }
                if (event.target === editModal) {
                    editModal.style.display = 'none';
                }
                if (event.target === addUserModal) {
                    addUserModal.style.display = 'none';
                }
            });
            
            // Show/hide artisan tab when role changes in edit form
            editRole.addEventListener('change', function() {
                if (this.value === 'artisan') {
                    artisanTabBtn.style.display = 'block';
                } else {
                    artisanTabBtn.style.display = 'none';
                }
            });
            
            // Show/hide artisan tab when role changes in add user form
            addRole.addEventListener('change', function() {
                if (this.value === 'artisan') {
                    artisanAddTabBtn.style.display = 'block';
                } else {
                    artisanAddTabBtn.style.display = 'none';
                }
            });
            
            // Password confirmation validation for add user
            addUserForm.addEventListener('submit', function(e) {
                const password = document.getElementById('addPassword').value;
                const passwordConfirm = document.getElementById('addPasswordConfirm').value;
                
                if (password !== passwordConfirm) {
                    e.preventDefault();
                    alert('Les mots de passe ne correspondent pas');
                    return;
                }
                
                if (password.length < 8) {
                    e.preventDefault();
                    alert('Le mot de passe doit contenir au moins 8 caractères');
                    return;
                }
            });
            
            // Confirm before critical actions
            document.querySelectorAll('form').forEach(form => {
                form.addEventListener('submit', function(e) {
                    const action = e.submitter?.value;
                    if (['suspend', 'ban', 'delete', 'hard_delete'].includes(action)) {
                        const actionName = {
                            'suspend': 'suspendre',
                            'ban': 'bannir',
                            'delete': 'supprimer',
                            'hard_delete': 'supprimer définitivement'
                        }[action];
                        
                        if (!confirm(`Êtes-vous sûr de vouloir ${actionName} cet utilisateur ?`)) {
                            e.preventDefault();
                        }
                    }
                });
            });
        });
    </script>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>