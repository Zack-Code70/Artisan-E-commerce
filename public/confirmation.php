<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$commande_id = $_GET['id'] ?? null;

if (!$commande_id) {
    header('Location: index.php');
    exit;
}

// Récupération des détails de la commande
$stmt = $db->prepare("
    SELECT c.*, u.username, u.email 
    FROM commandes c 
    JOIN users u ON c.user_id = u.id 
    WHERE c.id = ? AND c.user_id = ?
");
$stmt->execute([$commande_id, $_SESSION['user_id']]);
$commande = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$commande) {
    header('Location: index.php');
    exit;
}

// Récupération des articles de la commande
$stmt = $db->prepare("
    SELECT ci.*, p.nom, p.image_principale, a.nom_atelier
    FROM commande_items ci 
    JOIN produits p ON ci.produit_id = p.id
    JOIN artisans a ON p.artisan_id = a.user_id
    WHERE ci.commande_id = ?
");
$stmt->execute([$commande_id]);
$articles = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmation de commande - Artisan E-commerce</title>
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

        .confirmation-page {
            min-height: 100vh;
            padding: 2rem 0;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 1.5rem;
        }

        /* Confirmation Header */
        .confirmation-header {
            text-align: center;
            padding: 3rem 0 2rem;
        }

        .confirmation-icon {
            width: 120px;
            height: 120px;
            margin: 0 auto 2rem;
            background: var(--gradient-success);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            box-shadow: var(--box-shadow-xl);
            position: relative;
            overflow: hidden;
        }

        .confirmation-icon::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.3; }
            100% { transform: scale(1); opacity: 0.5; }
        }

        .confirmation-title {
            font-size: 3rem;
            font-weight: 800;
            margin-bottom: 1rem;
            color: white;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            letter-spacing: -0.025em;
        }

        .confirmation-subtitle {
            font-size: 1.25rem;
            color: rgba(255, 255, 255, 0.9);
            max-width: 600px;
            margin: 0 auto;
            line-height: 1.6;
        }

        .order-number {
            color: #fbbf24;
            font-weight: 700;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
        }

        /* Main Content Grid */
        .confirmation-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        @media (min-width: 1024px) {
            .confirmation-grid {
                grid-template-columns: 1fr 1fr;
                gap: 3rem;
            }
        }

        /* Card Styles */
        .card {
            background: white;
            border-radius: var(--border-radius-lg);
            box-shadow: var(--box-shadow-xl);
            padding: 2rem;
            transition: var(--transition);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--gray-200);
        }

        .card-icon {
            width: 48px;
            height: 48px;
            background: var(--gradient-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            margin-right: 1rem;
            font-size: 1.25rem;
            box-shadow: var(--box-shadow-md);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-900);
            margin: 0;
        }

        /* Order Details */
        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            padding: 0.75rem 0;
        }

        .detail-row:last-child {
            margin-bottom: 0;
        }

        .detail-label {
            color: var(--gray-600);
            font-weight: 500;
            font-size: 0.875rem;
        }

        .detail-value {
            color: var(--gray-900);
            font-weight: 600;
            text-align: right;
            font-size: 0.875rem;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 1rem;
            border-radius: 2rem;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .status-en-attente {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
        }

        .status-payée {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
        }

        .status-expédiée {
            background: linear-gradient(135deg, #dbeafe 0%, #93c5fd 100%);
            color: #1e40af;
        }

        .status-livrée {
            background: linear-gradient(135deg, #e0e7ff 0%, #c7d2fe 100%);
            color: #3730a3;
        }

        .status-annulée {
            background: linear-gradient(135deg, #fee2e2 0%, #fca5a5 100%);
            color: #991b1b;
        }

        /* Order Items */
        .order-item {
            display: grid;
            grid-template-columns: 80px 1fr auto;
            gap: 1.5rem;
            align-items: center;
            padding: 1.5rem 0;
            border-bottom: 1px solid var(--gray-200);
            transition: var(--transition);
        }

        .order-item:hover {
            background: var(--gray-50);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            margin: 0 -1.5rem;
        }

        .order-item:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 80px;
            height: 80px;
            border-radius: var(--border-radius);
            overflow: hidden;
            background: var(--gray-100);
            border: 3px solid white;
            box-shadow: var(--box-shadow-md);
        }

        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: var(--transition);
        }

        .order-item:hover .item-image img {
            transform: scale(1.1);
        }

        .item-details {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .item-name {
            font-size: 1rem;
            font-weight: 700;
            color: var(--gray-900);
            line-height: 1.4;
        }

        .item-artisan {
            font-size: 0.875rem;
            color: var(--gray-600);
            font-weight: 500;
        }

        .item-meta {
            font-size: 0.875rem;
            color: var(--gray-500);
        }

        .item-price {
            text-align: right;
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .item-quantity {
            font-size: 0.875rem;
            color: var(--gray-600);
            font-weight: 500;
        }

        .item-total {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--primary-color);
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .item-unit-price {
            font-size: 0.75rem;
            color: var(--gray-500);
        }

        /* Order Summary */
        .order-summary {
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 2px solid var(--gray-200);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
            font-size: 0.875rem;
        }

        .total-row {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--gray-900);
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 2px solid var(--gray-200);
        }

        .total-row span:last-child {
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 1.25rem;
        }

        /* Next Steps */
        .step {
            display: flex;
            position: relative;
            padding-bottom: 2rem;
        }

        .step:last-child {
            padding-bottom: 0;
        }

        .step-number {
            width: 40px;
            height: 40px;
            background: var(--gradient-primary);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            margin-right: 1rem;
            flex-shrink: 0;
            z-index: 2;
            box-shadow: var(--box-shadow-md);
        }

        .step-content {
            flex: 1;
        }

        .step-title {
            font-size: 1rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: var(--gray-900);
        }

        .step-description {
            font-size: 0.875rem;
            color: var(--gray-600);
            line-height: 1.5;
        }

        .step-connector {
            position: absolute;
            left: 20px;
            top: 40px;
            bottom: 0;
            width: 2px;
            background: linear-gradient(to bottom, var(--primary-color), var(--gray-200));
            z-index: 1;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-top: 3rem;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 1rem 2rem;
            border-radius: var(--border-radius);
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
            cursor: pointer;
            border: none;
            gap: 0.75rem;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.025em;
        }

        .btn-primary {
            background: var(--gradient-primary);
            color: white;
            box-shadow: var(--box-shadow-lg);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 25px 50px -12px rgba(99, 102, 241, 0.4);
        }

        .btn-outline {
            background: white;
            color: var(--primary-color);
            border: 2px solid var(--primary-color);
            box-shadow: var(--box-shadow-md);
        }

        .btn-outline:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
            box-shadow: var(--box-shadow-lg);
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .container {
                padding: 0 1rem;
            }
            
            .confirmation-title {
                font-size: 2.5rem;
            }
            
            .card {
                padding: 1.5rem;
            }
        }

        @media (max-width: 768px) {
            .confirmation-page {
                padding: 1rem 0;
            }
            
            .confirmation-header {
                padding: 2rem 0 1.5rem;
            }
            
            .confirmation-title {
                font-size: 2rem;
            }
            
            .confirmation-subtitle {
                font-size: 1rem;
            }
            
            .confirmation-grid {
                gap: 1.5rem;
            }
            
            .card {
                padding: 1.25rem;
            }
            
            .order-item {
                grid-template-columns: 60px 1fr auto;
                gap: 1rem;
            }
            
            .item-image {
                width: 60px;
                height: 60px;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 0.75rem;
            }
            
            .btn {
                width: 100%;
            }
        }

        @media (max-width: 480px) {
            .confirmation-title {
                font-size: 1.75rem;
            }
            
            .card {
                padding: 1rem;
            }
            
            .order-item {
                grid-template-columns: 1fr;
                gap: 0.75rem;
            }
            
            .item-image {
                display: none;
            }
            
            .item-price {
                text-align: left;
                margin-top: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <main class="confirmation-page">
        <div class="container">
            <!-- Confirmation Header -->
            <div class="confirmation-header">
                <div class="confirmation-icon">
                    <i class="fas fa-check"></i>
                </div>
                <h1 class="confirmation-title">Commande confirmée !</h1>
                <p class="confirmation-subtitle">
                    Votre commande <span class="order-number">#<?= $commande_id ?></span> a été passée avec succès. 
                    Un email de confirmation vous a été envoyé.
                </p>
            </div>

            <!-- Main Content Grid -->
            <div class="confirmation-grid">
                <!-- Left Column -->
                <div class="left-column">
                    <!-- Order Details Card -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-receipt"></i>
                            </div>
                            <h2 class="card-title">Détails de la commande</h2>
                        </div>
                        
                        <div class="order-details">
                            <div class="detail-row">
                                <span class="detail-label">Numéro de commande :</span>
                                <span class="detail-value">#<?= $commande_id ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Date de commande :</span>
                                <span class="detail-value"><?= date('d/m/Y à H:i', strtotime($commande['created_at'])) ?></span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Statut :</span>
                                <span class="detail-value">
                                    <span class="status-badge status-<?= $commande['statut'] ?>">
                                        <?= ucfirst($commande['statut']) ?>
                                    </span>
                                </span>
                            </div>
                            <div class="detail-row">
                                <span class="detail-label">Méthode de paiement :</span>
                                <span class="detail-value"><?= ucfirst($commande['methode_paiement']) ?></span>
                            </div>
                        </div>
                    </div>

                    <!-- Shipping Address Card -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-map-marker-alt"></i>
                            </div>
                            <h2 class="card-title">Adresse de livraison</h2>
                        </div>
                        
                        <div class="shipping-address">
                            <p><?= nl2br(htmlspecialchars($commande['adresse_livraison'])) ?></p>
                        </div>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="right-column">
                    <!-- Order Items Card -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-shopping-bag"></i>
                            </div>
                            <h2 class="card-title">Articles commandés</h2>
                        </div>
                        
                        <div class="order-items-list">
                            <?php foreach ($articles as $article): ?>
                                <div class="order-item">
                                    <div class="item-image">
                                        <img src="/images/products/<?= htmlspecialchars($article['image_principale']) ?>" 
                                             alt="<?= htmlspecialchars($article['nom']) ?>"
                                             onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
                                    </div>
                                    <div class="item-details">
                                        <h3 class="item-name"><?= htmlspecialchars($article['nom']) ?></h3>
                                        <p class="item-artisan">Artisan : <?= htmlspecialchars($article['nom_atelier']) ?></p>
                                        <p class="item-meta">
                                            <span class="item-quantity">Quantité : <?= $article['quantite'] ?></span>
                                        </p>
                                    </div>
                                    <div class="item-price">
                                        <p class="item-total"><?= number_format($article['prix_unitaire'] * $article['quantite'], 2, ',', ' ') ?> DHs</p>
                                        <p class="item-unit-price"><?= number_format($article['prix_unitaire'], 2, ',', ' ') ?> DHs l'unité</p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="order-summary">
                            <div class="summary-row">
                                <span>Sous-total</span>
                                <span><?= number_format($commande['total'], 2, ',', ' ') ?> DHs</span>
                            </div>
                            <div class="summary-row">
                                <span>Livraison</span>
                                <span>Gratuite</span>
                            </div>
                            <div class="total-row">
                                <span>Total TTC</span>
                                <span><?= number_format($commande['total'], 2, ',', ' ') ?> DHs</span>
                            </div>
                        </div>
                    </div>

                    <!-- Next Steps Card -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon">
                                <i class="fas fa-info-circle"></i>
                            </div>
                            <h2 class="card-title">Prochaines étapes</h2>
                        </div>
                        
                        <div class="next-steps">
                            <div class="step">
                                <div class="step-number">1</div>
                                <div class="step-content">
                                    <h3 class="step-title">Confirmation</h3>
                                    <p class="step-description">Vous recevrez un email de confirmation dans les prochaines minutes.</p>
                                </div>
                                <div class="step-connector"></div>
                            </div>
                            <div class="step">
                                <div class="step-number">2</div>
                                <div class="step-content">
                                    <h3 class="step-title">Préparation</h3>
                                    <p class="step-description">Votre commande sera préparée par nos artisans dans les 24h.</p>
                                </div>
                                <div class="step-connector"></div>
                            </div>
                            <div class="step">
                                <div class="step-number">3</div>
                                <div class="step-content">
                                    <h3 class="step-title">Livraison</h3>
                                    <p class="step-description">Vous recevrez un email avec le numéro de suivi dès l'expédition.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="action-buttons">
                <a href="index.php" class="btn btn-primary">
                    <i class="fas fa-store"></i> Retour à la boutique
                </a>
                <a href="compte.php?tab=commandes" class="btn btn-outline">
                    <i class="fas fa-clipboard-list"></i> Voir mes commandes
                </a>
            </div>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Animate cards on load
        const cards = document.querySelectorAll('.card');
        cards.forEach((card, index) => {
            setTimeout(() => {
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, index * 150);
        });

        // Add hover effects to order items
        const orderItems = document.querySelectorAll('.order-item');
        orderItems.forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.style.backgroundColor = '#f8f9fa';
            });
            item.addEventListener('mouseleave', function() {
                this.style.backgroundColor = '';
            });
        });

        // Animate steps
        const steps = document.querySelectorAll('.step');
        steps.forEach((step, index) => {
            setTimeout(() => {
                step.style.opacity = '1';
                step.style.transform = 'translateX(0)';
            }, index * 200);
        });
    });
    </script>
</body>
</html>
