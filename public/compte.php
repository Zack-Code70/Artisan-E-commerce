<?php
require_once '../includes/db.php';
require_once '../includes/functions.php';
//require_once '../includes/auth.php';

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Check authentication
if (!isLoggedIn()) {
    header('Location: /login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Get user info including avatar path
$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Process avatar path with all format support
$avatarPath = '';
if (!empty($user['avatar'])) {
    $cleanAvatarPath = ltrim($user['avatar'], '/\\');
    $basePath = preg_replace('/\.[^.]+$/', '', $cleanAvatarPath);
    
    $possibleExtensions = ['webp', 'jpg', 'jpeg', 'png', 'gif', 'bmp'];
    foreach ($possibleExtensions as $ext) {
        $testPath = __DIR__ . '/../' . $basePath . '.' . $ext;
        if (file_exists($testPath) && is_readable($testPath)) {
            $avatarPath = '/' . $basePath . '.' . $ext;
            break;
        }
    }
    
    if (empty($avatarPath)) {
        $testPath = __DIR__ . '/../' . $cleanAvatarPath;
        if (file_exists($testPath)) {
            $avatarPath = '/' . $cleanAvatarPath;
        }
    }
}

// Get orders
$stmt = $db->prepare("
    SELECT c.*, COUNT(ci.id) as items_count
    FROM commandes c
    LEFT JOIN commande_items ci ON c.id = ci.commande_id
    WHERE c.user_id = ?
    GROUP BY c.id
    ORDER BY c.created_at DESC
");
$stmt->execute([$userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Messages and errors
$message = '';
$errors = [];

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $firstName = sanitize($_POST['first_name']);
        $lastName = sanitize($_POST['last_name']);
        $username = sanitize($_POST['username']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        
        // Validation
        if (empty($firstName)) $errors[] = "Le prénom est requis";
        if (empty($lastName)) $errors[] = "Le nom est requis";
        if (empty($username)) $errors[] = "Le nom d'utilisateur est requis";
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "L'email est invalide";

        // Check username uniqueness
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$username, $userId]);
        if ($stmt->fetch()) {
            $errors[] = "Ce nom d'utilisateur est déjà utilisé";
        }

        if (empty($errors)) {
            $stmt = $db->prepare("
                UPDATE users 
                SET prenom = ?, nom = ?, username = ?, email = ?, telephone = ?, updated_at = CURRENT_TIMESTAMP
                WHERE id = ?
            ");
            $success = $stmt->execute([
                $firstName, $lastName, $username, $email, $phone, $userId
            ]);
            
            if ($success) {
                $message = "Profil mis à jour avec succès";
                // Refresh user data
                $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Update session
                $_SESSION['user_name'] = ($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? '');
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['username'] = $user['username'];
            } else {
                $errors[] = "Une erreur est survenue lors de la mise à jour";
            }
        }
    }
    
    // Handle address update
    if (isset($_POST['update_address'])) {
        $address = sanitize($_POST['address']);
        $postalCode = sanitize($_POST['postal_code']);
        $city = sanitize($_POST['city']);
        $phone = sanitize($_POST['phone']);
        
        $stmt = $db->prepare("
            UPDATE users 
            SET adresse = ?, code_postal = ?, ville = ?, telephone = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ?
        ");
        $success = $stmt->execute([$address, $postalCode, $city, $phone, $userId]);
        
        if ($success) {
            $message = "Adresse mise à jour avec succès";
            // Refresh user data
            $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        } else {
            $errors[] = "Erreur lors de la mise à jour de l'adresse";
        }
    }
    
    // Handle avatar upload
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $imageInfo = getimagesize($_FILES['avatar']['tmp_name']);
        
        if ($imageInfo === false) {
            $errors[] = "Le fichier n'est pas une image valide";
        } else {
            $maxSize = 5 * 1024 * 1024; // 5MB
            $fileSize = $_FILES['avatar']['size'];
            
            if ($fileSize > $maxSize) {
                $errors[] = "Le fichier est trop volumineux (max 5MB)";
            } else {
                $uploadDir = __DIR__ . '/../uploads/avatars/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                $originalName = $_FILES['avatar']['name'];
                $extension = pathinfo($originalName, PATHINFO_EXTENSION);
                $safeFilename = uniqid('avatar_') . '.' . strtolower($extension);
                $destination = $uploadDir . $safeFilename;
                
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $destination)) {
                    // Convert to web-friendly format
                    convertToWebFormat($destination);
                    
                    // Delete old avatar in all formats
                    if (!empty($user['avatar'])) {
                        $oldBasePath = preg_replace('/\.[^.]+$/', '', $user['avatar']);
                        foreach (['webp', 'jpg', 'jpeg', 'png', 'gif', 'bmp'] as $ext) {
                            $oldPath = __DIR__ . '/../' . $oldBasePath . '.' . $ext;
                            if (file_exists($oldPath)) {
                                unlink($oldPath);
                            }
                        }
                    }
                    
                    $avatarPath = 'uploads/avatars/' . $safeFilename;
                    $stmt = $db->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                    $stmt->execute([$avatarPath, $userId]);
                    
                    $message = $message ? $message . " et avatar mis à jour" : "Avatar mis à jour avec succès";
                    $_SESSION['avatar'] = $avatarPath;
                    $user['avatar'] = $avatarPath;
                    
                    // Update displayed avatar path
                    $avatarPath = '/' . $avatarPath;
                } else {
                    $errors[] = "Erreur lors du téléchargement de l'avatar";
                }
            }
        }
    }
    
    // Handle order cancellation
    if (isset($_POST['cancel_order'])) {
        $orderId = (int)$_POST['order_id'];
        
        // Verify the order belongs to the user and can be cancelled
        $stmt = $db->prepare("SELECT id, statut FROM commandes WHERE id = ? AND user_id = ?");
        $stmt->execute([$orderId, $userId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($order) {
            if ($order['statut'] === 'en attente' || $order['statut'] === 'payée') {
                try {
                    $db->beginTransaction();
                    
                    // Update order status to cancelled
                    $stmt = $db->prepare("UPDATE commandes SET statut = 'annulée' WHERE id = ?");
                    $stmt->execute([$orderId]);
                    
                    // Restore product quantities
                    $stmt = $db->prepare("
                        SELECT produit_id, quantite 
                        FROM commande_items 
                        WHERE commande_id = ?
                    ");
                    $stmt->execute([$orderId]);
                    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    foreach ($items as $item) {
                        $stmt = $db->prepare("
                            UPDATE produits 
                            SET stock = stock + ? 
                            WHERE id = ?
                        ");
                        $stmt->execute([$item['quantite'], $item['produit_id']]);
                    }
                    
                    $db->commit();
                    
                    $message = "La commande #" . str_pad($orderId, 6, '0', STR_PAD_LEFT) . " a été annulée avec succès";
                    
                    // Refresh orders data
                    $stmt = $db->prepare("
                        SELECT c.*, COUNT(ci.id) as items_count
                        FROM commandes c
                        LEFT JOIN commande_items ci ON c.id = ci.commande_id
                        WHERE c.user_id = ?
                        GROUP BY c.id
                        ORDER BY c.created_at DESC
                    ");
                    $stmt->execute([$userId]);
                    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (Exception $e) {
                    $db->rollBack();
                    $errors[] = "Erreur lors de l'annulation de la commande: " . $e->getMessage();
                }
            } else {
                $errors[] = "Seules les commandes 'en attente' ou 'payée' peuvent être annulées";
            }
        } else {
            $errors[] = "Commande non trouvée ou ne vous appartenant pas";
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
    <title>Mon Compte - Artisans Créateurs</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=1.1">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .account {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem;
        }
        
        .account-container {
            display: flex;
            gap: 2rem;
        }
        
        .account-nav {
            width: 250px;
            background: #f5f5f5;
            border-radius: 8px;
            padding: 1rem;
        }
        
        .account-nav ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .account-nav li {
            margin-bottom: 0.5rem;
        }
        
        .account-nav a {
            display: block;
            padding: 0.75rem 1rem;
            color: #333;
            text-decoration: none;
            border-radius: 4px;
            transition: background-color 0.2s;
        }
        
        .account-nav a:hover, .account-nav li.active a {
            background-color: #4a6fa5;
            color: white;
        }
        
        .account-content {
            flex: 1;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .avatar-section {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
            gap: 20px;
        }
        
        .avatar-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            overflow: hidden;
            background-color: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .avatar-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .avatar-placeholder {
            font-size: 40px;
            color: #ccc;
        }
        
        .form-group {
            margin-bottom: 1.25rem;
        }
        
        label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
        }
        
        input[type="text"],
        input[type="email"],
        input[type="tel"],
        textarea {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
        }
        
        textarea {
            min-height: 100px;
        }
        
        .btn {
            display: inline-block;
            padding: 0.75rem 1.5rem;
            background-color: #4a6fa5;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            font-size: 1rem;
            transition: background-color 0.2s;
        }
        
        .btn:hover {
            background-color: #3a5a80;
        }
        
        .btn.small {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
        }
        
        .btn.danger {
            background-color: #dc3545;
        }
        
        .btn.danger:hover {
            background-color: #c82333;
        }
        
        .alert {
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-radius: 4px;
        }
        
        .alert.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .orders-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 1.5rem;
        }
        
        .orders-table th, .orders-table td {
            padding: 0.75rem;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        
        .orders-table th {
            background-color: #f5f5f5;
            font-weight: 600;
        }
        
        .status {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .status.en-attente {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status.payée {
            background-color: #cce5ff;
            color: #004085;
        }
        
        .status.expédiée {
            background-color: #e2e3e5;
            color: #383d41;
        }
        
        .status.livrée {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status.annulée {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .address-card {
            background: #f9f9f9;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .form-row {
            display: flex;
            gap: 1rem;
        }
        
        .form-row .form-group {
            flex: 1;
        }
        
        .order-actions {
            display: flex;
            gap: 0.5rem;
        }
        
        .cancel-form {
            display: inline;
        }
        
        .no-orders {
            text-align: center;
            padding: 2rem;
            background-color: #f9f9f9;
            border-radius: 8px;
            margin-bottom: 2rem;
        }
        
        @media (max-width: 768px) {
            .account-container {
                flex-direction: column;
            }
            
            .account-nav {
                width: 100%;
            }
            
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .order-actions {
                flex-direction: column;
            }
            
            .orders-table {
                display: block;
                overflow-x: auto;
            }
        }
    </style>
</head>
<body class="account-page">
    <section class="account">
        <h1>Mon compte</h1>
        
        <div class="account-container">
            <div class="account-nav">
                <ul>
                    <li class="active"><a href="#profile">Profil</a></li>
                    <li><a href="#orders">Mes commandes</a></li>
                    <li><a href="#addresses">Adresses</a></li>
                    <li>
                        <a href="/includes/logout.php" class="logout-link">
                            <i class="fas fa-sign-out-alt"></i> Déconnexion
                        </a>
                    </li>
                </ul>
            </div>
            
            <div class="account-content">
                <div id="profile" class="tab-content active">
                    <h2>Informations personnelles</h2>
                    
                    <?php if (!empty($message) && !isset($_POST['cancel_order'])): ?>
                        <div class="alert success"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert error">
                            <ul>
                                <?php foreach ($errors as $error): ?>
                                    <li><?= htmlspecialchars($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <form method="post" enctype="multipart/form-data">
                        <div class="avatar-section">
                            <div class="avatar-preview">
                                <?php if (!empty($avatarPath)): ?>
                                    <img src="<?= htmlspecialchars($avatarPath) ?>" alt="Votre avatar">
                                <?php else: ?>
                                    <div class="avatar-placeholder">
                                        <i class="fas fa-user"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="avatar-upload">
                                <label for="avatar" class="btn small">Changer d'avatar</label>
                                <input type="file" id="avatar" name="avatar" accept="image/*" style="display: none;">
                                <p class="text-muted">Formats supportés: JPG, PNG, GIF, WEBP, BMP (max 5MB)</p>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="username">Nom d'utilisateur</label>
                            <input type="text" id="username" name="username" value="<?= htmlspecialchars($user['username'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="first_name">Prénom</label>
                            <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($user['prenom'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="last_name">Nom</label>
                            <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($user['nom'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="phone">Téléphone</label>
                            <input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($user['telephone'] ?? '') ?>">
                        </div>
                        
                        <button type="submit" name="update_profile" class="btn">Mettre à jour</button>
                    </form>
                </div>
                
                <div id="orders" class="tab-content">
                    <h2>Mes commandes</h2>
                    
                    <?php if (empty($orders)): ?>
                        <div class="no-orders">
                            <p>Vous n'avez pas encore passé de commande.</p>
                            <a href="index.php" class="btn">Commencer vos achats</a>
                        </div>
                    <?php else: ?>
                        <?php if (!empty($message) && isset($_POST['cancel_order'])): ?>
                            <div class="alert success"><?= htmlspecialchars($message) ?></div>
                        <?php endif; ?>
                        
                        <table class="orders-table">
                            <thead>
                                <tr>
                                    <th>Commande</th>
                                    <th>Date</th>
                                    <th>Statut</th>
                                    <th>Articles</th>
                                    <th>Total</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td>#<?= str_pad($order['id'], 6, '0', STR_PAD_LEFT) ?></td>
                                        <td><?= date('d/m/Y', strtotime($order['created_at'])) ?></td>
                                        <td>
                                            <span class="status <?= str_replace(' ', '-', strtolower($order['statut'])) ?>">
                                                <?= htmlspecialchars($order['statut']) ?>
                                            </span>
                                        </td>
                                        <td><?= htmlspecialchars($order['items_count']) ?></td>
                                        <td><?= number_format($order['total'], 2, ',', ' ') ?> €</td>
                                        <td>
                                            <div class="order-actions">
                                                <a href="order_details.php?id=<?= $order['id'] ?>" class="btn small">Détails</a>
                                                <?php if ($order['statut'] === 'en attente' || $order['statut'] === 'payée'): ?>
                                                    <form method="post" class="cancel-form">
                                                        <input type="hidden" name="order_id" value="<?= $order['id'] ?>">
                                                        <button type="submit" name="cancel_order" class="btn small danger" onclick="return confirm('Êtes-vous sûr de vouloir annuler cette commande ?')">
                                                            Annuler
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
                
                <div id="addresses" class="tab-content">
                    <h2>Mes adresses</h2>
                    <form method="post">
                        <div class="address-card">
                            <h3>Adresse principale</h3>
                            <div class="form-group">
                                <label for="address">Adresse</label>
                                <textarea id="address" name="address"><?= htmlspecialchars($user['adresse'] ?? '') ?></textarea>
                            </div>
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="postal_code">Code postal</label>
                                    <input type="text" id="postal_code" name="postal_code" value="<?= htmlspecialchars($user['code_postal'] ?? '') ?>">
                                </div>
                                
                                <div class="form-group">
                                    <label for="city">Ville</label>
                                    <input type="text" id="city" name="city" value="<?= htmlspecialchars($user['ville'] ?? '') ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label for="phone_address">Téléphone</label>
                                <input type="tel" id="phone_address" name="phone" value="<?= htmlspecialchars($user['telephone'] ?? '') ?>">
                            </div>
                            
                            <button type="submit" name="update_address" class="btn">Enregistrer les modifications</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>

    <script>
        // Avatar preview
        document.getElementById('avatar').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                const preview = document.querySelector('.avatar-preview');
                
                reader.onload = function(event) {
                    if (preview.querySelector('img')) {
                        preview.querySelector('img').src = event.target.result;
                    } else {
                        const img = document.createElement('img');
                        img.src = event.target.result;
                        img.alt = 'Nouvel avatar';
                        preview.innerHTML = '';
                        preview.appendChild(img);
                    }
                }
                
                reader.readAsDataURL(file);
            }
        });
        
        // Tab navigation
        document.querySelectorAll('.account-nav a').forEach(tab => {
            tab.addEventListener('click', function(e) {
                if (this.getAttribute('href') === '/includes/logout.php') {
                    return; // Skip for logout link
                }
                
                e.preventDefault();
                
                // Update active tab in nav
                document.querySelector('.account-nav li.active').classList.remove('active');
                this.parentElement.classList.add('active');
                
                // Show corresponding content
                const target = this.getAttribute('href').substring(1);
                document.querySelectorAll('.tab-content').forEach(content => {
                    content.classList.remove('active');
                });
                document.getElementById(target).classList.add('active');
            });
        });
    </script>

    <?php require_once '../includes/footer.php'; ?>
</body>
</html>