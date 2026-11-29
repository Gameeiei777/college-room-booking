<?php
require __DIR__ . '/db.php';
require __DIR__ . '/notifications_helper.php';

if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'admin') {
    header('Location: admin_dashboard.php');
    exit;
}

$isLoggedIn = isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'teacher';
$userId = $isLoggedIn ? (int) $_SESSION['user_id'] : 0;
$userName = $isLoggedIn ? trim((string) ($_SESSION['full_name'] ?? 'ผู้ใช้งาน')) : '';
$userEmail = $isLoggedIn ? trim((string) ($_SESSION['email'] ?? '')) : '';

$selectedType = trim((string) ($_GET['room_type'] ?? 'all'));
if (!in_array($selectedType, ['all', 'ห้องประชุม', 'ห้องคอมพิวเตอร์'], true)) {
    $selectedType = 'all';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$justBooked = $isLoggedIn && (($_GET['booked'] ?? '') === '1');
$lastSummary = $justBooked ? ($_SESSION['last_booking_summary'] ?? null) : null;
if ($justBooked && isset($_SESSION['last_booking_summary'])) {
    unset($_SESSION['last_booking_summary']);
}

if ($isLoggedIn && $conn && $userId > 0) {
    $uCheck = $conn->query("SHOW TABLES LIKE 'users'");
    if ($uCheck && $uCheck->num_rows > 0) {
        $uStmt = $conn->prepare('SELECT full_name, email FROM users WHERE id = ? LIMIT 1');
        if ($uStmt) {
            $uStmt->bind_param('i', $userId);
            $uStmt->execute();
            $uRes = $uStmt->get_result();
            if ($uRow = $uRes->fetch_assoc()) {
                if (!empty($uRow['full_name'])) {
                    $userName = trim((string) $uRow['full_name']);
                }
                if ($userEmail === '' && !empty($uRow['email'])) {
                    $userEmail = trim((string) $uRow['email']);
                }
            }
            $uStmt->close();
        }
    }
}

$notifData = $isLoggedIn ? getTeacherNotifications($conn, $userEmail, $userId) : ['items' => [], 'unread_count' => 0];

function resolveDashboardRoomImage(?string $img): string
{
    $img = trim((string) $img);
    if ($img === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $img)) {
        return $img;
    }
    $clean = ltrim($img, '/\\');
    if (file_exists(__DIR__ . '/' . $clean)) {
        return $clean;
    }
    if (file_exists(__DIR__ . '/uploads/rooms/' . basename($clean))) {
        return 'uploads/rooms/' . basename($clean);
    }
    return '';
}

function detectDashboardRoomType(string $rawType, string $roomName, string $details): string
{
    $norm = trim($rawType);
    if ($norm === 'ห้องคอมพิวเตอร์' || mb_strpos(mb_strtolower($norm), 'คอม') !== false) {
        return 'ห้องคอมพิวเตอร์';
    }
    if ($norm === 'ห้องประชุม' || mb_strpos(mb_strtolower($norm), 'ประชุม') !== false) {
        return 'ห้องประชุม';
    }
    $combined = mb_strtolower($roomName . ' ' . $details);
    if (mb_strpos($combined, 'คอมพิวเตอร์') !== false || mb_strpos($combined, 'คอม') !== false) {
        return 'ห้องคอมพิวเตอร์';
    }
    return 'ห้องประชุม';
}

function getDashboardRoomStatus(string $rawStatus): array
{
    $norm = mb_strtolower(trim($rawStatus));
    if (in_array($norm, ['maintenance', 'unavailable', 'closed', 'ปิดปรับปรุง', 'ไม่ว่าง'], true)) {
        return ['label' => 'ปิดปรับปรุง', 'can_book' => false];
    }
    return ['label' => 'พร้อมใช้งาน', 'can_book' => true];
}

function normalizeSearchText(string $text): string
{
    $lower = mb_strtolower(trim($text), 'UTF-8');
    return (string) preg_replace('/\s+/u', '', $lower);
}

