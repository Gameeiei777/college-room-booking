<?php

function ensureNotificationReadsTable(?mysqli $conn): bool
{
    if (!$conn) {
        return false;
    }
    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS `notification_reads` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `user_email` varchar(100) NOT NULL,
                `booking_id` int(11) NOT NULL,
                `status_seen` varchar(30) NOT NULL,
                `read_at` timestamp NULL DEFAULT current_timestamp(),
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_user_booking` (`user_email`, `booking_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function normalizeNotifBookingStatus(string $raw): string
{
    $norm = mb_strtolower(trim($raw));
    if (in_array($norm, ['approved', 'approve', 'completed', 'อนุมัติ', 'อนุมัติแล้ว', 'เสร็จสิ้น', 'เสร็จสิ้นการจอง'], true)) {
        return 'approved';
    }
    if (in_array($norm, ['rejected', 'reject', 'ปฏิเสธ', 'ปฏิเสธแล้ว', 'ไม่อนุมัติ'], true)) {
        return 'rejected';
    }
    return 'other';
}

function formatNotifThaiShortDate(string $ymd): string
{
    $ymd = trim($ymd);
    if ($ymd === '') {
        return '';
    }
    $parts = explode('-', $ymd);
    if (count($parts) !== 3) {
        return $ymd;
    }
    $d = str_pad((string) (int) $parts[2], 2, '0', STR_PAD_LEFT);
    $m = str_pad((string) (int) $parts[1], 2, '0', STR_PAD_LEFT);
    $yShort = substr((string) ((int) $parts[0] + 543), -2);
    return "{$d}/{$m}/{$yShort}";
}

function getTeacherNotifications(?mysqli $conn, string $userEmail, int $userId = 0): array
{
    $result = ['items' => [], 'unread_count' => 0];
    $userEmail = trim($userEmail);

    if (!$conn || ($userEmail === '' && $userId <= 0)) {
        return $result;
    }

    $bCheck = $conn->query("SHOW TABLES LIKE 'bookings'");
    if (!$bCheck || $bCheck->num_rows === 0) {
        return $result;
    }

    $cols = [];
    $cRes = $conn->query("SHOW COLUMNS FROM `bookings`");
    if ($cRes) {
        while ($row = $cRes->fetch_assoc()) {
            $cols[$row['Field']] = true;
        }
    }

    if (!isset($cols['status'])) {
        return $result;
    }

    $hasReads = ensureNotificationReadsTable($conn);
    $readMap = [];
    if ($hasReads && $userEmail !== '') {
        $rStmt = $conn->prepare('SELECT booking_id, status_seen FROM notification_reads WHERE LOWER(user_email) = LOWER(?)');
        if ($rStmt) {
            $rStmt->bind_param('s', $userEmail);
            $rStmt->execute();
            $rRes = $rStmt->get_result();
            while ($rRow = $rRes->fetch_assoc()) {
                $readMap[(int) $rRow['booking_id']] = (string) $rRow['status_seen'];
            }
            $rStmt->close();
        }
    }

    $selectCols = ['id', 'status', 'booking_date'];
    foreach (['room_name', 'room_type', 'topic', 'purpose', 'time_slot', 'start_time', 'end_time'] as $opt) {
        if (isset($cols[$opt])) {
            $selectCols[] = $opt;
        }
    }

    $where = '';
    $types = '';
    $params = [];

    if (isset($cols['user_id']) && $userId > 0) {
        $where = 'user_id = ?';
        $types = 'i';
        $params[] = $userId;
    } elseif (isset($cols['booker_email']) && $userEmail !== '') {
        $where = 'LOWER(booker_email) = LOWER(?)';
        $types = 's';
        $params[] = $userEmail;
    } else {
        return $result;
    }

    $sql = 'SELECT ' . implode(', ', $selectCols) . " FROM bookings WHERE {$where} ORDER BY id DESC LIMIT 20";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $result;
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $statusKey = normalizeNotifBookingStatus((string) ($row['status'] ?? ''));
        if (!in_array($statusKey, ['approved', 'rejected'], true)) {
            continue;
        }

        $bId = (int) ($row['id'] ?? 0);
        $roomDisplay = trim((string) ($row['room_name'] ?? ($row['room_type'] ?? 'ห้องประชุม')));
        $topicVal = trim((string) ($row['topic'] ?? ($row['purpose'] ?? '-'))) ?: '-';
        $dateText = formatNotifThaiShortDate((string) ($row['booking_date'] ?? ''));

        $timeText = trim((string) ($row['time_slot'] ?? ''));
        if ($timeText === '' && !empty($row['start_time']) && !empty($row['end_time'])) {
            $timeText = substr((string) $row['start_time'], 0, 5) . ' - ' . substr((string) $row['end_time'], 0, 5);
        }

        $seenStatus = $readMap[$bId] ?? '';
        $isUnread = ($seenStatus !== $statusKey);
        if ($isUnread) {
            $result['unread_count']++;
        }

        $result['items'][] = [
            'booking_id' => $bId,
            'status_key' => $statusKey,
            'title' => $statusKey === 'approved'
                ? 'การจองของคุณได้รับการอนุมัติแล้ว'
                : 'คำขอจองห้องไม่ได้รับการอนุมัติ',
            'room_name' => $roomDisplay,
            'topic' => $topicVal,
            'date_text' => $dateText,
            'time_text' => $timeText,
            'is_unread' => $isUnread,
        ];
    }
    $stmt->close();

    return $result;
}

