<?php
require_once '../config.php';
require_once 'admin_auth.php';

// Statistiques des ventes
$sales_stats = $pdo->query("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m') AS month,
        COUNT(*) AS total_orders,
        SUM(total) AS total_sales
    FROM commandes
    WHERE statut NOT IN ('en attente', 'annulée')
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month DESC
    LIMIT 12
")->fetchAll(PDO::FETCH_ASSOC);

// Meilleurs produits
$top_products = $pdo->query("
    SELECT 
        p.id,
        p.nom,
        p.image_principale,
        COUNT(ci.id) AS total_sold,
        SUM(ci.quantite) AS total_quantity,
        SUM(ci.prix_unitaire * ci.quantite) AS total_revenue
    FROM produits p
    LEFT JOIN commande_items ci ON p.id = ci.produit_id
    LEFT JOIN commandes c ON ci.commande_id = c.id AND c.statut NOT IN ('en attente', 'annulée')
    GROUP BY p.id
    ORDER BY total_revenue DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

// Meilleurs artisans
$top_artisans = $pdo->query("
    SELECT 
        a.user_id,
        u.nom,
        u.prenom,
        a.nom_atelier,
        COUNT(DISTINCT c.id) AS total_orders,
        SUM(ci.prix_unitaire * ci.quantite) AS total_revenue
    FROM artisans a
    JOIN users u ON a.user_id = u.id
    JOIN produits p ON p.artisan_id = a.user_id
    JOIN commande_items ci ON p.id = ci.produit_id
    JOIN commandes c ON ci.commande_id = c.id AND c.statut NOT IN ('en attente', 'annulée')
    GROUP BY a.user_id
    ORDER BY total_revenue DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

include 'header.php';
?>

<div class="container mt-4">
    <h2>Statistiques Globales</h2>
    
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    Évolution des Ventes
                </div>
                <div class="card-body">
                    <canvas id="salesChart" height="200"></canvas>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    Statistiques Clés
                </div>
                <div class="card-body">
                    <?php
                    $total_sales = $pdo->query("SELECT SUM(total) FROM commandes WHERE statut NOT IN ('en attente', 'annulée')")->fetchColumn();
                    $avg_order = $pdo->query("SELECT AVG(total) FROM commandes WHERE statut NOT IN ('en attente', 'annulée')")->fetchColumn();
                    $total_customers = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM commandes")->fetchColumn();
                    ?>
                    
                    <div class="row text-center">
                        <div class="col-md-4">
                            <h4><?= number_format($total_sales, 2) ?> €</h4>
                            <p class="text-muted">Chiffre d'affaires</p>
                        </div>
                        <div class="col-md-4">
                            <h4><?= number_format($avg_order, 2) ?> €</h4>
                            <p class="text-muted">Panier moyen</p>
                        </div>
                        <div class="col-md-4">
                            <h4><?= $total_customers ?></h4>
                            <p class="text-muted">Clients actifs</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="card mt-3">
                <div class="card-header">
                    Répartition des Statuts
                </div>
                <div class="card-body">
                    <canvas id="statusChart" height="200"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    Meilleurs Produits
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Produit</th>
                                <th>Quantité</th>
                                <th>CA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_products as $product): ?>
                            <tr>
                                <td>
                                    <img src="../uploads/<?= $product['image_principale'] ?>" width="40" class="mr-2">
                                    <?= htmlspecialchars($product['nom']) ?>
                                </td>
                                <td><?= $product['total_quantity'] ?></td>
                                <td><?= number_format($product['total_revenue'], 2) ?> €</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    Meilleurs Artisans
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Artisan</th>
                                <th>Commandes</th>
                                <th>CA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_artisans as $artisan): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($artisan['nom_atelier']) ?><br>
                                    <small><?= htmlspecialchars($artisan['nom'] . ' ' . $artisan['prenom']) ?></small>
                                </td>
                                <td><?= $artisan['total_orders'] ?></td>
                                <