function formatSummaryThaiDate(string $ymd): string
{
    $ymd = trim($ymd);
    if ($ymd === '') {
        return '-';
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

$roomCols = [];
if ($conn) {
    $rcRes = $conn->query("SHOW COLUMNS FROM `rooms`");
    if ($rcRes) {
        while ($rcRow = $rcRes->fetch_assoc()) {
            $roomCols[$rcRow['Field']] = true;
        }
    }
}
$hasRoomTypeCol = isset($roomCols['room_type']);

$rooms = [];
$normalizedQuery = normalizeSearchText($searchQuery);
if ($conn) {
    $sql = $hasRoomTypeCol
        ? 'SELECT id, building_name, room_name, room_type, details, capacity, room_image, status FROM rooms ORDER BY id ASC'
        : 'SELECT id, building_name, room_name, details, capacity, room_image, status FROM rooms ORDER BY id ASC';
    $res = $conn->query($sql);
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $roomTypeLabel = detectDashboardRoomType(
                (string) ($r['room_type'] ?? ''),
                (string) ($r['room_name'] ?? ''),
                (string) ($r['details'] ?? '')
            );
            if ($selectedType !== 'all' && $roomTypeLabel !== $selectedType) {
                continue;
            }
            $roomNameStr = (string) ($r['room_name'] ?? '');
            if ($normalizedQuery !== '' && mb_strpos(normalizeSearchText($roomNameStr), $normalizedQuery) === false) {
                continue;
            }
            $rooms[] = [
                'id' => (int) ($r['id'] ?? 0),
                'room_name' => $roomNameStr,
                'room_type' => $roomTypeLabel,
                'building_name' => (string) ($r['building_name'] ?? ''),
                'capacity' => (int) ($r['capacity'] ?? 0),
                'room_image' => (string) ($r['room_image'] ?? ''),
                'status' => (string) ($r['status'] ?? 'available'),
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ระบบจองห้องประชุมและห้องคอมพิวเตอร์ | วิทยาลัยเทคนิคสุพรรณบุรี</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Prompt', sans-serif; }
    </style>
</head>
<body class="min-h-screen bg-[#fdf5f4] text-slate-900 flex flex-col">

    <!-- Top Navbar -->
    <header class="bg-white shadow-sm border-b border-slate-200">
        <div class="mx-auto flex h-24 max-w-7xl items-center justify-between px-6 sm:px-8">
            <a href="teacher_dashboard.php" class="flex items-center gap-4">
                <?php if (file_exists(__DIR__ . '/logo.png')): ?>
                    <img src="logo.png" alt="ตราวิทยาลัยเทคนิคสุพรรณบุรี" class="h-16 w-16 object-contain">
                <?php else: ?>
                    <div class="flex h-16 w-16 items-center justify-center rounded-full bg-red-900 text-sm font-bold text-amber-300">
                        SPTC
                    </div>
                <?php endif; ?>
                <div>
                    <div class="text-lg font-bold text-[#14234c] sm:text-xl">ระบบจองห้องประชุมและห้องคอมพิวเตอร์</div>
                    <div class="text-sm font-medium text-blue-700 underline sm:text-base">Meeting Room Booking System</div>
                </div>
            </a>

            <div class="flex items-center gap-4 sm:gap-6">
                <nav class="hidden md:flex items-center gap-4 text-base font-medium text-[#14234c]">
                    <a href="teacher_dashboard.php" class="rounded-lg bg-[#c4c4c4] px-5 py-2.5 font-semibold text-[#14234c]">หน้าหลัก</a>
                    <?php if ($isLoggedIn): ?>
                        <a href="my_bookings.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">ประวัติการจอง</a>
                    <?php endif; ?>
                </nav>

                <?php if ($isLoggedIn): ?>
                    <?php renderNotificationBell($notifData); ?>

                    <!-- Profile Dropdown -->
                    <div class="relative inline-block">
                        <button type="button" onclick="toggleProfileMenu()"
                                class="flex w-full items-center justify-between gap-3 rounded-xl bg-slate-100 px-4 py-2.5 text-base font-medium text-slate-900 hover:bg-slate-200">
                            <span class="flex items-center gap-2.5">
                                <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-800 text-sm text-white">👤</span>
                                <span><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                            <span id="profile_arrow">⌄</span>
                        </button>

                        <div id="profile_menu" class="hidden absolute left-0 right-0 z-30 w-full shadow-md">
                            <a href="profile.php" class="block w-full bg-slate-200 px-4 py-3 text-center text-sm font-medium text-slate-900 hover:bg-slate-300">
                                ข้อมูลส่วนตัว
                            </a>
                            <a href="logout.php" class="block w-full bg-[#e05252] px-4 py-3 text-center text-sm font-medium text-white hover:bg-red-600">
                                ออกจากระบบ
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="index.php"
                       class="inline-flex items-center gap-2.5 rounded-xl border border-slate-300 bg-slate-100 px-5 py-2.5 text-base font-semibold text-[#14234c] shadow-sm transition hover:bg-[#14234c] hover:text-white">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-slate-800 text-xs text-white">👤</span>
                        <span>ล็อคอิน</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Dark Navy Title Bar -->
    <section class="bg-[#14234c] py-6 text-white">
        <div class="mx-auto flex max-w-7xl items-center gap-3.5 px-6 sm:px-8">
            <span class="text-2xl">📅</span>
            <h1 class="text-xl font-semibold sm:text-2xl">ระบบจองห้องประชุมและห้องคอมพิวเตอร์</h1>
        </div>
    </section>

    <!-- Main Content -->
    <main class="mx-auto w-full max-w-7xl flex-1 px-6 py-8 sm:px-8">

        <!-- Room Type Filter & Search Bar -->
        <form method="get" action="teacher_dashboard.php" class="mb-8 rounded-2xl bg-[#3573d4] px-6 py-5 shadow-sm">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-end">
                <div class="md:col-span-4">
                    <label for="room_type" class="mb-2 block text-sm font-semibold text-white">ประเภทห้อง</label>
                    <select id="room_type" name="room_type" onchange="this.form.submit()"
                            class="w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-900 outline-none focus:border-blue-600">
                        <option value="all" <?= $selectedType === 'all' ? 'selected' : '' ?>>ทั้งหมด</option>
                        <option value="ห้องประชุม" <?= $selectedType === 'ห้องประชุม' ? 'selected' : '' ?>>ห้องประชุม</option>
                        <option value="ห้องคอมพิวเตอร์" <?= $selectedType === 'ห้องคอมพิวเตอร์' ? 'selected' : '' ?>>ห้องคอมพิวเตอร์</option>
                    </select>
                </div>

                <div class="md:col-span-8">
                    <label for="room_search" class="mb-2 block text-sm font-semibold text-white">ค้นหาห้อง</label>
                    <div class="relative flex items-center gap-2">
                        <div class="relative flex-1">
                            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">🔍</span>
                            <input id="room_search"
                                   name="q"
                                   type="text"
                                   value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>"
                                   placeholder="พิมพ์ชื่อห้อง เช่น ห้องประชุม1 หรือ ห้องคอมพิวเตอร์"
                                   autocomplete="off"
                                   class="w-full rounded-xl border border-slate-300 bg-white py-2.5 pl-10 pr-9 text-sm font-medium text-slate-900 outline-none focus:border-blue-600">
                            <button type="button"
                                    id="clear_search_btn"
                                    onclick="clearRoomSearch()"
                                    title="ล้างคำค้นหา"
                                    class="<?= $searchQuery !== '' ? '' : 'hidden' ?> absolute right-3 top-1/2 -translate-y-1/2 text-lg leading-none text-slate-400 hover:text-slate-700">
                                &times;
                            </button>
                        </div>
                        <button type="submit"
                                class="rounded-xl bg-[#14234c] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-950">
                            ค้นหา
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <!-- Rooms Grid -->
        <?php if (empty($rooms)): ?>
            <div class="rounded-2xl bg-white p-12 text-center text-slate-500 shadow-sm border border-slate-200">
                ไม่พบข้อมูลห้องที่ตรงกับเงื่อนไขที่เลือก
            </div>
        <?php else: ?>
            <div id="rooms_grid" class="grid grid-cols-1 gap-7 md:grid-cols-2">
                <?php foreach ($rooms as $rm): ?>
                    <?php
                        $imgSrc = resolveDashboardRoomImage($rm['room_image']);
                        $st = getDashboardRoomStatus($rm['status']);
                    ?>
                    <div class="room-card overflow-hidden rounded-2xl bg-white p-5 shadow-sm border border-slate-200 flex flex-col justify-between"
                         data-room-name="<?= htmlspecialchars($rm['room_name'], ENT_QUOTES, 'UTF-8') ?>">
                        <div>
                            <div class="group relative flex h-64 w-full items-center justify-center overflow-hidden rounded-xl bg-slate-100">
                                <?php if ($imgSrc !== ''): ?>
                                    <img src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>"
                                         alt="<?= htmlspecialchars($rm['room_name'], ENT_QUOTES, 'UTF-8') ?>"
                                         onclick="openImageZoom('<?= htmlspecialchars(addslashes($imgSrc), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($rm['room_name']), ENT_QUOTES, 'UTF-8') ?>')"
                                         title="คลิกเพื่อดูรูปใหญ่"
                                         class="h-full w-full cursor-zoom-in object-cover transition-transform duration-300 group-hover:scale-105"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                    <span class="hidden text-base font-medium text-slate-500">
                                        รูปภาพ <?= htmlspecialchars($rm['room_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <span class="pointer-events-none absolute bottom-3 right-3 rounded-full bg-slate-900/70 px-3 py-1 text-xs font-medium text-white opacity-0 transition group-hover:opacity-100">
                                        🔍 คลิกเพื่อดูรูปใหญ่
                                    </span>
                                <?php else: ?>
                                    <span class="text-base font-medium text-slate-500">
                                        รูปภาพ <?= htmlspecialchars($rm['room_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h2 class="mt-4 text-xl font-bold text-slate-900">
                                <?= htmlspecialchars($rm['room_name'], ENT_QUOTES, 'UTF-8') ?>
                            </h2>
                        </div>

                        <div class="mt-5 grid grid-cols-1 gap-3 <?= $isLoggedIn ? 'sm:grid-cols-2' : '' ?>">
                            <a href="Room_information.php?room_id=<?= (int) $rm['id'] ?>"
                               class="flex w-full items-center justify-center rounded-xl bg-slate-200 py-3 text-base font-semibold text-slate-800 transition hover:bg-slate-300">
                                ดูรายละเอียด
                            </a>

                            <?php if ($isLoggedIn): ?>
                                <?php if ($st['can_book']): ?>
                                    <a href="Reserve.php?room_id=<?= (int) $rm['id'] ?>"
                                       class="flex w-full items-center justify-center rounded-xl bg-[#7ee687] py-3 text-base font-semibold text-slate-950 transition hover:bg-[#65d970]">
                                        จองห้อง
                                    </a>
                                <?php else: ?>
                                    <span class="flex w-full cursor-not-allowed items-center justify-center rounded-xl bg-slate-300 py-3 text-base font-semibold text-slate-500">
                                        ปิดปรับปรุง
                                    </span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div id="no_search_results" class="hidden rounded-2xl bg-white p-12 text-center text-slate-500 shadow-sm border border-slate-200">
                ไม่พบห้องประชุมที่ตรงกับคำค้นหา "<span id="no_search_term" class="font-semibold text-slate-800"></span>"
            </div>
        <?php endif; ?>

    </main>

    <!-- Booking Completed Modal Box -->
    <?php if ($justBooked): ?>
        <div id="bookingSuccessModal"
             onclick="if (event.target === this) closeBookingSuccessModal();"
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm">
            <div class="w-full max-w-md rounded-2xl border-2 border-emerald-400 bg-white p-7 shadow-2xl">
                <div class="flex flex-col items-center text-center">
                    <h2 class="text-2xl font-bold text-slate-900">การจองเสร็จสิ้น</h2>
                    <p class="mt-1 text-sm text-slate-600">ระบบได้บันทึกคำขอจองห้องของคุณเรียบร้อยแล้ว</p>
                </div>

                <?php if ($lastSummary): ?>
                    <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm space-y-2">
                        <div class="flex justify-between gap-3">
                            <span class="text-slate-500">ห้อง</span>
                            <span class="font-semibold text-slate-900 text-right"><?= htmlspecialchars($lastSummary['room_name'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-slate-500">หัวข้อ</span>
                            <span class="font-semibold text-slate-900 text-right"><?= htmlspecialchars($lastSummary['topic'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-slate-500">วันที่</span>
                            <span class="font-semibold text-slate-900 text-right"><?= htmlspecialchars(formatSummaryThaiDate((string) ($lastSummary['booking_date'] ?? '')), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-slate-500">ช่วงเวลา</span>
                            <span class="font-semibold text-slate-900 text-right"><?= htmlspecialchars(implode(', ', $lastSummary['time_slots'] ?? []), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="flex justify-between gap-3 border-t border-slate-200 pt-2">
                            <span class="text-slate-500">สถานะ</span>
                            <span class="inline-flex items-center rounded-full bg-amber-100 px-3 py-0.5 text-xs font-semibold text-amber-800">
                                <?= htmlspecialchars($lastSummary['status'] ?? 'รอดำเนินการ', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="mt-6 grid grid-cols-2 gap-3">
                    <button type="button"
                            onclick="closeBookingSuccessModal()"
                            class="rounded-xl bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-800 transition hover:bg-slate-300">
                        ตกลง
                    </button>
                    <a href="my_bookings.php"
                       class="flex items-center justify-center rounded-xl bg-[#5475e8] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-600">
                        ดูประวัติการจอง
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Image Zoom Lightbox Modal -->
    <div id="imageZoomModal"
         onclick="if (event.target === this) closeImageZoom();"
         class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-950/80 p-4 backdrop-blur-sm select-none">
        <div class="relative max-w-5xl w-full flex flex-col items-center">
            <div class="mb-3 flex w-full items-center justify-end">
                <button type="button"
                        onclick="closeImageZoom()"
                        aria-label="ปิดรูปขยาย"
                        class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-white/90 text-xl font-bold text-slate-900 shadow-lg transition hover:bg-white">
                    &times;
                </button>
            </div>
            <div id="zoomViewport" class="relative flex max-h-[80vh] w-full items-center justify-center overflow-hidden rounded-2xl">
                <img id="zoomModalImg"
                     src=""
                     alt=""
                     ondblclick="toggleImageZoom(event)"
                     draggable="false"
                     class="max-h-[80vh] w-auto max-w-full cursor-zoom-in rounded-2xl bg-white object-contain shadow-2xl transition-transform duration-200 ease-out">
            </div>
            <p id="zoomModalCaption" class="mt-3 rounded-full bg-slate-900/75 px-4 py-1.5 text-sm font-medium text-white"></p>
        </div>
    </div>

    <!-- Footer -->
    <footer class="bg-[#14234c] py-8 text-white">
        <div class="mx-auto flex max-w-7xl items-center gap-4 px-6 sm:px-8">
            <?php if (file_exists(__DIR__ . '/logo.png')): ?>
                <img src="logo.png" alt="ตราวิทยาลัยเทคนิคสุพรรณบุรี" class="h-16 w-16 object-contain">
            <?php else: ?>
                <div class="flex h-16 w-16 items-center justify-center rounded-full bg-red-900 text-sm font-bold text-amber-300">
                    SPTC
                </div>
            <?php endif; ?>
            <div>
                <div class="text-lg font-semibold sm:text-xl">วิทยาลัยเทคนิคสุพรรณบุรี</div>
                <div class="text-sm text-slate-300 sm:text-base">Suphan Buri Technical College</div>
            </div>
        </div>
    </footer>

    <script>
    let isZoomed = false;
    let panX = 0;
    let panY = 0;
    let isDragging = false;
    let dragStartX = 0;
    let dragStartY = 0;

    function applyZoomTransform() {
        const img = document.getElementById('zoomModalImg');
        if (!img) return;
        if (isZoomed) {
            img.style.transform = `translate(${panX}px, ${panY}px) scale(2)`;
            img.classList.remove('cursor-zoom-in');
            img.classList.add('cursor-grab');
        } else {
            panX = 0;
            panY = 0;
            isDragging = false;
            img.style.transform = 'translate(0px, 0px) scale(1)';
            img.classList.remove('cursor-grab', 'cursor-grabbing');
            img.classList.add('cursor-zoom-in');
        }
    }

    function toggleImageZoom(event) {
        if (event) event.stopPropagation();
        isZoomed = !isZoomed;
        applyZoomTransform();
    }

    function openImageZoom(src, caption) {
        const modal = document.getElementById('imageZoomModal');
        const img = document.getElementById('zoomModalImg');
        const cap = document.getElementById('zoomModalCaption');
        isZoomed = false;
        applyZoomTransform();
        img.src = src;
        img.alt = caption || '';
        cap.textContent = caption || '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeImageZoom() {
        const modal = document.getElementById('imageZoomModal');
        isZoomed = false;
        applyZoomTransform();
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    (function initZoomPan() {
        const img = document.getElementById('zoomModalImg');
        if (!img) return;

        img.addEventListener('mousedown', function(e) {
            if (!isZoomed || e.button !== 0) return;
            isDragging = true;
            dragStartX = e.clientX - panX;
            dragStartY = e.clientY - panY;
            img.classList.remove('cursor-grab');
            img.classList.add('cursor-grabbing');
        });

        document.addEventListener('mousemove', function(e) {
            if (!isDragging || !isZoomed) return;
            panX = e.clientX - dragStartX;
            panY = e.clientY - dragStartY;
            img.style.transform = `translate(${panX}px, ${panY}px) scale(2)`;
        });

        document.addEventListener('mouseup', function() {
            if (!isDragging) return;
            isDragging = false;
            if (isZoomed) {
                img.classList.remove('cursor-grabbing');
                img.classList.add('cursor-grab');
            }
        });
    })();

    function closeBookingSuccessModal() {
        const modal = document.getElementById('bookingSuccessModal');
        if (modal) {
            modal.classList.add('hidden');
        }
        if (window.history && window.history.replaceState) {
            const url = new URL(window.location.href);
            url.searchParams.delete('booked');
            window.history.replaceState({}, '', url.toString());
        }
    }

    function normalizeSearch(str) {
        return (str || '').toLowerCase().replace(/\s+/g, '');
    }

    function filterRoomCards() {
        const input = document.getElementById('room_search');
        const clearBtn = document.getElementById('clear_search_btn');
        const cards = document.querySelectorAll('.room-card');
        const emptyBox = document.getElementById('no_search_results');
        const emptyTerm = document.getElementById('no_search_term');

        if (!input) return;

        const rawVal = input.value.trim();
        const normVal = normalizeSearch(rawVal);

        if (clearBtn) {
            clearBtn.classList.toggle('hidden', rawVal === '');
        }

        if (cards.length === 0) return;

        let visibleCount = 0;
        cards.forEach(card => {
            const roomName = card.getAttribute('data-room-name') || '';
            const match = (normVal === '' || normalizeSearch(roomName).includes(normVal));
            card.classList.toggle('hidden', !match);
            if (match) visibleCount++;
        });

        if (emptyBox && emptyTerm) {
            emptyTerm.textContent = rawVal;
            emptyBox.classList.toggle('hidden', visibleCount > 0);
        }
    }

    function clearRoomSearch() {
        const input = document.getElementById('room_search');
        if (input) {
            input.value = '';
            filterRoomCards();
            input.focus();
        }
    }

    const searchInput = document.getElementById('room_search');
    if (searchInput) {
        searchInput.addEventListener('input', filterRoomCards);
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeImageZoom();
            closeBookingSuccessModal();
        }
    });

    function toggleProfileMenu() {
        const notifMenu = document.getElementById('notif_menu');
        if (notifMenu) {
            notifMenu.classList.add('hidden');
        }
        const menu = document.getElementById('profile_menu');
        if (menu) {
            menu.classList.toggle('hidden');
        }
    }

    document.addEventListener('click', function(event) {
        const menu = document.getElementById('profile_menu');
        const btn = event.target.closest('button[onclick="toggleProfileMenu()"]');
        if (!btn && menu && !menu.contains(event.target)) {
            menu.classList.add('hidden');
        }
    });
    </script>

</body>
</html>