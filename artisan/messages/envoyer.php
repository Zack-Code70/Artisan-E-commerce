<?php
require_once '../../../includes/db.php';
require_once '../../../includes/functions.php';
require_once '../../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$errors = [];
$success = false;

// Récupérer la liste des clients avec leurs dernières commandes
$stmt = $db->prepare("
    SELECT DISTINCT 
        u.id, 
        u.prenom, 
        u.nom, 
        u.email,
        u.avatar,
        (SELECT MAX(c.created_at) 
         FROM commandes c
         JOIN commande_items ci ON c.id = ci.commande_id
         JOIN produits p ON ci.produit_id = p.id
         WHERE c.user_id = u.id AND p.artisan_id = ?) as last_order_date,
        (SELECT COUNT(*) 
         FROM commandes c
         JOIN commande_items ci ON c.id = ci.commande_id
         JOIN produits p ON ci.produit_id = p.id
         WHERE c.user_id = u.id AND p.artisan_id = ?) as orders_count
    FROM users u
    JOIN commandes c ON u.id = c.user_id
    JOIN commande_items ci ON c.id = ci.commande_id
    JOIN produits p ON ci.produit_id = p.id
    WHERE p.artisan_id = ?
    ORDER BY last_order_date DESC
");
$stmt->execute([$userId, $userId, $userId]);
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $destinataire_id = (int)$_POST['destinataire_id'];
    $sujet = sanitize($_POST['sujet'] ?? '');
    $message = sanitize($_POST['message'] ?? '');
    $piece_jointe = null;
    
    // Validation
    if (empty($destinataire_id)) $errors[] = "Veuillez sélectionner un destinataire";
    if (empty($sujet)) $errors[] = "Le sujet est obligatoire";
    if (empty($message)) $errors[] = "Le message est obligatoire";
    if (strlen($sujet) > 255) $errors[] = "Le sujet ne doit pas dépasser 255 caractères";
    
    // Gestion de la pièce jointe
    if (isset($_FILES['piece_jointe']) && $_FILES['piece_jointe']['error'] === UPLOAD_ERR_OK) {
        $uploadResult = uploadImage($_FILES['piece_jointe'], 'messages');
        if ($uploadResult['success']) {
            $piece_jointe = $uploadResult['filename'];
        } else {
            $errors[] = $uploadResult['error'];
        }
    } elseif (isset($_FILES['piece_jointe']) && $_FILES['piece_jointe']['error'] !== UPLOAD_ERR_NO_FILE) {
        $errors[] = "Erreur lors du téléchargement du fichier joint";
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Insertion du message
            $stmt = $db->prepare("
                INSERT INTO messages 
                (expediteur_id, destinataire_id, sujet, message, piece_jointe)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $userId, 
                $destinataire_id, 
                $sujet, 
                $message,
                $piece_jointe
            ]);
            
            // Marquer comme non lu par le destinataire
            $messageId = $db->lastInsertId();
            $db->prepare("
                INSERT INTO messages_lus (message_id, user_id, lu)
                VALUES (?, ?, FALSE)
            ")->execute([$messageId, $destinataire_id]);
            
            $db->commit();
            
            $_SESSION['success'] = "Message envoyé avec succès" . ($piece_jointe ? " avec pièce jointe" : "");
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            $db->rollBack();
            $errors[] = "Erreur lors de l'envoi du message: " . $e->getMessage();
            error_log("Erreur envoi message: " . $e->getMessage());
            
            // Supprimer la pièce jointe uploadée en cas d'erreur
            if ($piece_jointe && file_exists("../../../images/messages/" . $piece_jointe)) {
                @unlink("../../../images/messages/" . $piece_jointe);
            }
        }
    }
}

require_once '../../../includes/header.php';
?>

<div class="container message-container">
    <h1><i class="fas fa-paper-plane"></i> Nouveau message</h1>
    
    <?php if (!empty($errors)): ?>
        <div class="alert danger">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= $error ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
    
    <form method="post" enctype="multipart/form-data" class="message-form">
        <div class="form-group">
            <label for="destinataire_id">Destinataire *</label>
            <select id="destinataire_id" name="destinataire_id" required class="select2">
                <option value="">Sélectionnez un client</option>
                <?php foreach ($clients as $client): ?>
                    <option value="<?= $client['id'] ?>" 
                        <?= isset($_POST['destinataire_id']) && $_POST['destinataire_id'] == $client['id'] ? 'selected' : '' ?>>
                        <div class="client-option">
                            <?php if (!empty($client['avatar'])): ?>
                                <img src="/images/avatars/<?= htmlspecialchars($client['avatar']) ?>" 
                                     alt="Avatar" class="client-avatar">
                            <?php else: ?>
                                <div class="client-avatar default">
                                    <?= strtoupper(substr($client['prenom'], 0, 1) . strtoupper(substr($client['nom'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <div class="client-info">
                                <strong><?= htmlspecialchars($client['prenom'] . ' ' . $client['nom']) ?></strong>
                                <small><?= htmlspecialchars($client['email']) ?></small>
                                <div class="client-meta">
                                    <span><?= $client['orders_count'] ?> commande(s)</span>
                                    <?php if ($client['last_order_date']): ?>
                                        <span>Dernière le <?= date('d/m/Y', strtotime($client['last_order_date'])) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="form-group">
            <label for="sujet">Sujet *</label>
            <input type="text" id="sujet" name="sujet" 
                   value="<?= htmlspecialchars($_POST['sujet'] ?? '') ?>" 
                   required maxlength="255">
        </div>
        
        <div class="form-group">
            <label for="message">Message *</label>
            <textarea id="message" name="message" rows="10" 
                      required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
        </div>
        
        <div class="form-group">
            <label for="piece_jointe">Pièce jointe (optionnelle)</label>
            <div class="file-upload">
                <input type="file" id="piece_jointe" name="piece_jointe" accept="image/*">
                <small>Formats acceptés: JPG, PNG, WEBP, GIF, SVG - Max 5MB</small>
            </div>
        </div>
        
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-paper-plane"></i> Envoyer
            </button>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-times"></i> Annuler
            </a>
        </div>
    </form>
</div>

<script>
// Script pour améliorer l'expérience utilisateur
document.addEventListener('DOMContentLoaded', function() {
    // Prévisualisation du fichier sélectionné
    const fileInput = document.getElementById('piece_jointe');
    fileInput.addEventListener('change', function(e) {
        if (this.files && this.files[0]) {
            const fileName = this.files[0].name;
            const nextElement = this.nextElementSibling;
            if (nextElement && nextElement.tagName === 'SMALL') {
                nextElement.textContent = 'Fichier sélectionné : ' + fileName;
            }
        }
    });
});
</script>

<?php require_once '../../../includes/footer.php']; ?>