<?php
require_once '../../../includes/db.php';
require_once '../../../includes/functions.php';
require_once '../../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];
$messageId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Récupérer le message
$stmt = $db->prepare("
    SELECT m.*, u.prenom as expediteur_prenom, u.nom as expediteur_nom, u.email as expediteur_email
    FROM messages m
    JOIN users u ON m.expediteur_id = u.id
    WHERE m.id = ? AND m.destinataire_id = ?
");
$stmt->execute([$messageId, $userId]);
$message = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$message) {
    header('Location: index.php');
    exit;
}

// Marquer comme lu si ce n'est pas déjà fait
if (!$message['lu']) {
    $db->prepare("UPDATE messages SET lu = TRUE WHERE id = ?")->execute([$messageId]);
}

// Récupérer les pièces jointes du message
$attachments = [];
if (!empty($message['piece_jointe'])) {
    $attachments = json_decode($message['piece_jointe'], true);
    if (!is_array($attachments)) {
        $attachments = [];
    }
}

require_once '../../../includes/header.php';
?>

<div class="container">
    <h1><?= htmlspecialchars($message['sujet']) ?></h1>
    
    <div class="message-header">
        <div class="sender-info">
            <strong>De:</strong> <?= htmlspecialchars($message['expediteur_prenom'] . ' ' . $message['expediteur_nom']) ?>
            <small><?= htmlspecialchars($message['expediteur_email']) ?></small>
        </div>
        <div class="message-date">
            <?= date('d/m/Y H:i', strtotime($message['created_at'])) ?>
        </div>
    </div>
    
    <div class="message-content">
        <?= nl2br(htmlspecialchars($message['message'])) ?>
    </div>
    
    <?php if (!empty($attachments)): ?>
    <div class="message-attachments">
        <h3>Pièces jointes</h3>
        <div class="attachments-grid">
            <?php foreach ($attachments as $attachment): 
                $filePath = '/public/images/uploads/' . $attachment['filename'];
                $thumbnailPath = '/public/images/uploads/thumb_' . $attachment['filename'];
                $isImage = in_array($attachment['mime_type'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml']);
            ?>
                <div class="attachment-item">
                    <?php if ($isImage): ?>
                        <a href="<?= htmlspecialchars($filePath) ?>" target="_blank" rel="noopener noreferrer">
                            <img src="<?= htmlspecialchars(file_exists($_SERVER['DOCUMENT_ROOT'] . $thumbnailPath) ? $thumbnailPath : $filePath) ?>" 
                                 alt="Pièce jointe" class="img-thumbnail">
                        </a>
                    <?php else: ?>
                        <div class="file-icon">
                            <i class="fas fa-file-alt"></i>
                        </div>
                    <?php endif; ?>
                    <div class="attachment-info">
                        <a href="<?= htmlspecialchars($filePath) ?>" download>
                            <?= htmlspecialchars($attachment['original_name'] ?? $attachment['filename']) ?>
                        </a>
                        <small><?= formatFileSize($attachment['size'] ?? 0) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="message-actions">
        <a href="envoyer.php?reply_to=<?= $message['id'] ?>" class="btn">Répondre</a>
        <a href="index.php" class="btn">Retour</a>
    </div>
</div>

<?php require_once '../../../includes/footer.php'; ?>