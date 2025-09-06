<?php

// Correct the path to use __DIR__ for reliable path resolution
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

// Verify authentication and appropriate role
if (!isAdmin() && !isArtisan()) {
    header('Location: /login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$isAdmin = isAdmin();

$action = $_GET['action'] ?? 'list';
$productId = $_GET['id'] ?? 0;
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$artisan_filter = $_GET['artisan'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Initialize variables
$errors = [];
$success = '';
$product = null;
$additionalImages = [];

// Get categories for forms
$categories = getCategories();

// Handle different actions
switch ($action) {
    case 'add':
    case 'edit':
        // For edit, verify product ownership (if artisan)
        if ($action === 'edit') {
            $product = getProductDetails($productId);
            
            if (!$product) {
                $_SESSION['error'] = "Produit introuvable";
                header('Location: gestion-produits.php');
                exit;
            }
            
            // If artisan, verify they own this product
            if (!$isAdmin && $product['artisan_id'] != $userId) {
                $_SESSION['error'] = "Vous n'avez pas les droits pour modifier ce produit";
                header('Location: gestion-produits.php');
                exit;
            }
            
            // Get additional images
            $additionalImages = getProductImages($productId);
        }
        
        // Process form submission
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Validate input
            $nom = sanitize($_POST['nom'] ?? '');
            $description = sanitize($_POST['description'] ?? '');
            $prix = floatval($_POST['prix'] ?? 0);
            $stock = intval($_POST['stock'] ?? 0);
            $categorie_id = intval($_POST['categorie_id'] ?? 0);
            $artisan_id = $isAdmin ? intval($_POST['artisan_id'] ?? 0) : $userId;
            
            if (empty($nom)) $errors[] = "Le nom du produit est obligatoire";
            if (empty($description)) $errors[] = "La description est obligatoire";
            if ($prix <= 0) $errors[] = "Le prix doit être supérieur à 0";
            if ($stock < 0) $errors[] = "Le stock ne peut pas être négatif";
            if ($categorie_id <= 0) $errors[] = "Veuillez sélectionner une catégorie";
            if ($isAdmin && $artisan_id <= 0) $errors[] = "Veuillez sélectionner un artisan";
            
            // Handle main image
            $imagePrincipale = $product['image_principale'] ?? '';
            if (isset($_FILES['image_principale']) && $_FILES['image_principale']['error'] === UPLOAD_ERR_OK) {
                $uploadResult = uploadImage($_FILES['image_principale'], 'products');
                if ($uploadResult['success']) {
                    // Delete old image if exists (edit case)
                    if (!empty($product['image_principale']) && file_exists("../../../images/products/" . $product['image_principale'])) {
                        @unlink("../../../images/products/" . $product['image_principale']);
                    }
                    $imagePrincipale = $uploadResult['filename'];
                } else {
                    $errors[] = $uploadResult['error'];
                }
            } elseif ($action === 'add') {
                $errors[] = "L'image principale est obligatoire";
            }
            
            // Process if no errors
            if (empty($errors)) {
                try {
                    $db->beginTransaction();
                    $slug = createSlug($nom);
                    
                    if ($action === 'add') {
                        // Insert new product
                        $stmt = $db->prepare("
                            INSERT INTO produits (artisan_id, categorie_id, nom, description, prix, stock, image_principale, slug)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $artisan_id,
                            $categorie_id,
                            $nom,
                            $description,
                            $prix,
                            $stock,
                            $imagePrincipale,
                            $slug
                        ]);
                        
                        $productId = $db->lastInsertId();
                    } else {
                        // Update existing product
                        $stmt = $db->prepare("
                            UPDATE produits 
                            SET nom = ?, description = ?, prix = ?, stock = ?, categorie_id = ?, 
                                image_principale = ?, slug = ?, updated_at = CURRENT_TIMESTAMP
                            WHERE id = ?
                        ");
                        $stmt->execute([
                            $nom, $description, $prix, $stock, $categorie_id, 
                            $imagePrincipale, $slug, $productId
                        ]);
                    }
                    
                    // Handle additional images
                    $deletedImages = $_POST['deleted_images'] ?? [];
                    $uploadErrors = [];
                    
                    // Delete marked images
                    foreach ($deletedImages as $imageId) {
                        $imageId = (int)$imageId;
                        $stmt = $db->prepare("SELECT image_path FROM produit_images WHERE id = ? AND produit_id = ?");
                        $stmt->execute([$imageId, $productId]);
                        if ($image = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            if (file_exists("../../../images/products/" . $image['image_path'])) {
                                @unlink("../../../images/products/" . $image['image_path']);
                            }
                            $db->prepare("DELETE FROM produit_images WHERE id = ?")->execute([$imageId]);
                        }
                    }
                    
                    // Add new images
                    if (!empty($_FILES['additional_images']['name'][0])) {
                        foreach ($_FILES['additional_images']['tmp_name'] as $key => $tmpName) {
                            if ($_FILES['additional_images']['error'][$key] === UPLOAD_ERR_OK) {
                                $uploadResult = uploadImage([
                                    'name' => $_FILES['additional_images']['name'][$key],
                                    'type' => $_FILES['additional_images']['type'][$key],
                                    'tmp_name' => $tmpName,
                                    'error' => $_FILES['additional_images']['error'][$key],
                                    'size' => $_FILES['additional_images']['size'][$key]
                                ], 'products');
                                
                                if ($uploadResult['success']) {
                                    $stmt = $db->prepare("INSERT INTO produit_images (produit_id, image_path) VALUES (?, ?)");
                                    $stmt->execute([$productId, $uploadResult['filename']]);
                                } else {
                                    $uploadErrors[] = $uploadResult['error'];
                                }
                            }
                        }
                        
                        if (!empty($uploadErrors)) {
                            throw new Exception(implode("\n", $uploadErrors));
                        }
                    }
                    
                    $db->commit();
                    $_SESSION['success'] = "Produit " . ($action === 'add' ? 'ajouté' : 'mis à jour') . " avec succès";
                    header('Location: gestion-produits.php');
                    exit;
                } catch (Exception $e) {
                    $db->rollBack();
                    $errors[] = "Erreur lors de l'opération: " . $e->getMessage();
                    
                    // Cleanup uploaded files if error occurred
                    if (isset($uploadResult) && !empty($uploadResult['filepath'])) {
                        @unlink($uploadResult['filepath']);
                    }
                }
            }
        }
        break;
        
    case 'delete':
        // Verify product exists
        $product = getProductDetails($productId);
        
        if (!$product) {
            $_SESSION['error'] = "Produit introuvable";
            header('Location: gestion-produits.php');
            exit;
        }
        
        // If artisan, verify ownership
        if (!$isAdmin && $product['artisan_id'] != $userId) {
            $_SESSION['error'] = "Vous n'avez pas les droits pour supprimer ce produit";
            header('Location: gestion-produits.php');
            exit;
        }
        
        // Check if product is in orders
        $stmt = $db->prepare("SELECT COUNT(*) FROM commande_items WHERE produit_id = ?");
        $stmt->execute([$productId]);
        $orderCount = $stmt->fetchColumn();
        
        if ($orderCount > 0) {
            $_SESSION['error'] = "Impossible de supprimer ce produit car il est associé à des commandes";
            header('Location: gestion-produits.php');
            exit;
        }
        
        // Delete product
        if (deleteProduct($productId)) {
            $_SESSION['success'] = "Produit supprimé avec succès";
        } else {
            $_SESSION['error'] = "Erreur lors de la suppression du produit";
        }
        
        header('Location: gestion-produits.php');
        exit;
        
    case 'list':
    default:
        // Build query based on role and filters
        $query = "
            SELECT p.*, c.nom as categorie_nom, 
                   a.nom_atelier as artisan_nom,
                   (SELECT COUNT(*) FROM produit_images WHERE produit_id = p.id) as nb_images
            FROM produits p
            JOIN categories c ON p.categorie_id = c.id
            JOIN artisans a ON p.artisan_id = a.user_id
        ";
        
        $conditions = [];
        $params = [];
        
        // For artisans, only show their products
        if (!$isAdmin) {
            $conditions[] = "p.artisan_id = ?";
            $params[] = $userId;
        }
        
        // Apply filters
        if (!empty($search)) {
            $conditions[] = "(p.nom LIKE ? OR p.description LIKE ? OR c.nom LIKE ? OR a.nom_atelier LIKE ?)";
            $searchTerm = "%$search%";
            array_push($params, $searchTerm, $searchTerm, $searchTerm, $searchTerm);
        }
        
        if (!empty($category_filter)) {
            $conditions[] = "p.categorie_id = ?";
            $params[] = $category_filter;
        }
        
        if ($isAdmin && !empty($artisan_filter)) {
            $conditions[] = "p.artisan_id = ?";
            $params[] = $artisan_filter;
        }
        
        if (!empty($status_filter)) {
            if ($status_filter === 'en_stock') {
                $conditions[] = "p.stock > 0";
            } elseif ($status_filter === 'rupture') {
                $conditions[] = "p.stock <= 0";
            }
        }
        
        // Combine conditions
        if (!empty($conditions)) {
            $query .= " WHERE " . implode(" AND ", $conditions);
        }
        
        // Finalize query
        $query .= " ORDER BY p.created_at DESC";
        
        // Execute query
        try {
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $products = [];
            $_SESSION['error'] = "Erreur lors de la récupération des produits: " . $e->getMessage();
        }
        
        // Get artisans for admin filter
        $artisans = $isAdmin ? getArtisans() : [];
        break;
}

// Display success/error messages from session
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

require_once __DIR__ . '/../../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isAdmin ? 'Admin' : 'Artisan' ?> - Gestion des Produits</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #4e73df;
            --primary-hover: #3a5bc7;
            --secondary-color: #858796;
            --success-color: #1cc88a;
            --danger-color: #e74a3b;
            --warning-color: #f6c23e;
            --info-color: #36b9cc;
            --light-color: #f8f9fc;
            --dark-color: #5a5c69;
            --border-radius: 0.35rem;
            --box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
            --transition: all 0.3s ease;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f8f9fc;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        h1, h2, h3, h4 {
            color: var(--dark-color);
            margin-bottom: 1rem;
        }

        /* Card styles */
        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 1.5rem;
            background: #fff;
            transition: var(--transition);
        }

        .card:hover {
            box-shadow: 0 0.5rem 2rem rgba(58, 59, 69, 0.2);
        }

        .card-header {
            background-color: #f8f9fc;
            border-bottom: 1px solid #e3e6f0;
            padding: 1.25rem 1.5rem;
            border-radius: var(--border-radius) var(--border-radius) 0 0 !important;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header h2 {
            font-weight: 700;
            color: var(--dark-color);
            margin: 0;
            font-size: 1.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Alert styles */
        .alert {
            border-radius: var(--border-radius);
            padding: 1rem 1.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid transparent;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .alert i {
            font-size: 1.25rem;
        }

        .alert-success {
            background-color: rgba(28, 200, 138, 0.1);
            border-color: rgba(28, 200, 138, 0.2);
            color: var(--success-color);
        }

        .alert-danger {
            background-color: rgba(231, 74, 59, 0.1);
            border-color: rgba(231, 74, 59, 0.2);
            color: var(--danger-color);
        }

        .alert-info {
            background-color: rgba(54, 185, 204, 0.1);
            border-color: rgba(54, 185, 204, 0.2);
            color: var(--info-color);
        }

        /* Button styles */
        .btn {
            border-radius: var(--border-radius);
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            line-height: 1.5;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            text-decoration: none;
        }

        .btn i {
            font-size: 0.8rem;
        }

        .btn-sm {
            padding: 0.375rem 0.75rem;
            font-size: 0.75rem;
        }

        .btn-primary {
            background-color: var(--primary-color);
            color: white;
        }

        .btn-primary:hover {
            background-color: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(78, 115, 223, 0.3);
        }

        .btn-secondary {
            background-color: var(--secondary-color);
            color: white;
        }

        .btn-secondary:hover {
            background-color: #727482;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(133, 135, 150, 0.3);
        }

        .btn-warning {
            background-color: var(--warning-color);
            color: #000;
        }

        .btn-warning:hover {
            background-color: #e4b11a;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(246, 194, 62, 0.3);
        }

        .btn-danger {
            background-color: var(--danger-color);
            color: white;
        }

        .btn-danger:hover {
            background-color: #d62c1a;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(231, 74, 59, 0.3);
        }

        .btn-success {
            background-color: var(--success-color);
            color: white;
        }

        .btn-success:hover {
            background-color: #17a673;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(28, 200, 138, 0.3);
        }

        .btn-info {
            background-color: var(--info-color);
            color: white;
        }

        .btn-info:hover {
            background-color: #2a9faf;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(54, 185, 204, 0.3);
        }

        /* Table styles */
        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .table {
            width: 100%;
            margin-bottom: 1rem;
            color: var(--dark-color);
            border-collapse: collapse;
        }

        .table th {
            background-color: #f8f9fc;
            color: var(--dark-color);
            font-weight: 700;
            padding: 1rem;
            vertical-align: middle;
            border-top: 1px solid #e3e6f0;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
        }

        .table td {
            padding: 1rem;
            vertical-align: middle;
            border-top: 1px solid #e3e6f0;
        }

        .table tr:hover {
            background-color: rgba(0, 0, 0, 0.02);
        }

        /* Product image styles */
        .product-img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: var(--border-radius);
        }

        .img-thumbnail {
            padding: 0.25rem;
            background-color: #fff;
            border: 1px solid #dddfeb;
            border-radius: var(--border-radius);
            max-width: 100%;
            height: auto;
            transition: var(--transition);
        }

        .img-thumbnail:hover {
            transform: scale(1.03);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        /* Badge styles */
        .badge {
            display: inline-block;
            padding: 0.35em 0.65em;
            font-size: 0.75em;
            font-weight: 700;
            line-height: 1;
            text-align: center;
            white-space: nowrap;
            vertical-align: baseline;
            border-radius: 0.25rem;
        }

        .badge-success {
            background-color: var(--success-color);
            color: white;
        }

        .badge-danger {
            background-color: var(--danger-color);
            color: white;
        }

        .badge-warning {
            background-color: var(--warning-color);
            color: #000;
        }

        .badge-info {
            background-color: var(--info-color);
            color: white;
        }

        /* Form styles */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-control {
            display: block;
            width: 100%;
            padding: 0.75rem 1rem;
            font-size: 0.875rem;
            line-height: 1.5;
            color: #6e707e;
            background-color: #fff;
            background-clip: padding-box;
            border: 1px solid #d1d3e2;
            border-radius: var(--border-radius);
            transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
        }

        .form-control:focus {
            color: #6e707e;
            background-color: #fff;
            border-color: var(--primary-color);
            outline: 0;
            box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .required:after {
            content: " *";
            color: var(--danger-color);
        }

        /* Filter styles */
        .filter-card {
            background-color: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--box-shadow);
        }

        .filter-row {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        /* Star rating */
        .star-rating {
            color: #ffc107;
            font-size: 0.9rem;
        }

        /* Image gallery */
        .image-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }

        .gallery-image {
            position: relative;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .gallery-image img {
            width: 100%;
            height: 120px;
            object-fit: cover;
            transition: var(--transition);
        }

        .gallery-image:hover img {
            transform: scale(1.05);
        }

        .gallery-image-actions {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0, 0, 0, 0.7);
            padding: 0.5rem;
            display: flex;
            justify-content: center;
            gap: 0.5rem;
        }

        /* Utility classes */
        .mb-0 {
            margin-bottom: 0 !important;
        }

        .mt-2 {
            margin-top: 0.5rem !important;
        }

        .mt-3 {
            margin-top: 1rem !important;
        }

        .mt-4 {
            margin-top: 1.5rem !important;
        }

        .text-muted {
            color: #858796 !important;
            font-size: 0.8rem;
        }

        .d-flex {
            display: flex !important;
        }

        .justify-content-between {
            justify-content: space-between !important;
        }

        .align-items-center {
            align-items: center !important;
        }

        .gap-2 {
            gap: 0.5rem !important;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--secondary-color);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1rem;
            color: var(--secondary-color);
            opacity: 0.5;
        }

        .empty-state h3 {
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            margin-bottom: 1.5rem;
        }

        /* Responsive styles */
        @media (max-width: 768px) {
            .table-responsive {
                border: 0;
            }
            
            .table thead {
                display: none;
            }
            
            .table tr {
                display: block;
                margin-bottom: 1.5rem;
                border: 1px solid #e3e6f0;
                border-radius: var(--border-radius);
                box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
                padding: 0.5rem;
            }
            
            .table td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                border-top: 1px solid #e3e6f0;
                padding: 0.75rem;
            }
            
            .table td::before {
                content: attr(data-label);
                font-weight: bold;
                margin-right: 1rem;
                color: var(--primary-color);
                flex: 0 0 120px;
            }
            
            .table td:last-child {
                border-bottom: 0;
            }
            
            .table td[data-label="Actions"] {
                justify-content: flex-end;
            }
            
            .card-header h2 {
                font-size: 1.25rem;
            }
            
            .filter-row {
                flex-direction: column;
                gap: 1rem;
            }
            
            .filter-group {
                width: 100%;
            }
        }

        /* Animation */
        .fade-out {
            opacity: 0;
            transition: opacity 0.5s ease-out;
        }

        /* Clickable rows */
        .clickable-row {
            cursor: pointer;
        }

        .clickable-row:hover {
            background-color: rgba(78, 115, 223, 0.05) !important;
        }

        /* Additional images preview */
        .additional-images-preview {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            margin-top: 1rem;
        }

        .additional-image-preview {
            position: relative;
            width: 100px;
            height: 100px;
        }

        .additional-image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: var(--border-radius);
            border: 1px solid #ddd;
        }

        .additional-image-preview .delete-checkbox {
            position: absolute;
            bottom: 5px;
            left: 5px;
            background-color: rgba(0, 0, 0, 0.7);
            color: white;
            padding: 3px 6px;
            border-radius: 3px;
            font-size: 12px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Form layout */
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 1.5rem;
        }

        .form-col {
            flex: 1;
            min-width: 250px;
        }

        /* Stats */
        .stats {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        .stat-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            color: var(--dark-color);
        }

        .stat-item i {
            color: var(--primary-color);
        }

        /* Breadcrumb */
        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1.5rem;
            font-size: 0.9rem;
            color: var(--secondary-color);
        }

        .breadcrumb a {
            color: var(--primary-color);
            text-decoration: none;
            transition: color 0.2s;
        }

        .breadcrumb a:hover {
            color: var(--primary-hover);
            text-decoration: underline;
        }

        .breadcrumb .separator {
            color: var(--secondary-color);
        }

        /* Form header */
        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e3e6f0;
        }

        /* Enhanced form styling */
        .form-section {
            background-color: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: var(--box-shadow);
        }

        .form-section h4 {
            color: var(--primary-color);
            margin-bottom: 1rem;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-section h4 i {
            font-size: 1rem;
        }
    </style>
</head>
<body>
<div class="container">
    <!-- Breadcrumb navigation -->
    <div class="breadcrumb">
        <a href="/artisan-ecommerce/artisan/dashboard.php"><i class="fas fa-home"></i> Tableau de bord</a>
        <span class="separator">/</span>
        <a href="gestion-produits.php">Produits</a>
        <?php if ($action === 'add'): ?>
            <span class="separator">/</span>
            <span>Ajouter</span>
        <?php elseif ($action === 'edit' && isset($product)): ?>
            <span class="separator">/</span>
            <span>Éditer <?= htmlspecialchars($product['nom']) ?></span>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h2><?= $isAdmin ? 'Gestion des Produits' : 'Mes Produits' ?></h2>
            <?php if ($action === 'list'): ?>
                <a href="gestion-produits.php?action=add" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Ajouter un produit
                </a>
            <?php endif; ?>
        </div>
        
        <div class="card-body">
            <?php if ($success): ?>
                <div class="alert alert-success" id="successAlert">
                    <i class="fas fa-check-circle"></i>
                    <?= $success ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="alert alert-danger" id="errorAlert">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= $error ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-circle"></i>
                    <ul class="mb-0">
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php if ($action === 'list'): ?>
                <!-- Search and Filter Section -->
                <div class="filter-card">
                    <form method="GET" action="gestion-produits.php">
                        <input type="hidden" name="action" value="list">
                        
                        <div class="filter-row">
                            <div class="filter-group">
                                <label for="search">Recherche</label>
                                <input type="text" id="search" name="search" class="form-control" 
                                       placeholder="Nom, description..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                            
                            <div class="filter-group">
                                <label for="category">Catégorie</label>
                                <select id="category" name="category" class="form-control">
                                    <option value="">Toutes les catégories</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>" <?= $category_filter == $cat['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['nom']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <?php if ($isAdmin): ?>
                                <div class="filter-group">
                                    <label for="artisan">Artisan</label>
                                    <select id="artisan" name="artisan" class="form-control">
                                        <option value="">Tous les artisans</option>
                                        <?php foreach ($artisans as $art): ?>
                                            <option value="<?= $art['user_id'] ?>" <?= $artisan_filter == $art['user_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($art['nom_atelier']) ?> (<?= htmlspecialchars($art['username']) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                        </select>
                                </div>
                            <?php endif; ?>
                            
                            <div class="filter-group">
                                <label for="status">Statut</label>
                                <select id="status" name="status" class="form-control">
                                    <option value="">Tous</option>
                                    <option value="en_stock" <?= $status_filter === 'en_stock' ? 'selected' : '' ?>>En stock</option>
                                    <option value="rupture" <?= $status_filter === 'rupture' ? 'selected' : '' ?>>Rupture de stock</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Filtrer
                            </button>
                            <a href="gestion-produits.php" class="btn btn-secondary">
                                <i class="fas fa-sync-alt"></i> Réinitialiser
                            </a>
                        </div>
                    </form>
                </div>
                
                <!-- Stats -->
                <div class="stats">
                    <span class="stat-item">
                        <i class="fas fa-box-open"></i> <?= count($products) ?> produit(s)
                    </span>
                    <span class="stat-item">
                        <i class="fas fa-check-circle"></i> <?= array_reduce($products, fn($carry, $item) => $carry + ($item['stock'] > 0 ? 1 : 0), 0) ?> disponible(s)
                    </span>
                </div>
                
                <!-- Products Table -->
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Nom</th>
                                <?php if ($isAdmin): ?>
                                    <th>Artisan</th>
                                <?php endif; ?>
                                <th>Catégorie</th>
                                <th>Prix</th>
                                <th>Stock</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="<?= $isAdmin ? '7' : '6' ?>">
                                        <div class="empty-state">
                                            <i class="fas fa-box-open"></i>
                                            <h3>Aucun produit trouvé</h3>
                                            <p><?= !empty($search) ? 'Aucun produit ne correspond à vos critères de recherche' : 'Vous n\'avez pas encore ajouté de produits' ?></p>
                                            <a href="gestion-produits.php?action=add" class="btn btn-primary">
                                                <i class="fas fa-plus"></i> Ajouter un produit
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($products as $prod): ?>
                                <tr class="clickable-row" data-href="gestion-produits.php?action=edit&id=<?= $prod['id'] ?>">
                                    <td data-label="Image">
                                        <?php if (!empty($prod['image_principale'])): ?>
                                            <img src="/images/products/<?= htmlspecialchars($prod['image_principale']) ?>" 
                                                 class="product-img"
                                                 alt="<?= htmlspecialchars($prod['nom']) ?>">
                                            <?php if ($prod['nb_images'] > 0): ?>
                                                <small class="text-muted">+<?= $prod['nb_images'] ?> autres</small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-muted">Aucune image</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Nom"><?= htmlspecialchars($prod['nom']) ?></td>
                                    <?php if ($isAdmin): ?>
                                        <td data-label="Artisan"><?= htmlspecialchars($prod['artisan_nom']) ?></td>
                                    <?php endif; ?>
                                    <td data-label="Catégorie"><?= htmlspecialchars($prod['categorie_nom']) ?></td>
                                    <td data-label="Prix"><?= number_format($prod['prix'], 2) ?> DHs</td>
                                    <td data-label="Stock">
                                        <span class="badge <?= $prod['stock'] > 0 ? 'badge-success' : 'badge-danger' ?>">
                                            <?= $prod['stock'] ?>
                                        </span>
                                    </td>
                                    <td data-label="Actions">
                                        <div class="d-flex gap-2">
                                            <a href="gestion-produits.php?action=edit&id=<?= $prod['id'] ?>" 
                                               class="btn btn-sm btn-warning" 
                                               title="Éditer">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <a href="gestion-produits.php?action=delete&id=<?= $prod['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce produit?')"
                                               title="Supprimer">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            
            <?php elseif ($action === 'add' || $action === 'edit'): ?>
                <!-- Add/Edit Product Form -->
                <div class="form-header">
                    <h3><?= $action === 'add' ? 'Ajouter un Nouveau Produit' : 'Modifier le Produit' ?></h3>
                </div>
                
                <form method="post" enctype="multipart/form-data" id="product-form">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    
                    <div class="form-row">
                        <div class="form-col">
                            <div class="form-section">
                                <h4><i class="fas fa-info-circle"></i> Informations de base</h4>
                                
                                <div class="form-group">
                                    <label for="nom" class="required">Nom du produit</label>
                                    <input type="text" id="nom" name="nom" class="form-control" 
                                           value="<?= htmlspecialchars($product['nom'] ?? $_POST['nom'] ?? '') ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label for="description" class="required">Description</label>
                                    <textarea id="description" name="description" class="form-control" rows="5" required><?= 
                                        htmlspecialchars($product['description'] ?? $_POST['description'] ?? '') 
                                    ?></textarea>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-col">
                                        <div class="form-group">
                                            <label for="prix" class="required">Prix (DHs)</label>
                                            <input type="number" id="prix" name="prix" class="form-control" 
                                                   step="0.01" min="0" 
                                                   value="<?= htmlspecialchars($product['prix'] ?? $_POST['prix'] ?? '') ?>" required>
                                        </div>
                                    </div>
                                    <div class="form-col">
                                        <div class="form-group">
                                            <label for="stock" class="required">Quantité en stock</label>
                                            <input type="number" id="stock" name="stock" class="form-control" 
                                                   min="0" value="<?= htmlspecialchars($product['stock'] ?? $_POST['stock'] ?? 0) ?>" required>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-section">
                                <h4><i class="fas fa-tags"></i> Catégorie</h4>
                                <div class="form-row">
                                    <div class="form-col">
                                        <div class="form-group">
                                            <label for="categorie_id" class="required">Catégorie</label>
                                            <select id="categorie_id" name="categorie_id" class="form-control" required>
                                                <option value="">Sélectionnez une catégorie</option>
                                                <?php foreach ($categories as $category): ?>
                                                    <option value="<?= $category['id'] ?>" 
                                                        <?= ($product['categorie_id'] ?? $_POST['categorie_id'] ?? '') == $category['id'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($category['nom']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <?php if ($isAdmin): ?>
                                        <div class="form-col">
                                            <div class="form-group">
                                                <label for="artisan_id" class="required">Artisan</label>
                                                <select id="artisan_id" name="artisan_id" class="form-control" required>
                                                    <option value="">Sélectionnez un artisan</option>
                                                    <?php foreach ($artisans as $artisan): ?>
                                                        <option value="<?= $artisan['user_id'] ?>" 
                                                            <?= ($product['artisan_id'] ?? $_POST['artisan_id'] ?? '') == $artisan['user_id'] ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($artisan['nom_atelier']) ?> (<?= htmlspecialchars($artisan['username']) ?>)
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="form-col">
                            <div class="form-section">
                                <h4><i class="fas fa-images"></i> Images</h4>
                                
                                <div class="form-group">
                                    <label for="image_principale" <?= $action === 'add' ? 'class="required"' : '' ?>>Image principale</label>
                                    <input type="file" id="image_principale" name="image_principale" class="form-control" 
                                           accept="image/*" <?= $action === 'add' ? 'required' : '' ?>>
                                    <small class="text-muted">Formats: JPG, PNG, WEBP (max 5MB)</small>
                                    
                                    <?php if (isset($product['image_principale'])): ?>
                                        <div class="mt-3">
                                            <img src="/images/products/<?= htmlspecialchars($product['image_principale']) ?>" 
                                                 class="img-thumbnail" style="max-height: 200px;">
                                            <small class="text-muted">Image actuelle</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="form-group">
                                    <label>Images supplémentaires</label>
                                    <input type="file" id="additional_images" name="additional_images[]" class="form-control" 
                                           multiple accept="image/*">
                                    <small class="text-muted">Vous pouvez sélectionner plusieurs images</small>
                                    
                                    <?php if (!empty($additionalImages)): ?>
                                        <div class="additional-images-preview mt-3">
                                            <?php foreach ($additionalImages as $image): ?>
                                                <div class="additional-image-preview">
                                                    <img src="/images/products/<?= htmlspecialchars($image['image_path']) ?>" 
                                                         alt="Image supplémentaire">
                                                    <label class="delete-checkbox">
                                                        <input type="checkbox" name="deleted_images[]" value="<?= $image['id'] ?>">
                                                        Supprimer
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div id="additional-images-preview-container" class="additional-images-preview"></div>
                                </div>
                            </div>
                            
                            <div class="form-group mt-4">
                                <button type="submit" class="btn btn-success btn-block">
                                    <i class="fas fa-save"></i> <?= $action === 'add' ? 'Ajouter le produit' : 'Enregistrer les modifications' ?>
                                </button>
                                <a href="gestion-produits.php" class="btn btn-secondary btn-block mt-2">
                                    <i class="fas fa-times"></i> Annuler
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Image preview for main image
document.getElementById('image_principale')?.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(event) {
            const previewContainer = document.createElement('div');
            previewContainer.className = 'mt-3';
            previewContainer.innerHTML = `
                <img src="${event.target.result}" class="img-thumbnail" style="max-height: 200px;">
                <small class="text-muted">Nouvelle image</small>
            `;
            
            const existingPreview = document.querySelector('#image_principale').nextElementSibling;
            if (existingPreview && existingPreview.tagName === 'DIV') {
                existingPreview.replaceWith(previewContainer);
            } else {
                document.querySelector('#image_principale').after(previewContainer);
            }
        };
        reader.readAsDataURL(file);
    }
});

// Preview for additional images
document.getElementById('additional_images')?.addEventListener('change', function(e) {
    const files = e.target.files;
    const previewContainer = document.getElementById('additional-images-preview-container');
    previewContainer.innerHTML = '';
    
    if (files.length > 0) {
        Array.from(files).forEach(file => {
            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    const previewDiv = document.createElement('div');
                    previewDiv.className = 'additional-image-preview';
                    previewDiv.innerHTML = `
                        <img src="${event.target.result}" alt="Preview">
                    `;
                    previewContainer.appendChild(previewDiv);
                };
                reader.readAsDataURL(file);
            }
        });
    }
});

// Fade out alerts after 5 seconds
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        alert.classList.add('fade-out');
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);

// Make table rows clickable
document.querySelectorAll('.clickable-row').forEach(row => {
    row.addEventListener('click', function() {
        const href = this.getAttribute('data-href');
        if (href) {
            window.location.href = href;
        }
    });
});

// Prevent click on actions from navigating
document.querySelectorAll('.clickable-row a, .clickable-row button').forEach(element => {
    element.addEventListener('click', function(e) {
        e.stopPropagation();
    });
});

// Client-side validation
document.getElementById('product-form')?.addEventListener('submit', function(e) {
    const price = parseFloat(document.getElementById('prix').value);
    const stock = parseInt(document.getElementById('stock').value);
    
    if (price <= 0) {
        alert('Le prix doit être supérieur à 0');
        e.preventDefault();
        return false;
    }
    
    if (stock < 0) {
        alert('Le stock ne peut pas être négatif');
        e.preventDefault();
        return false;
    }
    
    return true;
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php';?>