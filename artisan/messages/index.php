<?php
require_once '../../includes/db.php';
require_once '../../includes/functions.php';
//require_once '../../../includes/auth.php';

if (!isArtisan()) {
    header('Location: /public/login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Mark unread messages as read when accessing inbox
$db->prepare("UPDATE messages SET lu = TRUE WHERE destinataire_id = ? AND lu = FALSE")->execute([$userId]);

// Get message statistics
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_messages,
        SUM(CASE WHEN lu = FALSE THEN 1 ELSE 0 END) as unread_count,
        (SELECT COUNT(*) FROM messages WHERE expediteur_id = ?) as sent_count
    FROM messages 
    WHERE destinataire_id = ?
");
$stmt->execute([$userId, $userId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get messages with pagination
$perPage = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $perPage;

$stmt = $db->prepare("
    SELECT m.*, 
           u.prenom as expediteur_prenom, 
           u.nom as expediteur_nom,
           u.avatar as expediteur_avatar
    FROM messages m
    JOIN users u ON m.expediteur_id = u.id
    WHERE m.destinataire_id = ?
    ORDER BY m.created_at DESC
    LIMIT ? OFFSET ?
");
$stmt->bindValue(1, $userId, PDO::PARAM_INT);
$stmt->bindValue(2, $perPage, PDO::PARAM_INT);
$stmt->bindValue(3, $offset, PDO::PARAM_INT);
$stmt->execute();

$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count total messages for pagination
$stmt = $db->prepare("
    SELECT COUNT(*) FROM messages WHERE destinataire_id = ?
");
$stmt->execute([$userId]);
$totalMessages = $stmt->fetchColumn();
$totalPages = ceil($totalMessages / $perPage);

require_once '../../includes/header.php';
?>

<div class="container messages-container">
    <div class="messages-header">
        <h1><i class="fas fa-inbox"></i> Boîte de réception</h1>
        
        <div class="messages-stats">
            <div class="stat-item">
                <i class="fas fa-envelope"></i> <?= $stats['total_messages'] ?> messages
            </div>
            <div class="stat-item">
                <i class="fas fa-envelope-open-text"></i> <?= $stats['unread_count'] ?> non lus
            </div>
            <div class="stat-item">
                <i class="fas fa-paper-plane"></i> <?= $stats['sent_count'] ?> envoyés
            </div>
        </div>
    </div>
    
    <div class="messages-actions">
        <a href="envoyer.php" class="btn btn-primary">
            <i class="fas fa-plus"></i> Nouveau message
        </a>
        <div class="filters">
            <a href="?filter=all" class="btn-filter <?= !isset($_GET['filter']) || $_GET['filter'] === 'all' ? 'active' : '' ?>">
                Tous
            </a>
            <a href="?filter=unread" class="btn-filter <?= ($_GET['filter'] ?? '') === 'unread' ? 'active' : '' ?>">
                Non lus
            </a>
        </div>
    </div>
    
    <?php if (!empty($messages)): ?>
        <div class="messages-list">
            <?php foreach ($messages as $message): ?>
                <div class="message-card <?= $message['lu'] ? '' : 'unread' ?>">
                    <div class="message-avatar">
                        <?php if (!empty($message['expediteur_avatar'])): ?>
                            <img src="/images/avatars/<?= htmlspecialchars($message['expediteur_avatar']) ?>" 
                                 alt="<?= htmlspecialchars($message['expediteur_prenom'] . ' ' . $message['expediteur_nom']) ?>">
                        <?php else: ?>
                            <div class="avatar-default">
                                <?= strtoupper(substr($message['expediteur_prenom'], 0, 1) . substr($message['expediteur_nom'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="message-content">
                        <div class="message-header">
                            <h3>
                                <a href="voir.php?id=<?= $message['id'] ?>">
                                    <?= htmlspecialchars($message['sujet']) ?>
                                </a>
                            </h3>
                            <div class="message-meta">
                                <span class="message-sender">
                                    <?= htmlspecialchars($message['expediteur_prenom'] . ' ' . $message['expediteur_nom']) ?>
                                </span>
                                <span class="message-date">
                                    <?= date('d/m/Y H:i', strtotime($message['created_at'])) ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="message-preview">
                            <?= nl2br(htmlspecialchars(substr($message['message'], 0, 200))) ?>...
                        </div>
                    </div>
                    
                    <div class="message-actions">
                        <a href="voir.php?id=<?= $message['id'] ?>" class="btn-action" title="Voir">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="envoyer.php?reply=<?= $message['id'] ?>" class="btn-action" title="Répondre">
                            <i class="fas fa-reply"></i>
                        </a>
                        <a href="supprimer.php?id=<?= $message['id'] ?>" class="btn-action danger" 
                           title="Supprimer" onclick="return confirm('Supprimer ce message ?')">
                            <i class="fas fa-trash-alt"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page-1 ?><?= isset($_GET['filter']) ? '&filter='.$_GET['filter'] : '' ?>" 
                       class="page-link">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="?page=<?= $i ?><?= isset($_GET['filter']) ? '&filter='.$_GET['filter'] : '' ?>" 
                       class="page-link <?= $i == $page ? 'active' : '' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                
                <?php if ($page < $totalPages): ?>
                    <a href="?page=<?= $page+1 ?><?= isset($_GET['filter']) ? '&filter='.$_GET['filter'] : '' ?>" 
                       class="page-link">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-envelope-open fa-4x"></i>
            <h3>Aucun message</h3>
            <p>Votre boîte de réception est vide. Envoyez votre premier message à un client.</p>
            <a href="envoyer.php" class="btn btn-primary">
                <i class="fas fa-paper-plane"></i> Nouveau message
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>