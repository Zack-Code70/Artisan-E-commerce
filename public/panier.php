<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';
//require_once '../includes/auth.php';

// Vérification de la connexion
if (!isLoggedIn()) {
    header('Location: login.php?redirect=panier.php');
    exit;
}

// On page load, if logged in and cart not set, load from DB
if (isLoggedIn() && !isset($_SESSION['cart'])) {
    $_SESSION['cart'] = loadUserCart($_SESSION['user_id']);
}

// Traitement des actions sur le panier
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_cart'])) {
        foreach ($_POST['quantities'] as $productId => $quantity) {
            $productId = (int)$productId;
            $quantity = (int)$quantity;
            
            if ($quantity > 0) {
                $_SESSION['cart'][$productId] = $quantity;
            } else {
                unset($_SESSION['cart'][$productId]);
            }
        }
        if (isLoggedIn()) {
            saveUserCart($_SESSION['user_id'], $_SESSION['cart']);
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Panier mis à jour avec succès'];
    } elseif (isset($_POST['remove_item'])) {
        $productId = (int)$_POST['product_id'];
        unset($_SESSION['cart'][$productId]);
        if (isLoggedIn()) {
            saveUserCart($_SESSION['user_id'], $_SESSION['cart']);
        }
        $_SESSION['flash'] = ['type' => 'success', 'message' => 'Produit retiré du panier'];
    } elseif (isset($_POST['checkout'])) {
        header('Location: checkout.php');
        exit;
    } elseif (isset($_POST['add_to_cart'])) {
        $productId = (int)$_POST['product_id'];
        $quantity = (int)$_POST['quantity'];
        $stmt = $db->prepare("SELECT id, stock FROM produits WHERE id = ?");
        $stmt->execute([$productId]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($product && $quantity > 0 && $quantity <= $product['stock']) {
            if (!isset($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }
            if (isset($_SESSION['cart'][$productId])) {
                $_SESSION['cart'][$productId] += $quantity;
            } else {
                $_SESSION['cart'][$productId] = $quantity;
            }
            if (isLoggedIn()) {
                saveUserCart($_SESSION['user_id'], $_SESSION['cart']);
            }
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Produit ajouté au panier'];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'message' => 'Impossible d\'ajouter ce produit au panier'];
        }
        header('Location: panier.php');
        exit;
    }
    
    header('Location: panier.php');
    exit;
}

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
    $foundIds = array_column($products, 'id');
    $missingIds = array_diff($productIds, $foundIds);
    $unavailableProducts = [];
    foreach ($missingIds as $mid) {
        $unavailableProducts[] = $mid;
        unset($_SESSION['cart'][$mid]);
    }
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

require_once '../includes/header.php';
?>

