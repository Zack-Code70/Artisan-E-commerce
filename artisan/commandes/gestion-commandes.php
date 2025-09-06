<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';

// Vérification de l'authentification artisan
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'artisan') {
    header('Location: ../../public/login.php');
    exit;
}

$artisan_id = $_SESSION['user_id'];

// Debug logging
error_log("Artisan action requested: " . ($_GET['action'] ?? 'none') . " for ID: " . ($_GET['id'] ?? 'none'));

$action = $_GET['action'] ?? 'list';
$id = $_GET['id'] ?? null;

// Search and filter parameters
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Changement de statut de commande
if ($action === 'update_status' && $id && isset($_POST['statut'])) {
    error_log("Updating status for order $id to " . $_POST['statut']);
    try {
        // Vérifier que la commande appartient à l'artisan
        $check_order = $db->prepare("
            SELECT c.id 
            FROM commandes c
            JOIN commande_items ci ON c.id = ci.commande_id
            JOIN produits p ON ci.produit_id = p.id
            WHERE c.id = ? AND p.artisan_id = ?
        ");
        $check_order->execute([$id, $artisan_id]);
        
        if ($check_order->fetch()) {
            $stmt = $db->prepare("UPDATE commandes SET statut = ? WHERE id = ?");
            $stmt->execute([$_POST['statut'], $id]);
            
            $_SESSION['success'] = "Statut de la commande mis à jour";
            header("Location: gestion-commandes.php?action=view&id=$id");
            exit();
        } else {
            $_SESSION['error'] = "Commande introuvable ou non autorisée";
        }
    } catch(PDOException $e) {
        error_log("Error updating status: " . $e->getMessage());
        $_SESSION['error'] = "Erreur lors de la mise à jour: " . $e->getMessage();
    }
}

// Suppression de commande
if ($action === 'delete' && $id) {
    try {
        // Vérifier que la commande existe et appartient à l'artisan
        $check_order = $db->prepare("
            SELECT c.id, c.statut 
            FROM commandes c
            JOIN commande_items ci ON c.id = ci.commande_id
            JOIN produits p ON ci.produit_id = p.id
            WHERE c.id = ? AND p.artisan_id = ?
            LIMIT 1
        ");
        $check_order->execute([$id, $artisan_id]);
        $order_info = $check_order->fetch(PDO::FETCH_ASSOC);
        
        if ($order_info) {
            // Empêcher la suppression des commandes livrées
            if ($order_info['statut'] === 'livrée') {
                $_SESSION['error'] = "Impossible de supprimer une commande livrée. Changez d'abord le statut.";
                header("Location: gestion-commandes.php");
                exit();
            }
            
            // Commencer la transaction
            $db->beginTransaction();
            
            try {
                // Supprimer d'abord les items de la commande pour cet artisan
                $delete_items = $db->prepare("
                    DELETE ci FROM commande_items ci
                    JOIN produits p ON ci.produit_id = p.id
                    WHERE ci.commande_id = ? AND p.artisan_id = ?
                ");
                $delete_items->execute([$id, $artisan_id]);
                
                // Vérifier s'il reste des items dans la commande
                $check_remaining = $db->prepare("SELECT COUNT(*) FROM commande_items WHERE commande_id = ?");
                $check_remaining->execute([$id]);
                
                if ($check_remaining->fetchColumn() == 0) {
                    // Supprimer la commande si elle ne contient plus d'items
                    $delete_order = $db->prepare("DELETE FROM commandes WHERE id = ?");
                    $delete_order->execute([$id]);
                    $_SESSION['success'] = "Commande #$id supprimée avec succès";
                } else {
                    // Recalculer le total de la commande
                    $recalculate_total = $db->prepare("
                        UPDATE commandes 
                        SET total = (
                            SELECT COALESCE(SUM(prix_unitaire * quantite), 0) 
                            FROM commande_items 
                            WHERE commande_id = ?
                        ) 
                        WHERE id = ?
                    ");
                    $recalculate_total->execute([$id, $id]);
                    $_SESSION['success'] = "Articles de la commande #$id supprimés avec succès";
                }
                
                // Valider la transaction
                $db->commit();
                
                header("Location: gestion-commandes.php");
                exit();
            } catch (Exception $e) {
                // Annuler la transaction en cas d'erreur
                $db->rollBack();
                throw $e;
            }
        } else {
            $_SESSION['error'] = "Commande introuvable ou non autorisée";
            header("Location: gestion-commandes.php");
            exit();
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = "Erreur lors de la suppression: " . $e->getMessage();
        error_log("Order delete error: " . $e->getMessage() . " for order ID: " . $id);
        header("Location: gestion-commandes.php");
        exit();
    }
}

// Modification de commande
if ($action === 'edit' && $id) {
    // Debug
    error_log("Edit action triggered for order ID: $id");
    
    // Récupérer les données de la commande pour l'édition
    try {
        $order = $db->prepare("
            SELECT DISTINCT c.*, u.username, u.email, u.telephone 
            FROM commandes c
            JOIN commande_items ci ON c.id = ci.commande_id
            JOIN produits p ON ci.produit_id = p.id
            JOIN users u ON c.user_id = u.id
            WHERE c.id = ? AND p.artisan_id = ?
        ");
        $order->execute([$id, $artisan_id]);
        $order = $order->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            error_log("Order found for editing: " . json_encode($order));
            
            $order_items = $db->prepare("
                SELECT ci.*, p.nom, p.image_principale, p.prix as prix_actuel
                FROM commande_items ci 
                JOIN produits p ON ci.produit_id = p.id 
                WHERE ci.commande_id = ? AND p.artisan_id = ?
            ");
            $order_items->execute([$id, $artisan_id]);
            $order_items = $order_items->fetchAll(PDO::FETCH_ASSOC);
            
            error_log("Order items found: " . count($order_items));
        } else {
            error_log("Order not found for ID: $id");
            $_SESSION['error'] = "Commande introuvable ou non autorisée";
            header("Location: gestion-commandes.php");
            exit();
        }
    } catch(PDOException $e) {
        error_log("Database error in edit action: " . $e->getMessage());
        $_SESSION['error'] = "Erreur lors de la récupération de la commande: " . $e->getMessage();
        header("Location: gestion-commandes.php");
        exit();
    }
}

// Traitement de la modification
if ($action === 'update_order' && $id && $_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("Update order action triggered for order ID: $id");
    error_log("POST data: " . print_r($_POST, true));
    
    try {
        // Validation des données
        $adresse_livraison = trim($_POST['adresse_livraison'] ?? '');
        $methode_paiement = trim($_POST['methode_paiement'] ?? '');
        $statut = trim($_POST['statut'] ?? '');
        
        error_log("Validated data - Address: '$adresse_livraison', Payment: '$methode_paiement', Status: '$statut'");
        
        if (empty($adresse_livraison) || empty($methode_paiement) || empty($statut)) {
            throw new Exception("Tous les champs sont obligatoires");
        }
        
        // Vérifier que la commande appartient à l'artisan
        $check_order = $db->prepare("
            SELECT c.id 
            FROM commandes c
            JOIN commande_items ci ON c.id = ci.commande_id
            JOIN produits p ON ci.produit_id = p.id
            WHERE c.id = ? AND p.artisan_id = ?
        ");
        $check_order->execute([$id, $artisan_id]);
        
        if (!$check_order->fetch()) {
            throw new Exception("Commande introuvable ou non autorisée");
        }
        
        // Mise à jour de la commande
        $stmt = $db->prepare("
            UPDATE commandes 
            SET adresse_livraison = ?, methode_paiement = ?, statut = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $result = $stmt->execute([$adresse_livraison, $methode_paiement, $statut, $id]);
        
        if (!$result) {
            throw new Exception("Erreur lors de la mise à jour de la commande");
        }
        
        error_log("Order $id updated successfully");
        
        // Mise à jour des quantités des produits si fournies
        if (isset($_POST['quantities']) && is_array($_POST['quantities'])) {
            error_log("Updating quantities: " . print_r($_POST['quantities'], true));
            foreach ($_POST['quantities'] as $item_id => $quantity) {
                if (is_numeric($quantity) && $quantity > 0) {
                    $update_item = $db->prepare("
                        UPDATE commande_items 
                        SET quantite = ? 
                        WHERE id = ? AND commande_id = ?
                    ");
                    
                    $update_result = $update_item->execute([$quantity, $item_id, $id]);
                    error_log("Updated item $item_id to quantity $quantity: " . ($update_result ? 'success' : 'failed'));
                }
            }
        }
        
        // Recalculer le total
        $recalculate_total = $db->prepare("
            UPDATE commandes 
            SET total = (
                SELECT COALESCE(SUM(prix_unitaire * quantite), 0) 
                FROM commande_items 
                WHERE commande_id = ?
            ) 
            WHERE id = ?
        ");
        $recalculate_result = $recalculate_total->execute([$id, $id]);
        error_log("Recalculated total for order $id: " . ($recalculate_result ? 'success' : 'failed'));
        
        $_SESSION['success'] = "Commande #$id modifiée avec succès";
        error_log("Redirecting to view order $id");
        header("Location: gestion-commandes.php?action=view&id=$id");
        exit();
    } catch(Exception $e) {
        error_log("Error updating order $id: " . $e->getMessage());
        $_SESSION['error'] = "Erreur lors de la modification: " . $e->getMessage();
        header("Location: gestion-commandes.php?action=edit&id=$id");
        exit();
    }
}

// Base query for orders
$query = "
    SELECT DISTINCT c.*, u.username 
    FROM commandes c
    JOIN commande_items ci ON c.id = ci.commande_id
    JOIN produits p ON ci.produit_id = p.id
    JOIN users u ON c.user_id = u.id
    WHERE p.artisan_id = ?
";

// Add conditions based on filters
$conditions = [];
$params = [$artisan_id];

if (!empty($search)) {
    $conditions[] = "(u.username LIKE ? OR c.id LIKE ? OR c.adresse_livraison LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($status_filter)) {
    $conditions[] = "c.statut = ?";
    $params[] = $status_filter;
}

if (!empty($date_from)) {
    $conditions[] = "c.created_at >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $conditions[] = "c.created_at <= ?";
    $params[] = $date_to . ' 23:59:59';
}

// Combine conditions
if (!empty($conditions)) {
    $query .= " AND " . implode(" AND ", $conditions);
}

// Add sorting
$query .= " ORDER BY c.created_at DESC";

// Récupération des commandes
try {
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $orders = [];
    $_SESSION['error'] = "Erreur lors de la récupération des commandes: " . $e->getMessage();
}

// Récupération d'une commande spécifique pour la vue
$view_order = null;
$view_order_items = null;
if ($action === 'view' && $id) {
    try {
        $view_order = $db->prepare("
            SELECT DISTINCT c.*, u.username, u.email, u.telephone 
            FROM commandes c
            JOIN commande_items ci ON c.id = ci.commande_id
            JOIN produits p ON ci.produit_id = p.id
            JOIN users u ON c.user_id = u.id
            WHERE c.id = ? AND p.artisan_id = ?
        ");
        $view_order->execute([$id, $artisan_id]);
        $view_order = $view_order->fetch(PDO::FETCH_ASSOC);
        
        if ($view_order) {
            $view_order_items = $db->prepare("
                SELECT ci.*, p.nom, p.image_principale 
                FROM commande_items ci 
                JOIN produits p ON ci.produit_id = p.id 
                WHERE ci.commande_id = ? AND p.artisan_id = ?
            ");
            $view_order_items->execute([$id, $artisan_id]);
            $view_order_items = $view_order_items->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch(PDOException $e) {
        $_SESSION['error'] = "Erreur lors de la récupération de la commande: " . $e->getMessage();
    }
}

include '../../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Gestion des Commandes | Artisan</title>
    <style>
        :root {
            --primary-color: #4361ee;
            --secondary-color: #3f37c9;
            --success-color: #4cc9f0;
            --info-color: #4895ef;
            --warning-color: #f8961e;
            --danger-color: #f72585;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --border-radius: 0.375rem;
            --box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f5f7fa;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .card {
            border: none;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            transition: var(--transition);
            margin-bottom: 1.5rem;
            background-color: white;
        }

        .card:hover {
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        }

        .card-header {
            background-color: var(--primary-color);
            color: white;
            border-bottom: none;
            padding: 1rem 1.25rem;
            border-radius: var(--border-radius) var(--border-radius) 0 0 !important;
            font-weight: 600;
        }

        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            border-radius: var(--border-radius);
        }

        .table {
            width: 100%;
            margin-bottom: 1rem;
            color: #212529;
            border-collapse: collapse;
            background-color: white;
        }

        .table-striped tbody tr:nth-of-type(odd) {
            background-color: rgba(0, 0, 0, 0.02);
        }

        .table-hover tbody tr:hover {
            background-color: rgba(0, 0, 0, 0.075);
        }

        .table th, .table td {
            padding: 0.75rem;
            vertical-align: top;
            border-top: 1px solid #dee2e6;
        }

        .table thead th {
            vertical-align: bottom;
            border-bottom: 2px solid #dee2e6;
            background-color: #f8f9fa;
            color: #495057;
            font-weight: 600;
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
            transition: var(--transition);
        }

        .badge-warning {
            color: #212529;
            background-color: #ffc107;
        }

        .badge-info {
            color: #fff;
            background-color: #17a2b8;
        }

        .badge-primary {
            color: #fff;
            background-color: var(--primary-color);
        }

        .badge-success {
            color: #fff;
            background-color: #28a745;
        }

        .badge-danger {
            color: #fff;
            background-color: #dc3545;
        }

        .btn {
            display: inline-block;
            font-weight: 400;
            text-align: center;
            white-space: nowrap;
            vertical-align: middle;
            user-select: none;
            border: 1px solid transparent;
            padding: 0.375rem 0.75rem;
            font-size: 1rem;
            line-height: 1.5;
            border-radius: var(--border-radius);
            transition: var(--transition);
            cursor: pointer;
        }

        .btn-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
            line-height: 1.5;
            border-radius: 0.2rem;
        }

        .btn-primary {
            color: #fff;
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .btn-primary:hover {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
            transform: translateY(-1px);
        }

        .btn-secondary {
            color: #fff;
            background-color: #6c757d;
            border-color: #6c757d;
        }

        .btn-secondary:hover {
            background-color: #5a6268;
            border-color: #545b62;
            transform: translateY(-1px);
        }

        .btn-info {
            color: #fff;
            background-color: var(--info-color);
            border-color: var(--info-color);
        }

        .btn-info:hover {
            background-color: #3d7dd8;
            border-color: #3d7dd8;
            transform: translateY(-1px);
        }

        .form-control {
            display: block;
            width: 100%;
            padding: 0.375rem 0.75rem;
            font-size: 1rem;
            line-height: 1.5;
            color: #495057;
            background-color: #fff;
            background-clip: padding-box;
            border: 1px solid #ced4da;
            border-radius: var(--border-radius);
            transition: var(--transition);
        }

        .form-control:focus {
            color: #495057;
            background-color: #fff;
            border-color: #80bdff;
            outline: 0;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }

        .alert {
            position: relative;
            padding: 0.75rem 1.25rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            border-radius: var(--border-radius);
        }

        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }

        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }

        .status-form {
            background-color: #f8f9fa;
            padding: 1.5rem;
            border-radius: var(--border-radius);
        }

        .product-img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 4px;
            margin-right: 10px;
        }

        .clickable-row {
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .clickable-row:hover {
            background-color: rgba(67, 97, 238, 0.05) !important;
        }

        .delivered-order {
            background-color: rgba(40, 167, 69, 0.02);
            border-left: 3px solid #28a745;
        }

        .delivered-order:hover {
            background-color: rgba(40, 167, 69, 0.08) !important;
        }

        .delivered-order .btn-secondary {
            position: relative;
        }

        .delivered-order .btn-secondary::before {
            content: '🔒';
            position: absolute;
            top: -5px;
            right: -5px;
            background: #6c757d;
            color: white;
            border-radius: 50%;
            width: 16px;
            height: 16px;
            font-size: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .spinner {
            display: none;
            width: 2rem;
            height: 2rem;
            border: 0.25em solid rgba(67, 97, 238, 0.2);
            border-left-color: var(--primary-color);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        .badge {
            animation: pulse 2s infinite;
        }

        .badge:hover {
            animation: none;
            transform: scale(1.1);
        }

        @media (max-width: 768px) {
            .card-body {
                padding: 1rem;
            }
            
            .table th, .table td {
                padding: 0.5rem;
                font-size: 0.875rem;
            }
            
            .btn {
                padding: 0.25rem 0.5rem;
                font-size: 0.875rem;
            }
            
            .form-row {
                flex-direction: column;
            }
            
            .form-group {
                margin-bottom: 0.75rem;
            }
            
            .form-group.col-md-1.align-self-end {
                align-self: flex-start !important;
                margin-top: 0.5rem;
            }
            
            .container {
                padding: 10px;
            }
        }

        h2 {
            color: var(--dark-color);
            margin-bottom: 1.5rem;
            font-weight: 600;
            position: relative;
            padding-bottom: 10px;
        }

        h2::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            width: 60px;
            height: 3px;
            background-color: var(--primary-color);
        }

        .filter-card {
            background-color: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            margin-bottom: 20px;
        }

        .filter-header {
            background-color: #f8f9fa;
            padding: 10px 15px;
            border-bottom: 1px solid #eee;
            font-weight: 600;
            border-radius: var(--border-radius) var(--border-radius) 0 0;
        }

        .filter-body {
            padding: 15px;
        }

        .order-summary {
            background-color: white;
            border-radius: var(--border-radius);
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: var(--box-shadow);
        }

        .order-summary-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #eee;
        }

        .order-summary-item:last-child {
            border-bottom: none;
            font-weight: 600;
            font-size: 1.1em;
        }

        /* Enhanced Order Detail Styles */
        .order-detail-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .order-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-bottom: 2rem;
            color: white;
            box-shadow: var(--box-shadow);
        }

        .order-header-content {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .order-title h1 {
            margin: 0;
            font-size: 2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .order-status-badge {
            margin-top: 0.5rem;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .status-pending {
            background: rgba(255, 193, 7, 0.9);
            color: #212529;
        }

        .status-paid {
            background: rgba(67, 97, 238, 0.9);
            color: white;
        }

        .status-shipped {
            background: rgba(72, 149, 239, 0.9);
            color: white;
        }

        .status-delivered {
            background: rgba(40, 167, 69, 0.9);
            color: white;
        }

        .status-cancelled {
            background: rgba(220, 53, 69, 0.9);
            color: white;
        }

        .order-meta {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.95rem;
            opacity: 0.9;
        }

        .order-content-grid {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 2rem;
            align-items: start;
        }

        .order-main-content {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .content-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            transition: var(--transition);
        }

        .content-card:hover {
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        }

        .card-header-modern {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 1.25rem;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .card-header-modern h2, .card-header-modern h3 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--dark-color);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .item-count {
            background: var(--primary-color);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .products-list {
            padding: 1.5rem;
        }

        .product-item {
            display: grid;
            grid-template-columns: 80px 1fr auto;
            gap: 1rem;
            padding: 1rem;
            border: 1px solid #e9ecef;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            transition: var(--transition);
            align-items: center;
        }

        .product-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.1);
        }

        .product-item:last-child {
            margin-bottom: 0;
        }

        .product-image img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: var(--border-radius);
            border: 1px solid #dee2e6;
        }

        .product-placeholder {
            width: 80px;
            height: 80px;
            background: #f8f9fa;
            border: 2px dashed #dee2e6;
            border-radius: var(--border-radius);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6c757d;
            font-size: 1.5rem;
        }

        .product-name {
            margin: 0 0 0.5rem 0;
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .product-meta {
            display: flex;
            gap: 1rem;
            font-size: 0.9rem;
            color: #6c757d;
        }

        .product-price {
            font-weight: 600;
            color: var(--primary-color);
        }

        .product-total {
            text-align: right;
        }

        .total-amount {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--dark-color);
        }

        .order-summary-modern {
            background: #f8f9fa;
            padding: 1.5rem;
            border-top: 1px solid #dee2e6;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.5rem 0;
            font-size: 0.95rem;
        }

        .total-row {
            border-top: 2px solid #dee2e6;
            margin-top: 0.5rem;
            padding-top: 1rem;
            font-size: 1.1rem;
            font-weight: 700;
        }

        .total-amount-large {
            color: var(--primary-color);
            font-size: 1.3rem;
        }

        .customer-info-grid, .shipping-info {
            padding: 1.5rem;
        }

        .info-item, .shipping-method, .shipping-address {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 1rem 0;
            border-bottom: 1px solid #f1f3f4;
        }

        .info-item:last-child, .shipping-address {
            border-bottom: none;
        }

        .info-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-weight: 600;
            color: #495057;
            min-width: 120px;
        }

        .info-value {
            text-align: right;
            color: var(--dark-color);
        }

        .info-value a {
            color: var(--primary-color);
            text-decoration: none;
            transition: var(--transition);
        }

        .info-value a:hover {
            text-decoration: underline;
        }

        .address-text {
            text-align: left;
            line-height: 1.6;
        }

        .order-sidebar {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .sidebar-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            transition: var(--transition);
        }

        .sidebar-card:hover {
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        }

        .status-form-modern {
            padding: 1.5rem;
        }

        .form-group-modern {
            margin-bottom: 1rem;
        }

        .form-control-modern {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: var(--transition);
            background: white;
        }

        .form-control-modern:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(67, 97, 238, 0.25);
        }

        .btn-modern {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--border-radius);
            font-size: 1rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: var(--transition);
            width: 100%;
        }

        .btn-primary-modern {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            color: white;
        }

        .btn-primary-modern:hover {
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(67, 97, 238, 0.3);
        }

        .btn-secondary-modern {
            background: #6c757d;
            color: white;
        }

        .btn-secondary-modern:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }

        .btn-outline-modern {
            background: transparent;
            color: var(--primary-color);
            border: 2px solid var(--primary-color);
        }

        .btn-outline-modern:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
        }

        .btn-danger-modern {
            background: linear-gradient(135deg, var(--danger-color) 0%, #c82333 100%);
            color: white;
        }

        .btn-danger-modern:hover {
            background: linear-gradient(135deg, #c82333 0%, #a71e2a 100%);
            transform: translateY(-2px);
            box-shadow: 0 0.5rem 1rem rgba(220, 53, 69, 0.3);
        }

        .timeline {
            padding: 1.5rem;
        }

        .timeline-item {
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 1rem 0;
            position: relative;
            opacity: 0.5;
            transition: var(--transition);
        }

        .timeline-item.active {
            opacity: 1;
        }

        .timeline-item:not(:last-child)::after {
            content: '';
            position: absolute;
            left: 1.25rem;
            top: 3rem;
            bottom: -1rem;
            width: 2px;
            background: #e9ecef;
        }

        .timeline-item.active:not(:last-child)::after {
            background: var(--primary-color);
        }

        .timeline-icon {
            width: 2.5rem;
            height: 2.5rem;
            background: #e9ecef;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6c757d;
            flex-shrink: 0;
            transition: var(--transition);
        }

        .timeline-item.active .timeline-icon {
            background: var(--primary-color);
            color: white;
        }

        .timeline-content h4 {
            margin: 0 0 0.25rem 0;
            font-size: 1rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .timeline-content p {
            margin: 0;
            font-size: 0.9rem;
            color: #6c757d;
        }

        .actions-list {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .order-content-grid {
                grid-template-columns: 1fr 300px;
                gap: 1.5rem;
            }
        }

        @media (max-width: 992px) {
            .order-content-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .order-sidebar {
                order: -1;
            }

            .order-header-content {
                flex-direction: column;
                align-items: flex-start;
            }

            .order-title h1 {
                font-size: 1.75rem;
            }
        }

        @media (max-width: 768px) {
            .order-detail-container {
                padding: 15px;
            }

            .order-header {
                padding: 1.5rem;
            }

            .product-item {
                grid-template-columns: 60px 1fr auto;
                gap: 0.75rem;
                padding: 0.75rem;
            }

            .product-image img, .product-placeholder {
                width: 60px;
                height: 60px;
            }

            .product-name {
                font-size: 1rem;
            }

            .product-meta {
                flex-direction: column;
                gap: 0.25rem;
            }

            .info-item, .shipping-method, .shipping-address {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .info-value {
                text-align: left;
            }

            .timeline-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .timeline-item:not(:last-child)::after {
                left: 1.25rem;
                top: 2.5rem;
            }
        }

        @media (max-width: 480px) {
            .order-header {
                padding: 1rem;
            }

            .order-title h1 {
                font-size: 1.5rem;
            }

            .status-badge {
                font-size: 0.8rem;
                padding: 0.4rem 0.8rem;
            }

            .card-header-modern {
                padding: 1rem;
            }

            .card-header-modern h2, .card-header-modern h3 {
                font-size: 1.1rem;
            }

            .products-list, .customer-info-grid, .shipping-info {
                padding: 1rem;
            }

            .timeline, .actions-list {
                padding: 1rem;
            }
        }

        /* Print Styles */
        @media print {
            .order-header {
                background: white !important;
                color: black !important;
                box-shadow: none !important;
            }

            .status-badge {
                background: #f8f9fa !important;
                color: black !important;
                border: 1px solid #dee2e6 !important;
            }

            .content-card, .sidebar-card {
                box-shadow: none !important;
                border: 1px solid #dee2e6 !important;
            }

            .btn-modern {
                display: none !important;
            }

            .order-sidebar {
                display: none !important;
            }

            .order-content-grid {
                grid-template-columns: 1fr !important;
            }
        }

        /* Action Buttons Styles */
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            justify-content: center;
        }

        .action-buttons .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            padding: 0;
            border-radius: 6px;
            transition: var(--transition);
            text-decoration: none;
        }

        .action-buttons .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        }

        .action-buttons .btn-info {
            background: var(--info-color);
            border-color: var(--info-color);
            color: white;
        }

        .action-buttons .btn-info:hover {
            background: #3d7dd8;
            border-color: #3d7dd8;
        }

        .action-buttons .btn-warning {
            background: var(--warning-color);
            border-color: var(--warning-color);
            color: white;
        }

        .action-buttons .btn-warning:hover {
            background: #e0850e;
            border-color: #e0850e;
        }

        .action-buttons .btn-danger {
            background: var(--danger-color);
            border-color: var(--danger-color);
            color: white;
        }

        .action-buttons .btn-danger:hover {
            background: #e01b5b;
            border-color: #e01b5b;
        }

        /* Delete Confirmation Modal */
        .delete-modal {
            display: none;
            position: fixed;
            z-index: 9999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }

        .delete-modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .delete-modal-header {
            background: linear-gradient(135deg, #dc3545, #c82333);
            color: white;
            padding: 1.5rem;
            border-radius: 12px 12px 0 0;
            text-align: center;
        }

        .delete-modal-header i {
            font-size: 2rem;
            margin-bottom: 0.5rem;
            display: block;
        }

        .delete-modal-header h3 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
        }

        .delete-modal-body {
            padding: 2rem;
            text-align: center;
        }

        .delete-modal-body p {
            margin-bottom: 1.5rem;
            font-size: 1.1rem;
            color: #495057;
        }

        .warning-message {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 1.5rem;
            margin-top: 1rem;
            text-align: left;
        }

        .warning-message i {
            color: #856404;
            font-size: 1.2rem;
            margin-right: 0.5rem;
        }

        .warning-message p {
            color: #856404;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .warning-message ul {
            margin: 0;
            padding-left: 1.5rem;
            color: #856404;
        }

        .warning-message li {
            margin-bottom: 0.25rem;
        }

        .delete-modal-footer {
            padding: 1.5rem;
            text-align: center;
            border-top: 1px solid #dee2e6;
            display: flex;
            gap: 1rem;
            justify-content: center;
        }

        .delete-modal-footer .btn {
            min-width: 120px;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .delete-modal-footer .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        /* Edit Order Styles */
        .edit-order-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }

        .edit-header {
            background: linear-gradient(135deg, var(--warning-color) 0%, #e0850e 100%);
            border-radius: var(--border-radius);
            padding: 2rem;
            margin-bottom: 2rem;
            color: white;
            box-shadow: var(--box-shadow);
        }

        .edit-header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .edit-title h1 {
            margin: 0 0 0.5rem 0;
            font-size: 2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .edit-subtitle {
            margin: 0;
            opacity: 0.9;
            font-size: 1.1rem;
        }

        .edit-content-grid {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 2rem;
            align-items: start;
        }

        .edit-main-content {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .edit-section {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            overflow: hidden;
            transition: var(--transition);
        }

        .edit-section:hover {
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175);
        }

        .edit-form-content {
            padding: 1.5rem;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .form-group-modern {
            margin-bottom: 1.5rem;
        }

        .form-group-modern label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .form-control-modern {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e9ecef;
            border-radius: var(--border-radius);
            font-size: 1rem;
            transition: var(--transition);
            background: white;
        }

        .form-control-modern:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.2rem rgba(67, 97, 238, 0.25);
        }

        .form-control-modern[type="number"] {
            width: 100px;
        }

        .products-edit-list {
            padding: 1.5rem;
        }

        .product-edit-item {
            display: grid;
            grid-template-columns: 80px 1fr auto;
            gap: 1rem;
            padding: 1rem;
            border: 1px solid #e9ecef;
            border-radius: var(--border-radius);
            margin-bottom: 1rem;
            transition: var(--transition);
            align-items: center;
        }

        .product-edit-item:hover {
            border-color: var(--primary-color);
            box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.1);
        }

        .product-edit-image img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: var(--border-radius);
            border: 1px solid #dee2e6;
        }

        .product-edit-details h3 {
            margin: 0 0 0.5rem 0;
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--dark-color);
        }

        .product-edit-meta {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .price-info {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .price-label {
            color: #6c757d;
        }

        .quantity-edit {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .quantity-edit label {
            margin: 0;
            font-size: 0.9rem;
            color: #6c757d;
        }

        .quantity-input {
            width: 80px !important;
            text-align: center;
        }

        .product-edit-total {
            text-align: right;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.25rem;
        }

        .total-label {
            font-size: 0.8rem;
            color: #6c757d;
        }

        .edit-sidebar {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }

        .customer-info-display {
            padding: 1.5rem;
        }

        .info-display-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 0;
            border-bottom: 1px solid #f1f3f4;
        }

        .info-display-item:last-child {
            border-bottom: none;
        }

        .form-actions {
            padding: 1.5rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        /* Responsive Design for Edit Form */
        @media (max-width: 1200px) {
            .edit-content-grid {
                grid-template-columns: 1fr 300px;
                gap: 1.5rem;
            }
        }

        @media (max-width: 992px) {
            .edit-content-grid {
                grid-template-columns: 1fr;
                gap: 1.5rem;
            }

            .edit-sidebar {
                order: -1;
            }

            .edit-header-content {
                flex-direction: column;
                align-items: flex-start;
            }

            .edit-title h1 {
                font-size: 1.75rem;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .order-edit-container {
                padding: 15px;
            }

            .edit-header {
                padding: 1.5rem;
            }

            .product-edit-item {
                grid-template-columns: 60px 1fr auto;
                gap: 0.75rem;
                padding: 0.75rem;
            }

            .product-edit-image img {
                width: 60px;
                height: 60px;
            }

            .product-edit-meta {
                flex-direction: column;
                gap: 0.25rem;
            }

            .quantity-edit {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.25rem;
            }

            .quantity-input {
                width: 100% !important;
            }
        }

        /* Notification styles */
        .notification-content {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .notification-content i {
            font-size: 1.2rem;
        }

        /* Animation styles */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.6s ease-out forwards;
        }

        /* Enhanced button styles */
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .action-buttons .btn {
            transition: all 0.3s ease;
            border: none;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
        }

        .action-buttons .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .action-buttons .btn-info {
            background: var(--info-color);
            color: white;
        }

        .action-buttons .btn-info:hover {
            background: #138496;
        }

        .action-buttons .btn-warning {
            background: var(--warning-color);
            color: white;
        }

        .action-buttons .btn-warning:hover {
            background: #e0a800;
        }

        .action-buttons .btn-danger {
            background: var(--danger-color);
            color: white;
        }

        .action-buttons .btn-danger:hover {
            background: #e01b5b;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <h2>Gestion des Commandes</h2>
    
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><?= $_SESSION['success'] ?></div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><?= $_SESSION['error'] ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
    
    <?php if ($action === 'list'): ?>
        <!-- Search and Filter Form -->
        <div class="filter-card">
            <div class="filter-header">
                Filtres de recherche
            </div>
            <div class="filter-body">
                <form method="GET" action="gestion-commandes.php">
                    <input type="hidden" name="action" value="list">
                    
                    <div class="form-row">
                        <div class="form-group col-md-3">
                            <label for="search">Recherche</label>
                            <input type="text" class="form-control" id="search" name="search" 
                                   placeholder="ID, Client, Adresse..." value="<?= htmlspecialchars($search) ?>">
                        </div>
                        
                        <div class="form-group col-md-2">
                            <label for="status">Statut</label>
                            <select class="form-control" id="status" name="status">
                                <option value="">Tous</option>
                                <option value="en attente" <?= $status_filter === 'en attente' ? 'selected' : '' ?>>En attente</option>
                                <option value="payée" <?= $status_filter === 'payée' ? 'selected' : '' ?>>Payée</option>
                                <option value="expédiée" <?= $status_filter === 'expédiée' ? 'selected' : '' ?>>Expédiée</option>
                                <option value="livrée" <?= $status_filter === 'livrée' ? 'selected' : '' ?>>Livrée</option>
                                <option value="annulée" <?= $status_filter === 'annulée' ? 'selected' : '' ?>>Annulée</option>
                            </select>
                        </div>
                        
                        <div class="form-group col-md-3">
                            <label for="date_from">Date de début</label>
                            <input type="date" class="form-control" id="date_from" name="date_from" 
                                   value="<?= htmlspecialchars($date_from) ?>">
                        </div>
                        
                        <div class="form-group col-md-3">
                            <label for="date_to">Date de fin</label>
                            <input type="date" class="form-control" id="date_to" name="date_to" 
                                   value="<?= htmlspecialchars($date_to) ?>">
                        </div>
                        
                        <div class="form-group col-md-1 align-self-end">
                            <button type="submit" class="btn btn-primary btn-block">Filtrer</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Orders Table -->
        <div class="table-responsive">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Client</th>
                        <th>Total</th>
                        <th>Statut</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="6" class="text-center">Aucune commande trouvée</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                        <tr class="clickable-row <?= $order['statut'] === 'livrée' ? 'delivered-order' : '' ?>" data-href="gestion-commandes.php?action=view&id=<?= $order['id'] ?>">
                            <td><?= htmlspecialchars($order['id']) ?></td>
                            <td><?= htmlspecialchars($order['username']) ?></td>
                            <td><?= number_format($order['total'], 2) ?> DHs</td>
                            <td>
                                <span class="badge badge-<?= 
                                    $order['statut'] === 'en attente' ? 'warning' : 
                                    ($order['statut'] === 'payée' ? 'info' : 
                                    ($order['statut'] === 'expédiée' ? 'primary' : 
                                    ($order['statut'] === 'livrée' ? 'success' : 'danger'))) 
                                ?>">
                                    <?= htmlspecialchars($order['statut']) ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="gestion-commandes.php?action=view&id=<?= $order['id'] ?>" class="btn btn-sm btn-info" title="Voir les détails">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="gestion-commandes.php?action=edit&id=<?= $order['id'] ?>" class="btn btn-sm btn-warning" title="Modifier">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <?php if ($order['statut'] === 'livrée'): ?>
                                        <button type="button" class="btn btn-sm btn-secondary" 
                                                title="Commande livrée - Changez le statut pour pouvoir supprimer"
                                                disabled style="opacity: 0.6; cursor: not-allowed;">
                                            <i class="fas fa-lock"></i>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-danger delete-order-btn" 
                                                data-order-id="<?= $order['id'] ?>" 
                                                data-order-number="<?= $order['id'] ?>"
                                                title="Supprimer la commande">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    
    <?php elseif ($action === 'view' && $view_order): ?>
        <!-- Enhanced Order Detail View -->
        <div class="order-detail-container">
            <!-- Order Header -->
            <div class="order-header">
                <div class="order-header-content">
                    <div class="order-title">
                        <h1><i class="fas fa-receipt"></i> Commande #<?= htmlspecialchars($view_order['id']) ?></h1>
                        <div class="order-status-badge">
                            <span class="status-badge status-<?= 
                                $view_order['statut'] === 'en attente' ? 'pending' : 
                                ($view_order['statut'] === 'payée' ? 'paid' : 
                                ($view_order['statut'] === 'expédiée' ? 'shipped' : 
                                ($view_order['statut'] === 'livrée' ? 'delivered' : 'cancelled'))) 
                            ?>">
                                <i class="fas fa-<?= 
                                    $view_order['statut'] === 'en attente' ? 'clock' : 
                                    ($view_order['statut'] === 'payée' ? 'check-circle' : 
                                    ($view_order['statut'] === 'expédiée' ? 'truck' : 
                                    ($view_order['statut'] === 'livrée' ? 'home' : 'times-circle'))) 
                                ?>"></i>
                                <?= htmlspecialchars($view_order['statut']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="order-meta">
                        <div class="meta-item">
                            <i class="fas fa-calendar-alt"></i>
                            <span>Créée le <?= date('d/m/Y à H:i', strtotime($view_order['created_at'])) ?></span>
                        </div>
                        <div class="meta-item">
                            <i class="fas fa-euro-sign"></i>
                            <span>Total: <?= number_format($view_order['total'], 2) ?> DHs</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="order-content-grid">
                <!-- Main Content -->
                <div class="order-main-content">
                    <!-- Products Section -->
                    <div class="content-card products-section">
                        <div class="card-header-modern">
                            <h2><i class="fas fa-boxes"></i> Produits commandés</h2>
                            <span class="item-count"><?= count($view_order_items) ?> article(s)</span>
                        </div>
                        <div class="products-list">
                            <?php foreach ($view_order_items as $item): ?>
                            <div class="product-item">
                                <div class="product-image">
                                    <?php if (!empty($item['image_principale'])): ?>
                                        <img src="/artisan-ecommerce/images/uploads/<?= htmlspecialchars($item['image_principale']) ?>" alt="<?= htmlspecialchars($item['nom']) ?>">
                                    <?php else: ?>
                                        <div class="product-placeholder">
                                            <i class="fas fa-box-open"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="product-details">
                                    <h3 class="product-name"><?= htmlspecialchars($item['nom']) ?></h3>
                                    <div class="product-meta">
                                        <span class="product-price"><?= number_format($item['prix_unitaire'], 2) ?> DHs</span>
                                        <span class="product-quantity">× <?= htmlspecialchars($item['quantite']) ?></span>
                                    </div>
                                </div>
                                <div class="product-total">
                                    <span class="total-amount"><?= number_format($item['prix_unitaire'] * $item['quantite'], 2) ?> DHs</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Order Summary -->
                        <div class="order-summary-modern">
                            <div class="summary-row">
                                <span>Sous-total</span>
                                <span><?= number_format($view_order['total'], 2) ?> DHS</span>
                            </div>
                            <div class="summary-row total-row">
                                <span>Total</span>
                                <span class="total-amount-large"><?= number_format($view_order['total'], 2) ?> DHs</span>
                            </div>
                        </div>
                    </div>

                    <!-- Customer Information -->
                    <div class="content-card customer-section">
                        <div class="card-header-modern">
                            <h2><i class="fas fa-user"></i> Informations client</h2>
                        </div>
                        <div class="customer-info-grid">
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-user-circle"></i>
                                    <span>Nom</span>
                                </div>
                                <div class="info-value"><?= htmlspecialchars($view_order['username']) ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-envelope"></i>
                                    <span>Email</span>
                                </div>
                                <div class="info-value">
                                    <a href="mailto:<?= htmlspecialchars($view_order['email']) ?>"><?= htmlspecialchars($view_order['email']) ?></a>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-phone"></i>
                                    <span>Téléphone</span>
                                </div>
                                <div class="info-value">
                                    <a href="tel:<?= htmlspecialchars($view_order['telephone']) ?>"><?= htmlspecialchars($view_order['telephone']) ?></a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Shipping Information -->
                    <div class="content-card shipping-section">
                        <div class="card-header-modern">
                            <h2><i class="fas fa-truck"></i> Livraison</h2>
                        </div>
                        <div class="shipping-info">
                            <div class="shipping-method">
                                <div class="info-label">
                                    <i class="fas fa-credit-card"></i>
                                    <span>Méthode de paiement</span>
                                </div>
                                <div class="info-value"><?= htmlspecialchars($view_order['methode_paiement']) ?></div>
                            </div>
                            <div class="shipping-address">
                                <div class="info-label">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <span>Adresse de livraison</span>
                                </div>
                                <div class="info-value address-text"><?= nl2br(htmlspecialchars($view_order['adresse_livraison'])) ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="order-sidebar">
                    <!-- Status Update -->
                    <div class="sidebar-card status-card">
                        <div class="card-header-modern">
                            <h3><i class="fas fa-sync-alt"></i> Mettre à jour le statut</h3>
                        </div>
                        <form method="POST" action="gestion-commandes.php?action=update_status&id=<?= $view_order['id'] ?>" class="status-form-modern">
                            <div class="form-group-modern">
                                <select name="statut" class="form-control-modern" id="statusSelect">
                                    <option value="en attente" <?= $view_order['statut'] === 'en attente' ? 'selected' : '' ?>>En attente</option>
                                    <option value="payée" <?= $view_order['statut'] === 'payée' ? 'selected' : '' ?>>Payée</option>
                                    <option value="expédiée" <?= $view_order['statut'] === 'expédiée' ? 'selected' : '' ?>>Expédiée</option>
                                    <option value="livrée" <?= $view_order['statut'] === 'livrée' ? 'selected' : '' ?>>Livrée</option>
                                    <option value="annulée" <?= $view_order['statut'] === 'annulée' ? 'selected' : '' ?>>Annulée</option>
                                </select>
                            </div>
                            <?php if ($view_order['statut'] === 'livrée'): ?>
                                <div style="margin: 10px 0; padding: 8px; background: #fff3cd; border-left: 3px solid #ffc107; border-radius: 4px; font-size: 0.9em; color: #856404;">
                                    <i class="fas fa-info-circle" style="margin-right: 5px;"></i>
                                    <strong>Pour supprimer cette commande:</strong> Changez le statut vers "Annulée" ou "En attente", puis utilisez le bouton de suppression.
                                </div>
                            <?php endif; ?>
                            <input type="hidden" name="csrf_token" value="<?= generateCsrfToken() ?>">
                            <button type="submit" class="btn-modern btn-primary-modern" id="updateStatusBtn">
                                <i class="fas fa-save"></i>
                                <span>Mettre à jour</span>
                            </button>
                        </form>
                    </div>

                    <!-- Order Timeline -->
                    <div class="sidebar-card timeline-card">
                        <div class="card-header-modern">
                            <h3><i class="fas fa-history"></i> Historique</h3>
                        </div>
                        <div class="timeline">
                            <div class="timeline-item active">
                                <div class="timeline-icon">
                                    <i class="fas fa-shopping-cart"></i>
                                </div>
                                <div class="timeline-content">
                                    <h4>Commande créée</h4>
                                    <p><?= date('d/m/Y H:i', strtotime($view_order['created_at'])) ?></p>
                                </div>
                            </div>
                            <div class="timeline-item <?= $view_order['statut'] !== 'en attente' ? 'active' : '' ?>">
                                <div class="timeline-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                                <div class="timeline-content">
                                    <h4>Statut actuel</h4>
                                    <p><?= htmlspecialchars($view_order['statut']) ?></p>
                                </div>
                            </div>
                            <div class="timeline-item">
                                <div class="timeline-icon">
                                    <i class="fas fa-home"></i>
                                </div>
                                <div class="timeline-content">
                                    <h4>Livraison</h4>
                                    <p>En cours...</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="sidebar-card actions-card">
                        <div class="card-header-modern">
                            <h3><i class="fas fa-tools"></i> Actions</h3>
                        </div>
                        <div class="actions-list">
                            <a href="gestion-commandes.php" class="btn-modern btn-secondary-modern">
                                <i class="fas fa-arrow-left"></i>
                                <span>Retour à la liste</span>
                            </a>
                            <button class="btn-modern btn-outline-modern" onclick="window.print()">
                                <i class="fas fa-print"></i>
                                <span>Imprimer</span>
                            </button>
                            <button class="btn-modern btn-outline-modern" onclick="exportOrder()">
                                <i class="fas fa-download"></i>
                                <span>Exporter</span>
                            </button>
                            <?php if ($view_order['statut'] === 'livrée'): ?>
                                <button type="button" class="btn-modern btn-secondary-modern" 
                                        title="Commande livrée - Changez le statut pour pouvoir supprimer"
                                        disabled style="opacity: 0.6; cursor: not-allowed;">
                                    <i class="fas fa-lock"></i>
                                    <span>Commande livrée - Non supprimable</span>
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn-modern btn-danger-modern delete-order-btn" 
                                        data-order-id="<?= $view_order['id'] ?>" 
                                        data-order-number="<?= $view_order['id'] ?>">
                                    <i class="fas fa-trash"></i>
                                    <span>Supprimer la commande</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($action === 'edit' && $order): ?>
        <!-- Enhanced Edit Order Form -->
        <div class="edit-order-container">
            <!-- Header Section -->
            <div class="edit-header">
                <div class="edit-header-content">
                    <div class="edit-title">
                        <h1><i class="fas fa-edit"></i> Modifier la Commande #<?= htmlspecialchars($order['id']) ?></h1>
                        <p class="edit-subtitle">Modifiez les informations de la commande et des produits</p>
                    </div>
                </div>
            </div>

            <form method="POST" action="gestion-commandes.php?action=update_order&id=<?= $order['id'] ?>">
                <div class="edit-content-grid">
                    <!-- Main Content -->
                    <div class="edit-main-content">
                        <!-- Order Information Card -->
                        <div class="edit-section">
                            <div class="card-header-modern">
                                <h2><i class="fas fa-info-circle"></i> Informations de la commande</h2>
                                <span class="status-badge status-<?= 
                                    $order['statut'] === 'en attente' ? 'pending' : 
                                    ($order['statut'] === 'payée' ? 'paid' : 
                                    ($order['statut'] === 'expédiée' ? 'shipped' : 
                                    ($order['statut'] === 'livrée' ? 'delivered' : 'cancelled'))) 
                                ?>">
                                    <?= htmlspecialchars($order['statut']) ?>
                                </span>
                            </div>
                            <div class="edit-form-content">
                                <div class="form-row">
                                    <div class="form-group-modern">
                                        <label for="statut">
                                            <i class="fas fa-flag"></i>
                                            Statut de la commande
                                        </label>
                                        <select name="statut" id="statut" class="form-control-modern" required>
                                            <option value="en attente" <?= $order['statut'] === 'en attente' ? 'selected' : '' ?>>En attente</option>
                                            <option value="payée" <?= $order['statut'] === 'payée' ? 'selected' : '' ?>>Payée</option>
                                            <option value="expédiée" <?= $order['statut'] === 'expédiée' ? 'selected' : '' ?>>Expédiée</option>
                                            <option value="livrée" <?= $order['statut'] === 'livrée' ? 'selected' : '' ?>>Livrée</option>
                                            <option value="annulée" <?= $order['statut'] === 'annulée' ? 'selected' : '' ?>>Annulée</option>
                                        </select>
                                        <?php if ($order['statut'] === 'livrée'): ?>
                                            <div style="margin: 10px 0; padding: 8px; background: #fff3cd; border-left: 3px solid #ffc107; border-radius: 4px; font-size: 0.9em; color: #856404;">
                                                <i class="fas fa-info-circle" style="margin-right: 5px;"></i>
                                                <strong>Pour supprimer cette commande:</strong> Changez le statut vers "Annulée" ou "En attente", puis utilisez le bouton de suppression.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="form-group-modern">
                                        <label for="methode_paiement">
                                            <i class="fas fa-credit-card"></i>
                                            Méthode de paiement
                                        </label>
                                        <select name="methode_paiement" id="methode_paiement" class="form-control-modern" required>
                                            <option value="Carte bancaire" <?= $order['methode_paiement'] === 'Carte bancaire' ? 'selected' : '' ?>>Carte bancaire</option>
                                            <option value="PayPal" <?= $order['methode_paiement'] === 'PayPal' ? 'selected' : '' ?>>PayPal</option>
                                            <option value="Espèces" <?= $order['methode_paiement'] === 'Espèces' ? 'selected' : '' ?>>Espèces</option>
                                            <option value="Virement" <?= $order['methode_paiement'] === 'Virement' ? 'selected' : '' ?>>Virement</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group-modern">
                                    <label for="adresse_livraison">
                                        <i class="fas fa-map-marker-alt"></i>
                                        Adresse de livraison
                                    </label>
                                    <textarea name="adresse_livraison" id="adresse_livraison" class="form-control-modern" rows="4" required><?= htmlspecialchars($order['adresse_livraison']) ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Products Section -->
                        <div class="edit-section">
                            <div class="card-header-modern">
                                <h2><i class="fas fa-boxes"></i> Produits commandés</h2>
                                <span class="item-count"><?= count($order_items) ?> article(s)</span>
                            </div>
                            <div class="products-edit-list">
                                <?php if ($order_items): ?>
                                    <?php foreach ($order_items as $item): ?>
                                    <div class="product-edit-item">
                                        <div class="product-edit-image">
                                            <?php if (!empty($item['image_principale'])): ?>
                                                <img src="/artisan-ecommerce/images/uploads/<?= htmlspecialchars($item['image_principale']) ?>" alt="<?= htmlspecialchars($item['nom']) ?>">
                                            <?php else: ?>
                                                <div class="product-placeholder">
                                                    <i class="fas fa-box-open"></i>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="product-edit-details">
                                            <h3 class="product-name"><?= htmlspecialchars($item['nom']) ?></h3>
                                            <div class="product-edit-meta">
                                                <div class="price-info">
                                                    <span class="price-label">Prix unitaire:</span>
                                                    <span class="product-price"><?= number_format($item['prix_unitaire'], 2) ?> DHs</span>
                                                </div>
                                                <div class="quantity-edit">
                                                    <label for="quantity_<?= $item['id'] ?>">Quantité:</label>
                                                    <input type="number" 
                                                           name="quantities[<?= $item['id'] ?>]" 
                                                           id="quantity_<?= $item['id'] ?>" 
                                                           value="<?= htmlspecialchars($item['quantite']) ?>" 
                                                           min="1" 
                                                           class="form-control-modern quantity-input"
                                                           data-item-id="<?= $item['id'] ?>"
                                                           data-price="<?= $item['prix_unitaire'] ?>">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="product-edit-total">
                                            <span class="total-label">Total:</span>
                                            <span class="total-amount" id="total_<?= $item['id'] ?>">
                                                <?= number_format($item['prix_unitaire'] * $item['quantite'], 2) ?> DHs
                                            </span>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty-state">
                                        <i class="fas fa-box-open"></i>
                                        <h4>Aucun produit trouvé</h4>
                                        <p>Cette commande ne contient aucun produit</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Order Summary -->
                            <div class="order-summary-modern">
                                <div class="summary-row">
                                    <span>Sous-total</span>
                                    <span id="subtotal"><?= number_format($order['total'], 2) ?> DHs</span>
                                </div>
                                <div class="summary-row total-row">
                                    <span>Total</span>
                                    <span class="total-amount-large" id="grand-total"><?= number_format($order['total'], 2) ?> DHs</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar -->
                    <div class="edit-sidebar">
                        <!-- Customer Information -->
                        <div class="edit-section">
                            <div class="card-header-modern">
                                <h2><i class="fas fa-user"></i> Informations client</h2>
                            </div>
                            <div class="customer-info-display">
                                <div class="info-display-item">
                                    <span>Nom:</span>
                                    <span><?= htmlspecialchars($order['username']) ?></span>
                                </div>
                                <div class="info-display-item">
                                    <span>Email:</span>
                                    <span>
                                        <a href="mailto:<?= htmlspecialchars($order['email']) ?>"><?= htmlspecialchars($order['email']) ?></a>
                                    </span>
                                </div>
                                <div class="info-display-item">
                                    <span>Téléphone:</span>
                                    <span>
                                        <a href="tel:<?= htmlspecialchars($order['telephone']) ?>"><?= htmlspecialchars($order['telephone']) ?></a>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Form Actions -->
                        <div class="edit-section">
                            <div class="card-header-modern">
                                <h2><i class="fas fa-save"></i> Actions</h2>
                            </div>
                            <div class="form-actions">
                                <button type="submit" class="btn-modern btn-primary-modern" id="saveOrderBtn">
                                    <i class="fas fa-save"></i>
                                    <span>Enregistrer les modifications</span>
                                </button>
                                <a href="gestion-commandes.php" class="btn-modern btn-outline-modern">
                                    <i class="fas fa-times"></i>
                                    <span>Annuler</span>
                                </a>
                                <?php if ($order['statut'] === 'livrée'): ?>
                                    <button type="button" class="btn-modern btn-secondary-modern" 
                                            title="Commande livrée - Changez le statut pour pouvoir supprimer"
                                            disabled style="opacity: 0.6; cursor: not-allowed;">
                                        <i class="fas fa-lock"></i>
                                        <span>Commande livrée - Non supprimable</span>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn-modern btn-danger-modern delete-order-btn" 
                                            data-order-id="<?= $order['id'] ?>" 
                                            data-order-number="<?= $order['id'] ?>">
                                        <i class="fas fa-trash"></i>
                                        <span>Supprimer la commande</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="delete-modal">
    <div class="delete-modal-content">
        <div class="delete-modal-header">
            <i class="fas fa-exclamation-triangle"></i>
            <h3>Confirmer la suppression</h3>
        </div>
        <div class="delete-modal-body">
            <p>Êtes-vous sûr de vouloir supprimer la commande <strong id="deleteOrderNumber"></strong> ?</p>
            <div class="warning-message">
                <i class="fas fa-warning"></i>
                <p>Cette action est irréversible et supprimera définitivement :</p>
                <ul>
                    <li>La commande complète</li>
                    <li>Tous les produits associés</li>
                    <li>L'historique de la commande</li>
                </ul>
            </div>
        </div>
        <div class="delete-modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">
                <i class="fas fa-times"></i>
                <span>Annuler</span>
            </button>
            <a href="#" id="confirmDeleteBtn" class="btn btn-danger">
                <i class="fas fa-trash"></i>
                <span>Supprimer définitivement</span>
            </a>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
<script>
// Simple and functional JavaScript for artisan actions
document.addEventListener('DOMContentLoaded', function() {
    console.log('Artisan page loaded');
    
    // Delete buttons - standard confirmation
    document.querySelectorAll('.delete-order-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const orderId = this.getAttribute('data-order-id');
            const orderNumber = this.getAttribute('data-order-number');
            
            const confirmMessage = 'Êtes-vous sûr de vouloir supprimer la commande #' + orderNumber + ' ?\n\nCette action est irréversible et supprimera définitivement :\n• La commande complète\n• Tous les produits associés\n• L\'historique de la commande';
            
            if (confirm(confirmMessage)) {
                // Show loading state
                this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Suppression...';
                this.disabled = true;
                
                window.location.href = 'gestion-commandes.php?action=delete&id=' + orderId;
            }
        });
    });
    
    // Quantity inputs for edit form
    const quantityInputs = document.querySelectorAll('.quantity-input');
    console.log('Found quantity inputs:', quantityInputs.length);
    
    quantityInputs.forEach(input => {
        input.addEventListener('input', function() {
            const itemId = this.getAttribute('data-item-id');
            const price = parseFloat(this.getAttribute('data-price'));
            const quantity = parseInt(this.value) || 0;
            const total = price * quantity;
            
            // Update individual product total
            const totalElement = document.getElementById('total_' + itemId);
            if (totalElement) {
                totalElement.textContent = total.toFixed(2) + ' €';
            }
            
            // Update order total
            updateOrderTotal();
        });
    });
    
    // Update order total function
    function updateOrderTotal() {
        let grandTotal = 0;
        document.querySelectorAll('.quantity-input').forEach(input => {
            const price = parseFloat(input.getAttribute('data-price'));
            const quantity = parseInt(input.value) || 0;
            grandTotal += price * quantity;
        });
        
        const subtotalElement = document.getElementById('subtotal');
        const grandTotalElement = document.getElementById('grand-total');
        
        if (subtotalElement) {
            subtotalElement.textContent = grandTotal.toFixed(2) + ' €';
        }
        if (grandTotalElement) {
            grandTotalElement.textContent = grandTotal.toFixed(2) + ' €';
        }
    }
    
    // Status update form
    const statusForm = document.querySelector('.status-form-modern');
    if (statusForm) {
        statusForm.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Mise à jour...';
                submitBtn.disabled = true;
            }
        });
    }
    
    // Edit form
    const editForm = document.querySelector('form[action*="update_order"]');
    if (editForm) {
        editForm.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sauvegarde...';
                submitBtn.disabled = true;
            }
        });
    }
    
    // Show notifications for PHP messages
    <?php if (isset($_SESSION['success'])): ?>
        alert('<?= addslashes($_SESSION['success']) ?>');
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        alert('Erreur: <?= addslashes($_SESSION['error']) ?>');
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>
});

// Delete modal functions
function showDeleteModal(orderId, orderNumber) {
    document.getElementById('deleteOrderNumber').textContent = '#' + orderNumber;
    document.getElementById('confirmDeleteBtn').href = `gestion-commandes.php?action=delete&id=${orderId}`;
    document.getElementById('deleteModal').style.display = 'block';
    
    // Add escape key listener
    document.addEventListener('keydown', handleEscapeKey);
}

function closeDeleteModal() {
    document.getElementById('deleteModal').style.display = 'none';
    document.removeEventListener('keydown', handleEscapeKey);
}

function handleEscapeKey(e) {
    if (e.key === 'Escape') {
        closeDeleteModal();
    }
}

// Close modal when clicking outside
document.addEventListener('click', function(e) {
    const modal = document.getElementById('deleteModal');
    if (e.target === modal) {
        closeDeleteModal();
    }
});

// Export order function
function exportOrder() {
    alert('Fonction d\'export en cours de développement');
}
</script>

<?php include '../../includes/footer.php'; ?>
</body>
</html>