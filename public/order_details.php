<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isLoggedIn()) {
    header('Location: /login.php');
    exit;
}

$orderId = intval($_GET['id']);
$userId = $_SESSION['user_id'];

// Fetch order details
$stmt = $db->prepare("
    SELECT c.*, ci.*, p.nom as produit_nom, p.image_principale as produit_image
    FROM commandes c
    JOIN commande_items ci ON c.id = ci.commande_id
    JOIN produits p ON ci.produit_id = p.id
    WHERE c.id = ? AND c.user_id = ?
");
$stmt->execute([$orderId, $userId]);
$orderItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($orderItems)) {
    header('Location: /compte.php');
    exit;
}

$order = $orderItems[0];

require_once '../includes/header.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails de la commande #<?= $orderId ?></title>
    <link rel="stylesheet" href="/assets/css/style.css?v=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* General Styles */
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f9f9f9;
            color: #333;
            margin: 0;
            padding: 0;
        }

        .order-details {
            max-width: 1200px;
            margin: 2rem auto;
            padding: 2rem;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        h1 {
            font-size: 2rem;
            color: #4a6fa5;
            margin-bottom: 1.5rem;
        }

        h2 {
            font-size: 1.5rem;
            color: #333;
            margin-top: 2rem;
            margin-bottom: 1rem;
        }

        .order-info {
            display: flex;
            flex-wrap: wrap;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .order-info p {
            margin: 0;
            font-size: 1rem;
            color: #555;
        }

        .order-info p strong {
            color: #333;
        }

        .status {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 500;
        }

        .status.en-attente {
            background-color: #fff3cd;
            color: #856404;
        }

        .status.payée {
            background-color: #d4edda;
            color: #155724;
        }

        .status.expédiée {
            background-color: #cce5ff;
            color: #004085;
        }

        .status.livrée {
            background-color: #d4edda;
            color: #155724;
        }

        .status.annulée {
            background-color: #f8d7da;
            color: #721c24;
        }

        .order-items {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }

        .order-items th,
        .order-items td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        .order-items th {
            background-color: #f5f5f5;
            font-weight: 600;
            color: #333;
        }

        .product-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .product-image {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 8px;
        }

        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            font-size: 1rem;
            font-weight: 500;
            color: #fff;
            background-color: #4a6fa5;
            border: none;
            border-radius: 5px;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.3s ease;
        }

        .btn:hover {
            background-color: #3a5a7a;
        }

        .btn-secondary {
            background-color: #6c757d;
        }

        .btn-secondary:hover {
            background-color: #5a6268;
        }

        .btn-group {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .order-details {
                padding: 1rem;
            }

            .order-info {
                flex-direction: column;
                gap: 0.5rem;
            }

            .order-items th,
            .order-items td {
                padding: 0.75rem;
            }

            .product-info {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }

            .product-image {
                width: 50px;
                height: 50px;
            }

            .btn-group {
                flex-direction: column;
                gap: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <section class="order-details">
        <h1>Détails de la commande #<?= $orderId ?></h1>
        <div class="order-info">
            <p><strong>Date:</strong> <?= date('d/m/Y H:i', strtotime($order['created_at'])) ?></p>
            <p><strong>Statut:</strong> <span class="status <?= str_replace(' ', '-', strtolower($order['statut'])) ?>"><?= htmlspecialchars($order['statut']) ?></span></p>
            <p><strong>Total:</strong> <?= number_format($order['total'], 2, ',', ' ') ?> DHs</p>
        </div>
        
        <h2>Articles commandés</h2>
        <table class="order-items">
            <thead>
                <tr>
                    <th>Produit</th>
                    <th>Quantité</th>
                    <th>Prix unitaire</th>
                    <th>Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orderItems as $item): ?>
                    <tr>
                        <td>
                            <div class="product-info">
                                <img src="/images/products/<?= htmlspecialchars($item['produit_image']) ?>" 
                                     alt="<?= htmlspecialchars($item['produit_nom']) ?>" 
                                     class="product-image"
                                     onerror="this.onerror=null;this.src='/assets/images/default-product.png';">
                                <span><?= htmlspecialchars($item['produit_nom']) ?></span>
                            </div>
                        </td>
                        <td><?= htmlspecialchars($item['quantite']) ?></td>
                        <td><?= number_format($item['prix_unitaire'], 2, ',', ' ') ?> DHs</td>
                        <td><?= number_format($item['quantite'] * $item['prix_unitaire'], 2, ',', ' ') ?> DHs</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Button Group for "Retour à mes commandes" and "Imprimer la commande" -->
        <div class="btn-group">
            <a href="compte.php" class="btn btn-secondary">Retour à mes commandes</a>
            <button onclick="window.print()" class="btn">Imprimer la commande</button>
        </div>
    </section>

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>
