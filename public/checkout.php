<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Vérification de la connexion
if (!isLoggedIn()) {
    header('Location: login.php?redirect=checkout.php');
    exit;
}

// Vérification que le panier n'est pas vide
if (empty($_SESSION['cart'])) {
    header('Location: panier.php');
    exit;
}

// Récupération des informations utilisateur
$user_id = $_SESSION['user_id'];
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Récupération des produits du panier
$cartItems = [];
$total = 0;
$itemCount = 0;

if (!empty($_SESSION['cart'])) {
    $productIds = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $db->prepare("
        SELECT p.id, p.nom, p.prix, p.image_principale, p.stock, 
               a.nom_atelier, c.nom as categorie_nom
        FROM produits p
        JOIN artisans a ON p.artisan_id = a.user_id
        JOIN categories c ON p.categorie_id = c.id
        WHERE p.id IN ($placeholders)
    ");
    $stmt->execute($productIds);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($products as $product) {
        $quantity = $_SESSION['cart'][$product['id']];
        $subtotal = $product['prix'] * $quantity;
        $itemCount += $quantity;
        $cartItems[] = [
            'id' => $product['id'],
            'name' => $product['nom'],
            'price' => $product['prix'],
            'image' => $product['image_principale'],
            'quantity' => $quantity,
            'subtotal' => $subtotal,
            'stock' => $product['stock'],
            'artisan' => $product['nom_atelier'],
            'category' => $product['categorie_nom']
        ];
        $total += $subtotal;
    }
}

// Traitement de la commande
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    $adresse_livraison = trim($_POST['adresse_livraison']);
    $methode_paiement = $_POST['methode_paiement'];
    
    // Validation des données
    $errors = [];
    
    if (empty($adresse_livraison)) {
        $errors[] = "L'adresse de livraison est requise.";
    }
    
    if (empty($methode_paiement)) {
        $errors[] = "Veuillez sélectionner une méthode de paiement.";
    }
    
    // Vérification du stock
    foreach ($cartItems as $item) {
        if ($item['quantity'] > $item['stock']) {
            $errors[] = "Le produit '{$item['name']}' n'est plus disponible en quantité suffisante.";
        }
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Création de la commande
            $stmt = $db->prepare("
                INSERT INTO commandes (user_id, total, adresse_livraison, methode_paiement, statut) 
                VALUES (?, ?, ?, ?, 'en attente')
            ");
            $stmt->execute([$user_id, $total, $adresse_livraison, $methode_paiement]);
            $commande_id = $db->lastInsertId();
            
            if (!$commande_id) {
                throw new Exception("Impossible de récupérer l'ID de la commande créée.");
            }
            
            // Ajout des articles de la commande
            $stmt = $db->prepare("
                INSERT INTO commande_items (commande_id, produit_id, quantite, prix_unitaire) 
                VALUES (?, ?, ?, ?)
            ");
            
            foreach ($cartItems as $item) {
                $stmt->execute([$commande_id, $item['id'], $item['quantity'], $item['price']]);
                
                // Mise à jour du stock
                $new_stock = $item['stock'] - $item['quantity'];
                $update_stock = $db->prepare("UPDATE produits SET stock = ? WHERE id = ?");
                $update_stock->execute([$new_stock, $item['id']]);
            }
            
            $db->commit();
            
            // Vider le panier
            $_SESSION['cart'] = [];
            
            // Sauvegarder le panier vide
            if (isLoggedIn()) {
                saveUserCart($user_id, []);
            }
            
            $_SESSION['flash'] = [
                'type' => 'success', 
                'message' => "Votre commande #$commande_id a été passée avec succès !"
            ];
            
            header('Location: confirmation.php?id=' . $commande_id);
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Une erreur est survenue lors de la création de la commande : " . $e->getMessage();
            error_log("Erreur lors de la création de la commande : " . $e->getMessage());
        }
    }
}

require_once '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finaliser la commande - Artisan E-commerce</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Modern Design System */
        :root {
            --primary-color: #6366f1;
            --primary-light: #a5b4fc;
            --primary-dark: #4f46e5;
            --secondary-color: #8b5cf6;
            --success-color: #10b981;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --light-color: #f8fafc;
            --dark-color: #1e293b;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --border-radius: 16px;
            --border-radius-lg: 24px;
            --border-radius-xl: 32px;
            --box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --box-shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --box-shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --box-shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            --gradient-primary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --gradient-secondary: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --gradient-success: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }

        /* Base Styles */
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: var(--gray-800);
            margin: 0;
            padding: 0;
            line-height: 1.6;
            min-height: 100vh;
        }

        .main-content {
            min-height: 100vh;
            padding: 2rem 0;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 1.5rem;
        }

        /* Breadcrumb */
        .breadcrumb {
            margin-bottom: 2rem;
            font-size: 0.875rem;
            color: rgba(255, 255, 255, 0.8);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .breadcrumb a {
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }

        .breadcrumb a:hover {
            color: white;
            text-decoration: underline;
        }

        .breadcrumb .separator {
            color: rgba(255, 255, 255, 0.6);
        }

        /* Page Title */
        .page-title {
            font-size: 3rem;
            font-weight: 800;
            margin-bottom: 3rem;
            text-align: center;
            color: white;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            letter-spacing: -0.025em;
        }

        /* Flash Messages */
        .flash-message {
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            border-radius: var(--border-radius);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.875rem;
            font-weight: 500;
            box-shadow: var(--box-shadow-md);
        }

        .flash-error {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #dc2626;
            border-left: 4px solid #dc2626;
        }

        .error-list {
            margin: 0;
            padding-left: 1.25rem;
        }

        .error-list li {
            margin-bottom: 0.25rem;
        }

        /* Checkout Grid */
        .checkout-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }

        @media (min-width: 1024px) {
            .checkout-grid {
                grid-template-columns: 1fr 400px;
                gap: 3rem;
            }
        }

        /* Section Cards */
        .section-card {
            background: white;
            border-radius: var(--border-radius-lg);
            padding: 2rem;
            box-shadow: var(--box-shadow-xl);
            border: 1px solid var(--gray-200);
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .section-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .section-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .section-card h2 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: var(--gray-900);
        }

        .section-card h2 i {
            color: var(--primary-color);
            font-size: 1.25rem;
        }

        /* User Info */
        .user-info {
            background: var(--gray-50);
            padding: 1.5rem;
            border-radius: var(--border-radius);
            border: 1px solid var(--gray-200);
        }

        .user-info p {
            margin: 0 0 0.75rem 0;
            font-size: 0.875rem;
            color: var(--gray-700);
        }

        .user-info p:last-child {
            margin-bottom: 0;
        }

        .user-info strong {
            color: var(--gray-900);
            font-weight: 600;
        }

        /* Form Groups */
        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-group label {
            display: block;
            font-size: 0.875rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--gray-700);
        }

        .form-group textarea {
            width: 100%;
            padding: 1rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--border-radius);
            font-size: 0.875rem;
            font-family: inherit;
            transition: var(--transition);
            resize: vertical;
            min-height: 120px;
        }

        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .form-group textarea::placeholder {
            color: var(--gray-400);
        }

        /* Payment Methods */
        .payment-methods {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .payment-option {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: var(--transition);
            background: white;
        }

        .payment-option:hover {
            border-color: var(--primary-color);
            background: var(--gray-50);
            transform: translateX(4px);
        }

        .payment-option.selected {
            border-color: var(--primary-color);
            background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
        }

        .payment-option input[type="radio"] {
            margin: 0;
            accent-color: var(--primary-color);
            transform: scale(1.2);
        }

        .payment-option label {
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--gray-700);
        }

        .payment-option i {
            color: var(--primary-color);
            font-size: 1rem;
        }

        /* Order Items */
        .order-items {
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .order-item {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow-md);
            overflow: hidden;
            transition: var(--transition);
            border: 1px solid var(--gray-200);
        }

        .order-item:hover {
            box-shadow: var(--box-shadow-lg);
            transform: translateY(-2px);
        }

        .item-header {
            background: var(--gradient-primary);
            padding: 1rem 1.5rem;
            color: white;
        }

        .item-header h3 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            line-height: 1.3;
        }

        .item-content {
            padding: 1.5rem;
            display: grid;
            grid-template-columns: 100px 1fr auto;
            gap: 1.5rem;
            align-items: center;
        }

        .item-image {
            width: 100px;
            height: 100px;
            border-radius: var(--border-radius);
            overflow: hidden;
            border: 3px solid white;
            box-shadow: var(--box-shadow-md);
            position: relative;
        }

        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: var(--transition);
        }

        .order-item:hover .item-image img {
            transform: scale(1.05);
        }

        .item-info {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .info-row {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem 0;
        }

        .info-label {
            min-width: 80px;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--gray-700);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .info-label i {
            color: var(--primary-color);
            width: 16px;
        }

        .info-value {
            font-size: 0.875rem;
            color: var(--gray-900);
            font-weight: 500;
        }

        .quantity-badge {
            background: var(--gradient-primary);
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 2rem;
            font-weight: 700;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            width: fit-content;
        }

        .subtotal-row {
            background: var(--gray-50);
            border-radius: var(--border-radius);
            padding: 1rem;
            margin-top: 0.5rem;
            border: 1px solid var(--gray-200);
        }

        .subtotal-details {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
            align-items: flex-end;
        }

        .calculation {
            font-size: 0.75rem;
            color: var(--gray-600);
            font-weight: 500;
        }

        .subtotal-amount {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--primary-color);
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .item-pricing {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.5rem;
            min-width: 140px;
        }

        .pricing-details {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.25rem;
        }

        .unit-price {
            font-size: 0.875rem;
            color: var(--gray-600);
            font-weight: 500;
        }

        .total-price {
            font-size: 1.5rem;
            font-weight: 800;
            color: var(--primary-color);
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Order Summary */
        .order-summary {
            margin-top: 1.5rem;
            padding: 1.5rem;
            background: linear-gradient(135deg, var(--gray-50) 0%, var(--gray-100) 100%);
            border-radius: var(--border-radius);
            border: 1px solid var(--gray-200);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.875rem;
            margin-bottom: 0.75rem;
            padding: 0.5rem 0;
        }

        .summary-row:last-child {
            margin-bottom: 0;
        }

        .summary-row.total {
            font-weight: 700;
            font-size: 1.125rem;
            color: var(--gray-900);
            border-top: 2px solid var(--gray-200);
            padding-top: 1rem;
            margin-top: 1rem;
        }

        .summary-row .free-delivery {
            color: var(--success-color);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .summary-row .free-delivery::before {
            content: '✓';
            color: var(--success-color);
            font-weight: 700;
        }

        .summary-row .total-price {
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 1.25rem;
        }

        /* Place Order Button */
        .btn-place-order {
            width: 100%;
            padding: 1.25rem;
            background: var(--gradient-primary);
            color: white;
            border: none;
            border-radius: var(--border-radius);
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.75rem;
            margin-top: 1.5rem;
            box-shadow: var(--box-shadow-lg);
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .btn-place-order:hover {
            transform: translateY(-2px);
            box-shadow: 0 25px 50px -12px rgba(99, 102, 241, 0.4);
        }

        .btn-place-order:active {
            transform: translateY(0);
        }

        .btn-place-order i {
            font-size: 1.125rem;
        }

        /* Secure Payment */
        .secure-payment {
            margin-top: 1.5rem;
            text-align: center;
            padding: 1rem;
            background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
            border-radius: var(--border-radius);
            border: 1px solid #bbf7d0;
        }

        .secure-badge {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            font-size: 0.875rem;
            color: var(--gray-700);
            font-weight: 500;
        }

        .secure-badge i {
            color: var(--success-color);
            font-size: 1.125rem;
        }

        /* Help Section */
        .help-section {
            margin-top: 2rem;
        }

        .help-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
            padding: 1rem;
            background: white;
            border-radius: var(--border-radius);
            border: 1px solid var(--gray-200);
            transition: var(--transition);
        }

        .help-item:hover {
            border-color: var(--primary-color);
            box-shadow: var(--box-shadow-md);
        }

        .help-item:last-child {
            margin-bottom: 0;
        }

        .help-icon {
            width: 48px;
            height: 48px;
            background: var(--gradient-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.25rem;
            flex-shrink: 0;
        }

        .help-content h3 {
            font-size: 0.875rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: var(--gray-900);
        }

        .help-content p {
            font-size: 0.75rem;
            color: var(--gray-600);
            margin: 0;
            line-height: 1.4;
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .container {
                padding: 0 1rem;
            }
            
            .page-title {
                font-size: 2.5rem;
            }
            
            .section-card {
                padding: 1.5rem;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem 0;
            }
            
            .page-title {
                font-size: 2rem;
                margin-bottom: 2rem;
            }
            
            .checkout-grid {
                gap: 1.5rem;
            }
            
            .section-card {
                padding: 1.25rem;
            }
            
            .order-item {
                flex-direction: column;
                text-align: center;
                gap: 1rem;
            }
            
            .item-image {
                width: 80px;
                height: 80px;
                margin: 0 auto;
            }
            
            .item-pricing {
                align-items: center;
                min-width: auto;
            }
            
            .item-meta {
                justify-content: center;
            }
            
            .help-item {
                flex-direction: column;
                text-align: center;
                gap: 0.75rem;
            }
        }

        @media (max-width: 480px) {
            .page-title {
                font-size: 1.75rem;
            }
            
            .section-card {
                padding: 1rem;
            }
            
            .btn-place-order {
                padding: 1rem;
                font-size: 0.875rem;
            }
        }
    </style>
</head>
<body>
    <main class="main-content checkout-page">
        <div class="container">
            <div class="breadcrumb">
                <a href="index.php">Accueil</a>
                <span class="separator">›</span>
                <a href="panier.php">Panier</a>
                <span class="separator">›</span>
                <span>Finaliser la commande</span>
            </div>
            
            <h1 class="page-title">Finaliser votre commande</h1>
            
            <?php if (!empty($errors)): ?>
                <div class="flash-message flash-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <ul class="error-list">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <form method="post" class="checkout-form">
                <div class="checkout-grid">
                    <div class="checkout-details">
                        <div class="section-card">
                            <h2><i class="fas fa-user"></i> Informations personnelles</h2>
                            <div class="user-info">
                                <p><strong>Nom :</strong> <?= htmlspecialchars($user['username']) ?></p>
                                <p><strong>Email :</strong> <?= htmlspecialchars($user['email']) ?></p>
                                <?php if (!empty($user['telephone'])): ?>
                                    <p><strong>Téléphone :</strong> <?= htmlspecialchars($user['telephone']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="section-card">
                            <h2><i class="fas fa-map-marker-alt"></i> Adresse de livraison</h2>
                            <div class="form-group">
                                <label for="adresse_livraison">Adresse complète *</label>
                                <textarea 
                                    id="adresse_livraison" 
                                    name="adresse_livraison" 
                                    rows="4" 
                                    required 
                                    placeholder="Votre adresse complète de livraison..."
                                ><?= htmlspecialchars($_POST['adresse_livraison'] ?? '') ?></textarea>
                            </div>
                        </div>
                        
                        <div class="section-card">
                            <h2><i class="fas fa-credit-card"></i> Méthode de paiement</h2>
                            <div class="payment-methods">
                                <div class="payment-option">
                                    <input type="radio" id="carte" name="methode_paiement" value="carte" required>
                                    <label for="carte">
                                        <i class="fas fa-credit-card"></i>
                                        <span>Carte bancaire</span>
                                    </label>
                                </div>
                                
                                <div class="payment-option">
                                    <input type="radio" id="paypal" name="methode_paiement" value="paypal">
                                    <label for="paypal">
                                        <i class="fab fa-paypal"></i>
                                        <span>PayPal</span>
                                    </label>
                                </div>
                                
                                <div class="payment-option">
                                    <input type="radio" id="virement" name="methode_paiement" value="virement">
                                    <label for="virement">
                                        <i class="fas fa-university"></i>
                                        <span>Virement bancaire</span>
                                    </label>
                                </div>
                                
                                <div class="payment-option">
                                    <input type="radio" id="especes" name="methode_paiement" value="especes">
                                    <label for="especes">
                                        <i class="fas fa-money-bill-wave"></i>
                                        <span>Espèces à la livraison</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="checkout-summary">
                        <div class="section-card">
                            <h2><i class="fas fa-shopping-cart"></i> Récapitulatif de la commande</h2>
                            
                            <div class="order-items">
                                <?php 
                                $itemCounter = 1;
                                foreach ($cartItems as $item): ?>
                                    <div class="order-item">
                                        <div class="item-header">
                                            <h3><?= htmlspecialchars($item['name']) ?></h3>
                                        </div>
                                        <div class="item-content">
                                            <div class="item-image">
                                                <img src="/images/products/<?= htmlspecialchars($item['image']) ?>" 
                                                     alt="<?= htmlspecialchars($item['name']) ?>"
                                                     onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
                                            </div>
                                            <div class="item-info">
                                                <div class="info-row">
                                                    <span class="info-label"><i class="fas fa-user-cog"></i> Artisan</span>
                                                    <span class="info-value"><?= htmlspecialchars($item['artisan']) ?></span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="info-label"><i class="fas fa-tag"></i> Catégorie</span>
                                                    <span class="info-value"><?= htmlspecialchars($item['category']) ?></span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="info-label"><i class="fas fa-box"></i> Quantité</span>
                                                    <span class="quantity-badge"><?= $item['quantity'] ?></span>
                                                </div>
                                                <div class="info-row">
                                                    <span class="info-label"><i class="fas fa-tag"></i> Prix unitaire</span>
                                                    <span class="info-value"><?= number_format($item['price'], 2, ',', ' ') ?> DHs</span>
                                                </div>
                                                <div class="info-row subtotal-row">
                                                    <span class="info-label"><i class="fas fa-calculator"></i> Sous-total</span>
                                                    <div class="subtotal-details">
                                                        <span class="calculation"><?= $item['quantity'] ?> × <?= number_format($item['price'], 2, ',', ' ') ?> DHs</span>
                                                        <span class="subtotal-amount"><?= number_format($item['subtotal'], 2, ',', ' ') ?> DHs</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php 
                                $itemCounter++;
                                endforeach; ?>
                            </div>
                            
                            <div class="order-summary">
                                <div class="summary-row">
                                    <span>Livraison</span>
                                    <span class="free-delivery">Gratuite</span>
                                </div>
                                
                                <div class="summary-row total">
                                    <span>Total TTC</span>
                                    <span class="total-price"><?= number_format($total, 2, ',', ' ') ?> DHS</span>
                                </div>
                            </div>
                            
                            <button type="submit" name="place_order" class="btn-place-order">
                                <i class="fas fa-lock"></i> Confirmer la commande
                            </button>
                            
                            <div class="secure-payment">
                                <div class="secure-badge">
                                    <i class="fas fa-shield-alt"></i>
                                    <span>Paiement 100% sécurisé</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="help-section">
                            <div class="help-item">
                                <div class="help-icon">
                                    <i class="fas fa-truck"></i>
                                </div>
                                <div class="help-content">
                                    <h3>Livraison rapide</h3>
                                    <p>Expédition sous 24h et livraison en 2-5 jours ouvrés</p>
                                </div>
                            </div>
                            
                            <div class="help-item">
                                <div class="help-icon">
                                    <i class="fas fa-undo"></i>
                                </div>
                                <div class="help-content">
                                    <h3>Retours faciles</h3>
                                    <p>Retours gratuits sous 30 jours pour tout article non utilisé</p>
                                </div>
                            </div>
                            
                            <div class="help-item">
                                <div class="help-icon">
                                    <i class="fas fa-headset"></i>
                                </div>
                                <div class="help-content">
                                    <h3>Service client</h3>
                                    <p>Assistance 7j/7 de 8h à 20h par téléphone, email ou chat</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Highlight selected payment method
        document.querySelectorAll('.payment-option').forEach(option => {
            option.addEventListener('click', function() {
                document.querySelectorAll('.payment-option').forEach(o => o.classList.remove('selected'));
                this.classList.add('selected');
            });
        });
    });
    </script>
</body>
</html>