<main class="main-content cart-page">
    <div class="container">
        <div class="breadcrumb">
            <a href="index.php">Accueil</a> &gt; <span>Panier</span>
        </div>
        
        <h1 class="page-title">Mon Panier</h1>
        
        <?php if (isset($_SESSION['flash'])): ?>
            <div class="flash-message flash-<?= $_SESSION['flash']['type'] ?>">
                <?= $_SESSION['flash']['message'] ?>
                <span class="close-flash">&times;</span>
            </div>
            <?php unset($_SESSION['flash']); ?>
        <?php endif; ?>
        
        <?php if (!empty($unavailableProducts)): ?>
            <div class="flash-message flash-warning" role="alert">
                <i class="fas fa-exclamation-circle"></i>
                Certains produits de votre panier ne sont plus disponibles et ont été retirés.
            </div>
        <?php endif; ?>
        
        <?php if (empty($cartItems)): ?>
            <div class="empty-cart">
                <div class="empty-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="10" cy="20.5" r="1"/><circle cx="18" cy="20.5" r="1"/>
                        <path d="M2.5 2.5h3l2.7 12.4a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.6l1.6-8.4H7.1"/>
                    </svg>
                </div>
                <h2>Votre panier est vide</h2>
                <p>Découvrez nos produits artisanaux et remplissez votre panier</p>
                <a href="index.php" class="btn btn-primary">
                    <i class="fas fa-store-alt"></i> Explorer 
                </a>
            </div>
        <?php else: ?>
            <form method="post" class="cart-form">
                <div class="cart-grid">
                    <div class="cart-items-section">
                        <div class="section-header">
                            <h2>Vos articles <span class="item-count">(<?= $itemCount ?> article<?= $itemCount > 1 ? 's' : '' ?>)</span></h2>
                            <button type="submit" name="update_cart" class="btn-update">
                                <i class="fas fa-sync-alt"></i> Actualiser
                            </button>
                        </div>
                        
                        <div class="cart-items">
                            <?php foreach ($cartItems as $item): ?>
                                <div class="cart-item" aria-label="Article du panier: <?= htmlspecialchars($item['name']) ?>">
                                    <div class="product-image">
                                        <img src="/images/products/<?= $item['image'] ?>" alt="<?= htmlspecialchars($item['name']) ?>" loading="lazy">
                                        <?php if ($item['stock'] < 1): ?>
                                            <span class="out-of-stock-badge">Rupture</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="product-details">
                                        <div class="product-info">
                                            <h3 class="product-name">
                                                <a href="produit.php?id=<?= $item['id'] ?>" aria-label="Voir le produit <?= htmlspecialchars($item['name']) ?>">
                                                    <?= htmlspecialchars($item['name']) ?>
                                                </a>
                                            </h3>
                                            <div class="product-meta">
                                                <span class="meta-item">
                                                    <i class="fas fa-user-cog"></i> <?= htmlspecialchars($item['artisan']) ?>
                                                </span>
                                                <span class="meta-item">
                                                    <i class="fas fa-tag"></i> <?= htmlspecialchars($item['category']) ?>
                                                </span>
                                            </div>
                                        </div>
                                        
                                        <div class="product-actions">
                                            <div class="quantity-selector">
                                                <button type="button" class="quantity-btn minus" data-id="<?= $item['id'] ?>" <?= $item['stock'] < 1 ? 'disabled' : '' ?>>
                                                    <i class="fas fa-minus"></i>
                                                </button>
                                                <input type="number" name="quantities[<?= $item['id'] ?>]" 
                                                       value="<?= $item['quantity'] ?>" min="1" max="<?= $item['stock'] ?>" 
                                                       <?= $item['stock'] < 1 ? 'disabled' : '' ?> aria-label="Quantité pour <?= htmlspecialchars($item['name']) ?>">
                                                <button type="button" class="quantity-btn plus" data-id="<?= $item['id'] ?>" <?= $item['stock'] < 1 ? 'disabled' : '' ?>>
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                            </div>
                                            
                                            <button type="submit" name="remove_item" class="btn-remove" aria-label="Supprimer <?= htmlspecialchars($item['name']) ?> du panier">
                                                <i class="fas fa-trash-alt"></i> <span class="remove-text">Supprimer</span>
                                            </button>
                                            <input type="hidden" name="product_id" value="<?= $item['id'] ?>">
                                        </div>
                                    </div>
                                    
                                    <div class="product-price">
                                        <span class="price"><?= number_format($item['price'], 2, ',', ' ') ?> DHs</span>
                                        <span class="subtotal"><?= number_format($item['subtotal'], 2, ',', ' ') ?> DHs</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="continue-shopping">
                            <a href="index.php" class="btn-continue">
                                <i class="fas fa-arrow-left"></i> Continuer mes achats
                            </a>
                        </div>
                    </div>
                    
                    <div class="cart-summary-section">
                        <div class="summary-card">
                            <h2><i class="fas fa-receipt"></i> Récapitulatif</h2>
                            
                            <div class="summary-details">
                                <div class="summary-row">
                                    <span>Sous-total (<?= $itemCount ?> article<?= $itemCount > 1 ? 's' : '' ?>)</span>
                                    <span><?= number_format($total, 2, ',', ' ') ?> DHs</span>
                                </div>
                                
                                <div class="summary-row">
                                    <span>Livraison</span>
                                    <span class="delivery-info">
                                        <span class="free-delivery">Gratuite</span>
                                        <i class="fas fa-info-circle" data-tooltip="Livraison standard offerte"></i>
                                    </span>
                                </div>
                                
                                <div class="summary-row total">
                                    <span>Total TTC</span>
                                    <span class="total-price"><?= number_format($total, 2, ',', ' ') ?> DHs</span>
                                </div>
                                
                                <button type="submit" name="checkout" class="btn-checkout">
                                    <i class="fas fa-lock"></i> Passer la commande
                                </button>
                                
                                <div class="secure-payment">
                                    <div class="secure-badge">
                                        <i class="fas fa-shield-alt"></i>
                                        <span>Paiement 100% sécurisé</span>
                                    </div>
                                    <div class="payment-methods">
                                        <span>Moyens de paiement acceptés :</span>
                                        <div class="payment-icons">
                                            <i class="fab fa-cc-visa" title="Visa"></i>
                                            <i class="fab fa-cc-mastercard" title="Mastercard"></i>
                                            <i class="fab fa-cc-paypal" title="PayPal"></i>
                                            <i class="fab fa-cc-apple-pay" title="Apple Pay"></i>
                                            <i class="fab fa-cc-amazon-pay" title="Amazon Pay"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="cart-help">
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
        <?php endif; ?>
    </div>
