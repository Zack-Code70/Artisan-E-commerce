<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'];

// Récupérer les stats de l'artisan
$stmt = $db->prepare("
    SELECT COUNT(*) as product_count, 
           SUM(CASE WHEN stock > 0 THEN 1 ELSE 0 END) as available_products,
           (SELECT COUNT(*) FROM commandes c 
            JOIN commande_items ci ON c.id = ci.commande_id 
            JOIN produits p ON ci.produit_id = p.id 
            WHERE p.artisan_id = ?) as order_count
    FROM produits 
    WHERE artisan_id = ?
");
$stmt->execute([$userId, $userId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Récupérer les commandes récentes
$stmt = $db->prepare("
    SELECT c.id, c.created_at, c.statut, SUM(ci.quantite * ci.prix_unitaire) as total
    FROM commandes c
    JOIN commande_items ci ON c.id = ci.commande_id
    JOIN produits p ON ci.produit_id = p.id
    WHERE p.artisan_id = ?
    GROUP BY c.id
    ORDER BY c.created_at DESC
    LIMIT 5
");
$stmt->execute([$userId]);
$recentOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Artisan</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #F5F7FA;
            color: var(--dark);
            margin: 0;
            padding: 0;
        }
        
        .dashboard-container {
            max-width: 1200px;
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
        
        h2 {
            font-size: 22px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        h3 {
            font-size: 18px;
            font-weight: 500;
            margin-bottom: 10px;
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border-left: 4px solid var(--primary);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
        }
        
        .stat-card h3 {
            color: var(--primary);
            font-size: 16px;
            margin-bottom: 10px;
        }
        
        .stat-card p {
            font-size: 32px;
            font-weight: 700;
            margin: 0;
            color: var(--dark);
        }
        
        /* Recent Orders */
        .recent-orders {
            background: white;
            border-radius: 12px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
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
        }
        
        tr:hover {
            background-color: #F8F9FA;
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
        
        .status-completed {
            background-color: #D1FAE5;
            color: #065F46;
        }
        
        .status-cancelled {
            background-color: #FEE2E2;
            color: #92400E;
        }
        
        /* Buttons */
        .btn, .btn-small {
            display: inline-block;
            padding: 8px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .btn {
            padding: 10px 20px;
            background-color: var(--primary);
            color: white;
        }
        
        .btn:hover {
            background-color: var(--primary-light);
            transform: translateY(-2px);
        }
        
        .btn-small {
            font-size: 13px;
            background-color: white;
            color: var(--primary);
            border: 1px solid var(--primary);
        }
        
        .btn-small:hover {
            background-color: var(--primary);
            color: white;
        }
        
        /* Quick Actions */
        .quick-actions {
            margin-bottom: 30px;
        }
        
        .actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .action-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            text-decoration: none;
            color: var(--dark);
            border: 1px solid transparent;
        }
        
        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .action-card i {
            font-size: 24px;
            margin-bottom: 10px;
            color: var(--primary);
        }
        
        .action-card span {
            display: block;
            font-weight: 500;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #718096;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .actions-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <h1>Tableau de bord Artisan</h1>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Produits</h3>
                <p><?= $stats['product_count'] ?? 0 ?></p>
            </div>
            <div class="stat-card">
                <h3>Disponibles</h3>
                <p><?= $stats['available_products'] ?? 0 ?></p>
            </div>
            <div class="stat-card">
                <h3>Commandes</h3>
                <p><?= $stats['order_count'] ?? 0 ?></p>
            </div>
        </div>
        
        <section class="recent-orders">
            <h2>Commandes récentes</h2>
            <?php if (!empty($recentOrders)): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Date</th>
                            <th>Statut</th>
                            <th>Total</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td>#<?= $order['id'] ?></td>
                                <td><?= date('d/m/Y', strtotime($order['created_at'])) ?></td>
                                <td>
                                    <span class="status status-<?= strtolower($order['statut']) ?>">
                                        <?= ucfirst($order['statut']) ?>
                                    </span>
                                </td>
                                <td><?= number_format($order['total'], 2, ',', ' ') ?> DHs</td>
                                <td>
                                    <a href="commandes/details.php?id=<?= $order['id'] ?>" class="btn-small">Détails</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <a href="commandes/index.php" class="btn">Voir toutes les commandes</a>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-box-open fa-3x" style="color: #CBD5E0; margin-bottom: 15px;"></i>
                    <p>Aucune commande récente.</p>
                </div>
            <?php endif; ?>
        </section>
        
        <div class="quick-actions">
            <h2>Actions rapides</h2>
            <div class="actions-grid">
                <a href="produits/gestion-produits.php" class="action-card">
                    <i class="fas fa-plus"></i>
                    <span>Ajouter un produit</span>
                </a>
                <a href="produits/gestion-produits.php" class="action-card">
                    <i class="fas fa-box-open"></i>
                    <span>Gérer les produits</span>
                </a>
                <a href="profil/profil.php" class="action-card">
                    <i class="fas fa-user-edit"></i>
                    <span>Modifier mon profil</span>
                </a>
                <a href="messages/index.php" class="action-card">
                    <i class="fas fa-envelope"></i>
                    <span>Messages</span>
                </a>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>
</body>
</html>