function renderNotificationBell(array $notifData): void
{
    $items = $notifData['items'] ?? [];
    $unreadCount = (int) ($notifData['unread_count'] ?? 0);
    ?>
    <div class="relative inline-block" id="notif_wrapper">
        <button type="button"
                id="notif_bell_btn"
                onclick="toggleNotifMenu()"
                aria-label="การแจ้งเตือน"
                class="relative inline-flex h-11 w-11 items-center justify-center rounded-xl bg-slate-100 text-slate-700 transition hover:bg-slate-200 hover:text-[#14234c]">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            </svg>
            <span id="notif_badge"
                  class="<?= $unreadCount > 0 ? '' : 'hidden' ?> absolute -right-1 -top-1 inline-flex min-w-[20px] h-5 items-center justify-center rounded-full bg-rose-600 px-1.5 text-xs font-bold text-white shadow">
                <?= $unreadCount > 99 ? '99+' : $unreadCount ?>
            </span>
        </button>

        <div id="notif_menu"
             class="hidden absolute right-0 mt-2 w-80 sm:w-96 z-40 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-4 py-3">
                <div class="flex items-center gap-2 font-semibold text-slate-900">
                    <span>🔔</span>
                    <span>การแจ้งเตือน</span>
                </div>
                <?php if ($unreadCount > 0): ?>
                    <button type="button"
                            id="notif_mark_all_btn"
                            onclick="markAllNotifsRead()"
                            class="text-xs font-medium text-blue-700 hover:underline">
                        อ่านทั้งหมดแล้ว
                    </button>
                <?php endif; ?>
            </div>

            <div class="max-h-80 overflow-y-auto divide-y divide-slate-100" id="notif_list">
                <?php if (empty($items)): ?>
                    <div class="px-4 py-8 text-center text-sm text-slate-500">
                        ยังไม่มีการแจ้งเตือนสถานะการจอง
                    </div>
                <?php else: ?>
                    <?php foreach ($items as $it): ?>
                        <?php
                            $isApproved = ($it['status_key'] === 'approved');
                            $bgUnread = $it['is_unread'] ? 'bg-blue-50/70' : 'bg-white';
                        ?>
                        <a href="my_bookings.php"
                           onclick="return handleNotifClick(event, <?= (int) $it['booking_id'] ?>, '<?= htmlspecialchars($it['status_key'], ENT_QUOTES, 'UTF-8') ?>', 'my_bookings.php')"
                           data-notif-item="<?= (int) $it['booking_id'] ?>"
                           class="block px-4 py-3.5 transition hover:bg-slate-50 <?= $bgUnread ?>">
                            <div class="flex items-start gap-3">
                                <span class="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold <?= $isApproved ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                                    <?= $isApproved ? '✓' : '✕' ?>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-sm font-semibold <?= $isApproved ? 'text-emerald-800' : 'text-rose-800' ?>">
                                            <?= htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                        <?php if ($it['is_unread']): ?>
                                            <span class="notif-dot inline-block h-2.5 w-2.5 shrink-0 rounded-full bg-blue-600"></span>
                                        <?php endif; ?>
                                    </div>
                                    <p class="mt-0.5 text-xs font-medium text-slate-700">
                                        <?= htmlspecialchars($it['room_name'], ENT_QUOTES, 'UTF-8') ?> • หัวข้อ: <?= htmlspecialchars($it['topic'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        วันที่ <?= htmlspecialchars($it['date_text'], ENT_QUOTES, 'UTF-8') ?>
                                        <?= $it['time_text'] !== '' ? ' (' . htmlspecialchars($it['time_text'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                                    </p>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <a href="my_bookings.php"
               class="block border-t border-slate-100 bg-slate-50 px-4 py-2.5 text-center text-xs font-semibold text-blue-700 hover:bg-slate-100">
                ดูประวัติการจองทั้งหมด
            </a>
        </div>
    </div>

    <script>
    function toggleNotifMenu() {
        const notifMenu = document.getElementById('notif_menu');
        const profileMenu = document.getElementById('profile_menu');
        if (profileMenu) {
            profileMenu.classList.add('hidden');
        }
        if (notifMenu) {
            notifMenu.classList.toggle('hidden');
        }
    }

    function markAllNotifsRead() {
        fetch('notifications_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=mark_all_read'
        }).then(() => {
            const badge = document.getElementById('notif_badge');
            if (badge) badge.classList.add('hidden');
            const markBtn = document.getElementById('notif_mark_all_btn');
            if (markBtn) markBtn.classList.add('hidden');
            document.querySelectorAll('#notif_list .notif-dot').forEach(dot => dot.remove());
            document.querySelectorAll('#notif_list [data-notif-item]').forEach(el => {
                el.classList.remove('bg-blue-50/70');
                el.classList.add('bg-white');
            });
        }).catch(() => {});
    }

    function handleNotifClick(event, bookingId, statusKey, targetUrl) {
        event.preventDefault();
        const body = new URLSearchParams({
            action: 'mark_one_read',
            booking_id: String(bookingId),
            status_key: String(statusKey)
        });
        fetch('notifications_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
            keepalive: true
        }).finally(() => {
            window.location.href = targetUrl;
        });
        return false;
    }

    document.addEventListener('click', function(event) {
        const wrapper = document.getElementById('notif_wrapper');
        const menu = document.getElementById('notif_menu');
        if (wrapper && menu && !wrapper.contains(event.target)) {
            menu.classList.add('hidden');
        }
    });
    </script>
    <?php
}