</main>

<?php require_once '../includes/footer.php'; ?>

<style>
:root {
    --primary-color: #4a6fa5;
    --secondary-color: #166088;
    --accent-color: #4fc3f7;
    --dark-color: #2d3436;
    --light-color: #f8f9fa;
    --success-color: #28a745;
    --warning-color: #ffc107;
    --danger-color: #dc3545;
    --border-radius: 8px;
    --box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    --transition: all 0.3s ease;
}

/* Base Styles */
.cart-page {
    padding: 2rem 0;
    background-color: #f8f9fa;
    min-height: calc(100vh - 150px);
}

.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 1.5rem;
}

.breadcrumb {
    margin-bottom: 1.5rem;
    font-size: 0.9rem;
    color: #6c757d;
}

.breadcrumb a {
    color: var(--primary-color);
    text-decoration: none;
    transition: var(--transition);
}

.breadcrumb a:hover {
    color: var(--secondary-color);
    text-decoration: underline;
}

.page-title {
    font-size: 2.25rem;
    color: var(--dark-color);
    margin-bottom: 2rem;
    text-align: center;
    font-weight: 700;
    position: relative;
    padding-bottom: 1rem;
}

.page-title::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 80px;
    height: 3px;
    background-color: var(--primary-color);
    border-radius: 3px;
}

/* Flash Messages */
.flash-message {
    padding: 1rem;
    margin-bottom: 1.5rem;
    border-radius: var(--border-radius);
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-size: 0.95rem;
    box-shadow: var(--box-shadow);
}

.flash-success {
    background-color: #e6f7ee;
    color: var(--success-color);
    border-left: 4px solid var(--success-color);
}

.flash-warning {
    background-color: #fff8e6;
    color: #e6a700;
    border-left: 4px solid #ffc107;
}

.flash-error {
    background-color: #fce8e8;
    color: var(--danger-color);
    border-left: 4px solid var(--danger-color);
}

.close-flash {
    margin-left: auto;
    cursor: pointer;
    font-size: 1.25rem;
    opacity: 0.7;
    transition: var(--transition);
}

.close-flash:hover {
    opacity: 1;
}

/* Empty Cart */
.empty-cart {
    text-align: center;
    padding: 3rem 2rem;
    background-color: white;
    border-radius: var(--border-radius);
    box-shadow: var(--box-shadow);
    max-width: 600px;
    margin: 0 auto;
}

.empty-icon {
    width: 80px;
    height: 80px;
    margin: 0 auto 1.5rem;
    color: var(--primary-color);
}

