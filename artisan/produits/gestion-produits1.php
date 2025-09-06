<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
requireArtisan();

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;
$search = $_GET['search'] ?? '';
$category_filter = $_GET['category'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Get current artisan ID
$artisan_id = $_SESSION['user_id'];

// Base query for products
$query = "
    SELECT p.*, 
           c.nom as categorie_nom,
           COUNT(av.id) as avis_count,
           IFNULL(AVG(av.note), 0) as avis_moyen
    FROM produits p
    JOIN categories c ON p.categorie_id = c.id
    LEFT JOIN avis av ON p.id = av.produit_id
    WHERE p.artisan_id = :artisan_id
";

// Add conditions based on filters
$conditions = [];
$params = [':artisan_id' => $artisan_id];

if (!empty($search)) {
    $conditions[] = "(p.nom LIKE :search OR p.description LIKE :search OR c.nom LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($category_filter)) {
    $conditions[] = "p.categorie_id = :category";
    $params[':category'] = $category_filter;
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
    $query .= " AND " . implode(" AND ", $conditions);
}

// Group by and order
$query .= " GROUP BY p.id ORDER BY p.created_at DESC";

// Get products
try {
    $stmt = $db->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $products = [];
    $_SESSION['error'] = "Erreur lors de la récupération des produits: " . $e->getMessage();
}

// Get categories for filter dropdown
$categories = $db->query("SELECT * FROM categories ORDER BY nom")->fetchAll(PDO::FETCH_ASSOC);

// Get specific product for editing
$product = null;
$product_images = null;
if ($action === 'edit' && $id) {
    try {
        // Verify that the product belongs to the current artisan
        $product = $db->prepare("
            SELECT p.*, c.nom as categorie_nom
            FROM produits p
            JOIN categories c ON p.categorie_id = c.id
            WHERE p.id = ? AND p.artisan_id = ?
        ");
        $product->execute([$id, $artisan_id]);
        $product = $product->fetch(PDO::FETCH_ASSOC);
        
        if ($product) {
            $product_images = $db->query("
                SELECT * FROM produit_images 
                WHERE produit_id = " . $db->quote($id) . "
                ORDER BY id"
            )->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = "Erreur lors de la récupération du produit: " . $e->getMessage();
    }
}

// Delete product
if ($action === 'delete' && $id) {
    if (!verifyCsrfToken($_GET['csrf_token'])) {
        die("Erreur CSRF token invalide");
    }
    
    try {
        // Verify that the product belongs to the current artisan before deletion
        $stmt = $db->prepare("SELECT artisan_id FROM produits WHERE id = ?");
        $stmt->execute([$id]);
        $product_artisan_id = $stmt->fetchColumn();
        
        if ($product_artisan_id != $artisan_id) {
            $_SESSION['error'] = "Vous n'avez pas la permission de supprimer ce produit";
            header("Location: gestion-produits.php");
            exit;
        }
        
        // Delete product images first
        $images = $db->query("SELECT image_path FROM produit_images WHERE produit_id = $id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($images as $image) {
            if (file_exists(__DIR__ . '/../' . $image)) {
                unlink(__DIR__ . '/../' . $image);
            }
        }
        
        // Delete main image
        $main_image = $db->query("SELECT image_principale FROM produits WHERE id = $id")->fetchColumn();
        if ($main_image && file_exists(__DIR__ . '/../images/uploads/' . $main_image)) {
            unlink(__DIR__ . '/../images/uploads/' . $main_image);
        }
        
        // Delete from database
        $stmt = $db->prepare("DELETE FROM produits WHERE id = ?");
        $stmt->execute([$id]);
        
        $_SESSION['success'] = "Produit supprimé avec succès";
    } catch(PDOException $e) {
        $_SESSION['error'] = "Erreur lors de la suppression: " . $e->getMessage();
    }
    
    header("Location: gestion-produits.php");
    exit;
}

// Handle form submissions for add/edit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'])) {
        die("Erreur CSRF token invalide");
    }
    
    $nom = sanitize($_POST['nom']);
    $description = sanitize($_POST['description']);
    $prix = (float)$_POST['prix'];
    $stock = (int)$_POST['stock'];
    $categorie_id = (int)$_POST['categorie_id'];
    $slug = createSlug($nom);
    
    try {
        if ($action === 'add') {
            // Handle main image upload
            $image_principale = '';
            if (!empty($_FILES['image_principale']['name'])) {
                $upload = uploadImage($_FILES['image_principale']);
                if ($upload['success']) {
                    $image_principale = $upload['filename'];
                } else {
                    throw new Exception($upload['error']);
                }
            } else {
                throw new Exception("Une image principale est requise");
            }
            
            // Insert new product
            $stmt = $db->prepare("
                INSERT INTO produits 
                (artisan_id, categorie_id, nom, description, prix, stock, image_principale, slug) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $artisan_id,
                $categorie_id,
                $nom,
                $description,
                $prix,
                $stock,
                $image_principale,
                $slug
            ]);
            
            $product_id = $db->lastInsertId();
            
            // Handle additional images
            if (!empty($_FILES['images']['name'][0])) {
                foreach ($_FILES['images']['tmp_name'] as $key => $tmp_name) {
                    $file = [
                        'name' => $_FILES['images']['name'][$key],
                        'type' => $_FILES['images']['type'][$key],
                        'tmp_name' => $tmp_name,
                        'error' => $_FILES['images']['error'][$key],
                        'size' => $_FILES['images']['size'][$key]
                    ];
                    
                    $upload = uploadImage($file, 'produits');
                    if ($upload['success']) {
                        $stmt = $db->prepare("INSERT INTO produit_images (produit_id, image_path) VALUES (?, ?)");
                        $stmt->execute([$product_id, 'uploads/produits/' . $upload['filename']]);
                    }
                }
            }
            
            $_SESSION['success'] = "Produit ajouté avec succès";
            header("Location: gestion-produits.php");
            exit;
            
        } elseif ($action === 'edit' && $id) {
            // Verify product belongs to artisan before editing
            $stmt = $db->prepare("SELECT artisan_id FROM produits WHERE id = ?");
            $stmt->execute([$id]);
            $product_artisan_id = $stmt->fetchColumn();
            
            if ($product_artisan_id != $artisan_id) {
                $_SESSION['error'] = "Vous n'avez pas la permission de modifier ce produit";
                header("Location: gestion-produits.php");
                exit;
            }
            
            // Get current main image
            $current_image = $db->query("SELECT image_principale FROM produits WHERE id = $id")->fetchColumn();
            $image_principale = $current_image;
            
            // Handle new main image upload if provided
            if (!empty($_FILES['image_principale']['name'])) {
                $upload = uploadImage($_FILES['image_principale']);
                if ($upload['success']) {
                    // Delete old main image
                    if ($current_image && file_exists(__DIR__ . '/../images/uploads/' . $current_image)) {
                        unlink(__DIR__ . '/../images/uploads/' . $current_image);
                    }
                    $image_principale = $upload['filename'];
                } else {
                    throw new Exception($upload['error']);
                }
            }
            
            // Update product
            $stmt = $db->prepare("
                UPDATE produits SET 
                categorie_id = ?, 
                nom = ?, 
                description = ?, 
                prix = ?, 
                stock = ?, 
                image_principale = ?, 
                slug = ? 
                WHERE id = ?
            ");
            $stmt->execute([
                $categorie_id,
                $nom,
                $description,
                $prix,
                $stock,
                $image_principale,
                $slug,
                $id
            ]);
            
            // Handle additional images
            if (!empty($_FILES['images']['name'][0])) {
                foreach ($_FILES['images']['tmp_name'] as $key => $tmp_name) {
                    $file = [
                        'name' => $_FILES['images']['name'][$key],
                        'type' => $_FILES['images']['type'][$key],
                        'tmp_name' => $tmp_name,
                        'error' => $_FILES['images']['error'][$key],
                        'size' => $_FILES['images']['size'][$key]
                    ];
                    
                    $upload = uploadImage($file, 'produits');
                    if ($upload['success']) {
                        $stmt = $db->prepare("INSERT INTO produit_images (produit_id, image_path) VALUES (?, ?)");
                        $stmt->execute([$id, 'uploads/produits/' . $upload['filename']]);
                    }
                }
            }
            
            $_SESSION['success'] = "Produit mis à jour avec succès";
            header("Location: gestion-produits.php");
            exit;
        }
    } catch(Exception $e) {
        $_SESSION['error'] = $e->getMessage();
        header("Location: gestion-produits.php?action=" . ($action === 'add' ? 'add' : "edit&id=$id"));
        exit;
    }
}

include  '../../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des Produits</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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

        body {
            font-family: 'Nunito', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: #f8f9fc;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 15px;
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 2rem;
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

        .product-img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: var(--border-radius);
        }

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

        .star-rating {
            color: #ffc107;
            font-size: 0.9rem;
        }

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

        .gallery-image-actions .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.7rem;
        }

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

        .spinner {
            display: inline-block;
            width: 1.5rem;
            height: 1.5rem;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .clickable-row {
            cursor: pointer;
        }

        .clickable-row:hover {
            background-color: rgba(78, 115, 223, 0.05) !important;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <div class="card">
        <div class="card-header">
            <h2 class="mb-0">Gestion des Produits</h2>
        </div>
        
        <div class="card-body">
            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success" id="successAlert">
                    <i class="fas fa-check-circle"></i>
                    <?= $_SESSION['success'] ?>
                </div>
                <?php unset($_SESSION['success']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-danger" id="errorAlert">
                    <i class="fas fa-exclamation-circle"></i>
                    <?= $_SESSION['error'] ?>
                </div>
                <?php unset($_SESSION['error']); ?>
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
                            <a href="gestion-produits.php?action=add" class="btn btn-success">
                                <i class="fas fa-plus"></i> Ajouter
                            </a>
                        </div>
                    </form>
                </div>
                
                <!-- Products Table -->
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Nom</th>
                                <th>Catégorie</th>
                                <th>Prix</th>
                                <th>Stock</th>
                                <th>Avis</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="7" class="text-center">Aucun produit trouvé</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($products as $prod): ?>
                                <tr class="clickable-row" data-href="gestion-produits.php?action=edit&id=<?= $prod['id'] ?>">
                                    <td data-label="Image">
                                        <?php if (!empty($prod['image_principale'])): ?>
                                            <img src="/artisan-ecommerce/images/uploads/<?= htmlspecialchars($prod['image_principale']) ?>" 
                                                 class="product-img"
                                                 alt="<?= htmlspecialchars($prod['nom']) ?>">
                                        <?php else: ?>
                                            <span class="text-muted">Aucune image</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Nom"><?= htmlspecialchars($prod['nom']) ?></td>
                                    <td data-label="Catégorie"><?= htmlspecialchars($prod['categorie_nom']) ?></td>
                                    <td data-label="Prix"><?= number_format($prod['prix'], 2) ?> €</td>
                                    <td data-label="Stock">
                                        <span class="badge <?= $prod['stock'] > 0 ? 'badge-success' : 'badge-danger' ?>">
                                            <?= $prod['stock'] > 0 ? 'En stock' : 'Rupture' ?>
                                        </span>
                                    </td>
                                    <td data-label="Avis">
                                        <?php if ($prod['avis_count'] > 0): ?>
                                            <div class="star-rating">
                                                <?php
                                                $avg_rating = round($prod['avis_moyen']);
                                                echo str_repeat('<i class="fas fa-star"></i>', $avg_rating);
                                                echo str_repeat('<i class="far fa-star"></i>', 5 - $avg_rating);
                                                ?>
                                                <small>(<?= $prod['avis_count'] ?>)</small>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted">Aucun avis</span>
                                        <?php endif; ?>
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
            
            <?php elseif ($action === 'add' || ($action === 'edit' && $product)): ?>
                <!-- Add/Edit Product Form -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3 class="mb-0"><?= ($action === 'add') ? 'Ajouter un' : 'Modifier le' ?> Produit</h3>
                    <a href="gestion-produits.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Retour
                    </a>
                </div>
                
                <form method="POST" action="gestion-produits.php?action=<?= $action ?><?= $action === 'edit' ? '&id=' . $product['id'] : '' ?>" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                    
                    <div class="row">
                        <div class="col-md-8">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h4>Informations de base</h4>
                                </div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label>Nom du produit</label>
                                        <input type="text" name="nom" class="form-control" 
                                               value="<?= htmlspecialchars($product['nom'] ?? '') ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label>Description</label>
                                        <textarea name="description" class="form-control" rows="5" required><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Prix (€)</label>
                                                <input type="number" name="prix" class="form-control" 
                                                       step="0.01" min="0" 
                                                       value="<?= htmlspecialchars($product['prix'] ?? '') ?>" required>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <label>Stock disponible</label>
                                                <input type="number" name="stock" class="form-control" 
                                                       min="0" 
                                                       value="<?= htmlspecialchars($product['stock'] ?? '0') ?>" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h4>Catégorie</h4>
                                </div>
                                <div class="card-body">
                                    <div class="form-group">
                                        <label>Catégorie</label>
                                        <select name="categorie_id" class="form-control" required>
                                            <option value="">Sélectionnez une catégorie</option>
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?= $cat['id'] ?>" <?= isset($product['categorie_id']) && $product['categorie_id'] == $cat['id'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($cat['nom']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-md-4">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h4>Image principale</h4>
                                </div>
                                <div class="card-body">
                                    <?php if ($action === 'edit' && !empty($product['image_principale'])): ?>
                                        <img src="/artisan-ecommerce/images/uploads/<?= htmlspecialchars($product['image_principale']) ?>" 
                                             class="img-thumbnail mb-3" 
                                             style="width: 100%; height: auto; max-height: 200px; object-fit: contain;">
                                    <?php endif; ?>
                                    
                                    <div class="form-group">
                                        <label><?= ($action === 'edit') ? 'Changer l\'image principale' : 'Image principale' ?></label>
                                        <input type="file" name="image_principale" class="form-control" accept="image/*" <?= $action === 'add' ? 'required' : '' ?>>
                                        <small class="text-muted">Formats: JPG, PNG, WEBP (max 5MB)</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h4>Galerie d'images</h4>
                                </div>
                                <div class="card-body">
                                    <?php if ($action === 'edit' && !empty($product_images)): ?>
                                        <div class="image-gallery">
                                            <?php foreach ($product_images as $img): ?>
                                                <div class="gallery-image">
                                                    <img src="/artisan-ecommerce/images/<?= htmlspecialchars($img['image_path']) ?>" 
                                                         alt="Image produit">
                                                    <div class="gallery-image-actions">
                                                        <a href="delete_image.php?id=<?= $img['id'] ?>&csrf_token=<?= generateCsrfToken() ?>" 
                                                           class="btn btn-sm btn-danger"
                                                           onclick="return confirm('Supprimer cette image?')">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <p class="text-muted">Aucune image supplémentaire</p>
                                    <?php endif; ?>
                                    
                                    <div class="form-group mt-3">
                                        <label>Ajouter des images</label>
                                        <input type="file" name="images[]" class="form-control" multiple accept="image/*">
                                        <small class="text-muted">Vous pouvez sélectionner plusieurs images</small>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="card">
                                <div class="card-header">
                                    <h4>Enregistrer</h4>
                                </div>
                                <div class="card-body">
                                    <button type="submit" class="btn btn-success btn-block">
                                        <i class="fas fa-save"></i> <?= ($action === 'add') ? 'Ajouter le produit' : 'Enregistrer les modifications' ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.classList.add('fade-out');
            setTimeout(() => alert.remove(), 500);
        }, 5000);
    });

    // Make table rows clickable
    document.querySelectorAll('.clickable-row').forEach(row => {
        row.addEventListener('click', function() {
            window.location.href = this.dataset.href;
        });
    });

    // Image preview for file uploads
    const fileInputs = document.querySelectorAll('input[type="file"]');
    fileInputs.forEach(input => {
        if (input.name === 'image_principale') {
            input.addEventListener('change', function(e) {
                const file = e.target.files[0];
                const preview = this.closest('.card-body').querySelector('img');
                
                if (file && file.type.match('image.*')) {
                    const reader = new FileReader();
                    
                    reader.onload = function(e) {
                        if (!preview) {
                            const newPreview = document.createElement('img');
                            newPreview.className = 'img-thumbnail mb-3';
                            newPreview.style.width = '100%';
                            newPreview.style.maxHeight = '200px';
                            newPreview.style.objectFit = 'contain';
                            input.closest('.form-group').before(newPreview);
                            newPreview.src = e.target.result;
                        } else {
                            preview.src = e.target.result;
                        }
                    }
                    
                    reader.readAsDataURL(file);
                }
            });
        }
    });

    // Form submission loading indicators
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner"></span> Enregistrement...';
            }
        });
    });
});
</script>

<?php include '../../includes/footer.php'; ?>
</body>
</html>