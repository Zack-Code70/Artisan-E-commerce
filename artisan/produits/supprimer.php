<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
//require_once '../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$productId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Vérifier que le produit appartient à l'artisan et récupérer les infos nécessaires
$stmt = $db->prepare("
    SELECT p.image_principale, 
           (SELECT COUNT(*) FROM commande_items WHERE produit_id = p.id) as commandes_count
    FROM produits p
    WHERE p.id = ? AND p.artisan_id = ?
");
$stmt->execute([$productId, $userId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    $_SESSION['error'] = "Produit introuvable ou vous n'avez pas les droits pour le supprimer";
    header('Location: index.php');
    exit;
}

// Vérifier si le produit est dans des commandes
if ($product['commandes_count'] > 0) {
    $_SESSION['error'] = "Impossible de supprimer ce produit car il est associé à des commandes";
    header('Location: index.php');
    exit;
}

// Supprimer le produit et ses images
try {
    $db->beginTransaction();
    
    // Récupérer le chemin de toutes les images associées
    $imagesToDelete = [];
    
    // Ajouter l'image principale
    if (!empty($product['image_principale'])) {
        $imagesToDelete[] = "../../../images/products/" . $product['image_principale'];
    }
    
    // Récupérer les images supplémentaires
    $stmt = $db->prepare("SELECT image_path FROM produit_images WHERE produit_id = ?");
    $stmt->execute([$productId]);
    $additionalImages = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    
    foreach ($additionalImages as $imagePath) {
        $imagesToDelete[] = "../../../images/products/" . $imagePath;
    }
    
    // Supprimer les entrées dans produit_images
    $db->prepare("DELETE FROM produit_images WHERE produit_id = ?")->execute([$productId]);
    
    // Supprimer les avis associés
    $db->prepare("DELETE FROM avis WHERE produit_id = ?")->execute([$productId]);
    
    // Supprimer le produit
    $db->prepare("DELETE FROM produits WHERE id = ?")->execute([$productId]);
    
    // Si tout s'est bien passé, supprimer les fichiers physiques
    foreach ($imagesToDelete as $filePath) {
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }
    
    $db->commit();
    
    $_SESSION['success'] = "Produit et toutes ses images supprimés avec succès";
} catch (Exception $e) {
    $db->rollBack();
    $_SESSION['error'] = "Erreur lors de la suppression : " . $e->getMessage();
    
    // Journaliser l'erreur pour le débogage
    error_log("Erreur suppression produit #$productId : " . $e->getMessage());
}

header('Location: index.php');
exit;
?>