.empty-icon svg {
    width: 100%;
    height: 100%;
    stroke-width: 1.5;
}

.empty-cart h2 {
    font-size: 1.75rem;
    color: var(--dark-color);
    margin-bottom: 0.75rem;
}

.empty-cart p {
    color: #6c757d;
    margin-bottom: 1.5rem;
    font-size: 1.1rem;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    padding: 0.75rem 1.5rem;
    border-radius: var(--border-radius);
    font-weight: 600;
    text-decoration: none;
    transition: var(--transition);
    cursor: pointer;
    border: none;
}

.btn-primary {
    background-color: var(--primary-color);
    color: white;
}

.btn-primary:hover {
    background-color: var(--secondary-color);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

/* Cart Grid */
.cart-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 2rem;
}

@media (min-width: 992px) {
    .cart-grid {
        grid-template-columns: 2fr 1fr;
    }
}

/* Cart Items Section */
.cart-items-section {
    background-color: white;
    border-radius: var(--border-radius);
    padding: 1.5rem;
    box-shadow: var(--box-shadow);
}

.section-header {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 1.5rem;
    padding-bottom: 1rem;
    border-bottom: 1px solid #e9ecef;
}

.section-header h2 {
    font-size: 1.5rem;
    color: var(--dark-color);
    margin-right: 1rem;
}

.item-count {
    font-weight: normal;
    color: #6c757d;
    font-size: 0.9em;
}

.btn-update {
    background-color: transparent;
    color: var(--primary-color);
    border: 1px solid var(--primary-color);
    padding: 0.5rem 1rem;
    font-size: 0.9rem;
}

.btn-update:hover {
    background-color: var(--primary-color);
    color: white;
}

/* Cart Items */
.cart-items {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}

.cart-item {
    display: grid;
    grid-template-columns: 100px 1fr;
    gap: 1.5rem;
    padding-bottom: 1.5rem;
    border-bottom: 1px solid #e9ecef;
    position: relative;
}

@media (min-width: 768px) {
    .cart-item {
        grid-template-columns: 120px 1fr auto;
    }
}

.product-image {
    width: 100%;
    height: 0;
    padding-bottom: 100%;
    position: relative;
    overflow: hidden;
    border-radius: var(--border-radius);
}

.product-image img {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: var(--transition);
}

.product-image:hover img {
    transform: scale(1.05);
}

.out-of-stock-badge {
    position: absolute;
    top: 0.5rem;
    left: 0.5rem;
    background-color: var(--danger-color);
    color: white;
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    font-size: 0.75rem;
    font-weight: bold;
    z-index: 1;
}

/* Product Details */
.product-details {
    display: flex;
    flex-direction: column;
}

.product-info {
    margin-bottom: 1rem;
}

.product-name {
    font-size: 1.1rem;
    margin-bottom: 0.5rem;
    font-weight: 600;
}

.product-name a {
    color: var(--dark-color);
    text-decoration: none;
    transition: var(--transition);
}

.product-name a:hover {
    color: var(--primary-color);
}

.product-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    font-size: 0.85rem;
    color: #6c757d;
}

.meta-item {
    display: flex;
    align-items: center;
    gap: 0.3rem;
}

.meta-item i {
    font-size: 0.8rem;
}

/* Product Actions */
.product-actions {
    margin-top: auto;
    display: flex;
    flex-wrap: wrap;
    gap: 1rem;
    align-items: center;
}

.quantity-selector {
    display: flex;
    align-items: center;
    border: 1px solid #dee2e6;
    border-radius: var(--border-radius);
    overflow: hidden;
}

.quantity-btn {
    width: 32px;
    height: 32px;
    background-color: #f8f9fa;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: var(--transition);
}

.quantity-btn:hover {
    background-color: #e9ecef;
}

.quantity-btn:disabled {
    opacity: 0.3;
    cursor: not-allowed;
    background-color: #e9ecef;
    color: #6c757d;
}

.quantity-btn i {
    font-size: 0.7rem;
}

