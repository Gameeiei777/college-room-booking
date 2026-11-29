<?php
require __DIR__ . '/db.php';
require __DIR__ . '/notifications_helper.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'teacher') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$userEmail = trim((string) ($_SESSION['email'] ?? ''));

if ($userEmail === '' && $conn && $userId > 0) {
    $uStmt = $conn->prepare('SELECT email FROM users WHERE id = ? LIMIT 1');
    if ($uStmt) {
        $uStmt->bind_param('i', $userId);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($uRow = $uRes->fetch_assoc()) {
            $userEmail = trim((string) ($uRow['email'] ?? ''));
        }
        $uStmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$conn || $userEmail === '') {
    echo json_encode(['ok' => false]);
    exit;
}

ensureNotificationReadsTable($conn);
$action = trim((string) ($_POST['action'] ?? ''));

if ($action === 'mark_one_read') {
    $bookingId = (int) ($_POST['booking_id'] ?? 0);
    $statusKey = trim((string) ($_POST['status_key'] ?? 'approved'));
    if (!in_array($statusKey, ['approved', 'rejected'], true)) {
        $statusKey = 'approved';
    }

    if ($bookingId > 0) {
        $stmt = $conn->prepare(
            'INSERT INTO notification_reads (user_email, booking_id, status_seen)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE status_seen = VALUES(status_seen), read_at = CURRENT_TIMESTAMP'
        );
        if ($stmt) {
            $stmt->bind_param('sis', $userEmail, $bookingId, $statusKey);
            $stmt->execute();
            $stmt->close();
        }
    }
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'mark_all_read') {
    $notifData = getTeacherNotifications($conn, $userEmail, $userId);
    $stmt = $conn->prepare(
        'INSERT INTO notification_reads (user_email, booking_id, status_seen)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE status_seen = VALUES(status_seen), read_at = CURRENT_TIMESTAMP'
    );
    if ($stmt) {
        foreach ($notifData['items'] as $item) {
            $bId = (int) $item['booking_id'];
            $sKey = (string) $item['status_key'];
            $stmt->bind_param('sis', $userEmail, $bId, $sKey);
            $stmt->execute();
        }
        $stmt->close();
    }
    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['ok' => false]);