.quantity-selector input {
    width: 50px;
    height: 32px;
    text-align: center;
    border: none;
    border-left: 1px solid #dee2e6;
    border-right: 1px solid #dee2e6;
    font-size: 0.9rem;
    -moz-appearance: textfield;
}

.quantity-selector input::-webkit-outer-spin-button,
.quantity-selector input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

.btn-remove {
    background-color: transparent;
    color: var(--danger-color);
    border: none;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transition: var(--transition);
    padding: 0.5rem;
    border-radius: 4px;
}

.btn-remove:hover {
    background-color: #fce8e8;
}

.remove-text {
    display: inline;
}

@media (max-width: 576px) {
    .remove-text {
        display: none;
    }
}

/* Product Price */
.product-price {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    justify-content: center;
    gap: 0.5rem;
    min-width: 100px;
}

.price {
    font-size: 0.9rem;
    color: #6c757d;
    text-decoration: line-through;
}

.subtotal {
    font-weight: 600;
    font-size: 1.1rem;
    color: var(--dark-color);
}

/* Continue Shopping */
.continue-shopping {
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid #e9ecef;
}

.btn-continue {
    color: var(--primary-color);
    text-decoration: none;
    font-size: 0.95rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: var(--transition);
}

.btn-continue:hover {
    color: var(--secondary-color);
    transform: translateX(-3px);
}

/* Cart Summary Section */
.cart-summary-section {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
}

.summary-card {
    background-color: white;
    border-radius: var(--border-radius);
    padding: 1.5rem;
    box-shadow: var(--box-shadow);
}

.summary-card h2 {
    font-size: 1.25rem;
    color: var(--dark-color);
    margin-bottom: 1.5rem;
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.summary-details {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    font-size: 0.95rem;
}

.summary-row.total {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #e9ecef;
    font-weight: 600;
    font-size: 1.1rem;
}

.total-price {
    color: var(--primary-color);
    font-size: 1.25rem;
}

.delivery-info {
    display: flex;
    align-items: center;
    gap: 0.3rem;
}

.free-delivery {
    color: var(--success-color);
    font-weight: 600;
}

.btn-checkout {
    width: 100%;
    padding: 1rem;
    background-color: var(--primary-color);
    color: white;
    font-weight: 600;
    margin-top: 1.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition: var(--transition);
}

.btn-checkout:hover {
    background-color: var(--secondary-color);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}

/* Secure Payment */
.secure-payment {
    margin-top: 1.5rem;
}

.secure-badge {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--success-color);
    font-size: 0.9rem;
    margin-bottom: 1rem;
}

.payment-methods {
    font-size: 0.85rem;
    color: #6c757d;
}

.payment-methods span {
    display: block;
    margin-bottom: 0.5rem;
}

.payment-icons {
    display: flex;
    gap: 1rem;
    font-size: 1.5rem;
    color: #6c757d;
}

.payment-icons i {
    transition: var(--transition);
    cursor: pointer;
}

.payment-icons i:hover {
    color: var(--primary-color);
    transform: translateY(-2px);
}

/* Cart Help */
.cart-help {
    background-color: white;
    border-radius: var(--border-radius);
    padding: 1.5rem;
    box-shadow: var(--box-shadow);
}

.help-item {
    display: flex;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.help-item:last-child {
    margin-bottom: 0;
}

.help-icon {
    width: 40px;
    height: 40px;
    background-color: #f0f7ff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--primary-color);
    flex-shrink: 0;
}

.help-content h3 {
    font-size: 1rem;
    margin-bottom: 0.25rem;
    color: var(--dark-color);
}

.help-content p {
    font-size: 0.85rem;
    color: #6c757d;
    margin: 0;
}

/* Tooltip */
[data-tooltip] {
    position: relative;
    cursor: pointer;
}

[data-tooltip]::after {
    content: attr(data-tooltip);
    position: absolute;
    bottom: 100%;
    left: 50%;
    transform: translateX(-50%);
    background-color: #333;
    color: white;
    padding: 0.5rem 0.75rem;
    border-radius: 4px;
    font-size: 0.8rem;
    white-space: nowrap;
    opacity: 0;
    visibility: hidden;
    transition: var(--transition);
    z-index: 10;
}

[data-tooltip]:hover::after {
    opacity: 1;
    visibility: visible;
    bottom: calc(100% + 5px);
}

/* Responsive Adjustments */
@media (max-width: 768px) {
    .page-title {
        font-size: 1.75rem;
    }
    
    .cart-item {
        grid-template-columns: 80px 1fr;
    }
    
    .product-price {
        grid-column: 1 / -1;
        align-items: flex-start;
        margin-top: 0.5rem;
    }
    
    .product-actions {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (max-width: 576px) {
    .container {
        padding: 0 1rem;
    }
    
    .page-title {
        font-size: 1.5rem;
    }
    
    .section-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
    }
    
    .btn-update {
        width: 100%;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize quantity button states
    document.querySelectorAll('.quantity-selector').forEach(selector => {
        const input = selector.querySelector('input');
        const minusBtn = selector.querySelector('.minus');
        const plusBtn = selector.querySelector('.plus');
        const min = parseInt(input.min);
        const max = parseInt(input.max);
        const value = parseInt(input.value) || min;
        
        if (minusBtn) minusBtn.disabled = (value <= min);
        if (plusBtn) plusBtn.disabled = (value >= max);
    });
    
    // Close flash message
    document.querySelectorAll('.close-flash').forEach(button => {
        button.addEventListener('click', function() {
            this.parentElement.style.opacity = '0';
            setTimeout(() => {
                this.parentElement.remove();
            }, 300);
        });
    });
    
    // Quantity buttons functionality
    document.querySelectorAll('.quantity-btn').forEach(button => {
        button.addEventListener('click', function() {
            const input = this.parentElement.querySelector('input');
            let value = parseInt(input.value) || 1;
            const max = parseInt(input.max);
            const min = parseInt(input.min);
            
            if (this.classList.contains('plus') && value < max) {
                input.value = value + 1;
                input.dispatchEvent(new Event('change'));
            } else if (this.classList.contains('minus') && value > min) {
                input.value = value - 1;
                input.dispatchEvent(new Event('change'));
            }
            
            // Update button states
            const minusBtn = this.parentElement.querySelector('.minus');
            const plusBtn = this.parentElement.querySelector('.plus');
            
            if (minusBtn) minusBtn.disabled = (parseInt(input.value) <= min);
            if (plusBtn) plusBtn.disabled = (parseInt(input.value) >= max);
        });
    });
    
    // Quantity input validation
    document.querySelectorAll('.quantity-selector input').forEach(input => {
        input.addEventListener('change', function() {
            let value = parseInt(this.value);
            const max = parseInt(this.max);
            const min = parseInt(this.min);
            
            if (isNaN(value)) {
                this.value = min;
            } else if (value > max) {
                this.value = max;
            } else if (value < min) {
                this.value = min;
            }
        });
        
        input.addEventListener('blur', function() {
            let value = parseInt(this.value);
            const max = parseInt(this.max);
            const min = parseInt(this.min);
            
            if (isNaN(value) || value < min) {
                this.value = min;
            } else if (value > max) {
                this.value = max;
            }
        });
        
        // Prevent form submission when pressing enter
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });
    });
    
    // Confirm before removing item
    document.querySelectorAll('.btn-remove').forEach(button => {
        button.addEventListener('click', function(e) {
            if (!confirm('Êtes-vous sûr de vouloir supprimer cet article de votre panier ?')) {
                e.preventDefault();
            }
        });
    });
    
    // Add animation to cart items on hover
    document.querySelectorAll('.cart-item').forEach(item => {
        item.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-2px)';
            this.style.boxShadow = '0 6px 16px rgba(0, 0, 0, 0.1)';
        });
        
        item.addEventListener('mouseleave', function() {
            this.style.transform = '';
            this.style.boxShadow = '';
        });
    });
});
</script>