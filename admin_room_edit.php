<?php
require __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: index.php');
    exit;
}

$adminName = $_SESSION['full_name'] ?? 'ผู้ดูแลระบบ';
$roomId = (int) ($_GET['id'] ?? $_GET['room_id'] ?? $_POST['room_id'] ?? 0);
$roomNameParam = trim((string) ($_GET['room_name'] ?? ''));
$flashError = '';
$justSaved = (($_GET['saved'] ?? '') === '1');

$uploadDir = __DIR__ . '/uploads/rooms';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}

function resolveEditRoomImageSrc(?string $img): string
{
    $img = trim((string) $img);
    if ($img === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $img)) {
        return $img;
    }
    $cleanPath = ltrim($img, '/\\');
    if (file_exists(__DIR__ . '/' . $cleanPath)) {
        return $cleanPath;
    }
    if (file_exists(__DIR__ . '/uploads/rooms/' . basename($img))) {
        return 'uploads/rooms/' . basename($img);
    }
    return '';
}

function handleSingleRoomImageUpload(string $fieldName, string $targetDir, string $existingValue = ''): array
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return ['ok' => true, 'filename' => $existingValue];
    }

    $err = (int) ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => $existingValue];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'อัปโหลดรูปภาพห้องไม่สำเร็จ (รหัสข้อผิดพลาด: ' . $err . ')'];
    }

    $tmpName = (string) ($_FILES[$fieldName]['tmp_name'] ?? '');
    $origName = (string) ($_FILES[$fieldName]['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    if (!in_array($ext, $allowedExt, true)) {
        return ['ok' => false, 'error' => 'รองรับไฟล์รูปภาพนามสกุล JPG, JPEG, PNG, WEBP, GIF เท่านั้น'];
    }

    if (!is_dir($targetDir) && !@mkdir($targetDir, 0777, true)) {
        return ['ok' => false, 'error' => 'ไม่สามารถสร้างโฟลเดอร์เก็บไฟล์รูปภาพได้'];
    }

    $newFileName = 'room_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $newFileName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        return ['ok' => false, 'error' => 'ไม่สามารถบันทึกไฟล์รูปภาพลงเครื่องได้'];
    }

    return ['ok' => true, 'filename' => 'uploads/rooms/' . $newFileName];
}

function normalizeEditRoomType(string $rawType, string $roomName = '', string $details = ''): string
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

function stripEditTypePrefix(string $text): string
{
    $cleaned = preg_replace('/^\[ประเภท:\s*(ห้องประชุม|ห้องคอมพิวเตอร์)\]\s*/u', '', trim($text));
    return trim((string) $cleaned);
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn && $roomId > 0) {
    $roomType = normalizeEditRoomType((string) ($_POST['room_type'] ?? 'ห้องประชุม'));
    $buildingName = trim((string) ($_POST['building_name'] ?? ''));
    $roomName = trim((string) ($_POST['room_name'] ?? ''));
    $detailsToSave = stripEditTypePrefix((string) ($_POST['details'] ?? ''));
    $capacity = max(1, (int) ($_POST['capacity'] ?? 30));
    $status = trim((string) ($_POST['status'] ?? 'available'));
    if (!in_array($status, ['available', 'maintenance'], true)) {
        $status = 'available';
    }
    $existingImage = trim((string) ($_POST['existing_room_image'] ?? ''));
    $manualImage = trim((string) ($_POST['room_image_text'] ?? ''));
    $chosenImage = $manualImage !== '' ? $manualImage : $existingImage;

    if ($roomName === '' || $buildingName === '') {
        $flashError = 'กรุณากรอกชื่อห้องและชื่ออาคารให้ครบถ้วน';
    } else {
        $uploadRes = handleSingleRoomImageUpload('room_image_file', $uploadDir, $chosenImage);
        if (!$uploadRes['ok']) {
            $flashError = (string) $uploadRes['error'];
        } else {
            $finalImage = (string) $uploadRes['filename'];

            if ($hasRoomTypeCol) {
                $stmt = $conn->prepare('UPDATE rooms SET building_name = ?, room_name = ?, room_type = ?, details = ?, capacity = ?, room_image = ?, status = ? WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('ssssissi', $buildingName, $roomName, $roomType, $detailsToSave, $capacity, $finalImage, $status, $roomId);
                }
            } else {
                $stmt = $conn->prepare('UPDATE rooms SET building_name = ?, room_name = ?, details = ?, capacity = ?, room_image = ?, status = ? WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('sssissi', $buildingName, $roomName, $detailsToSave, $capacity, $finalImage, $status, $roomId);
                }
            }

            if (!empty($stmt)) {
                if ($stmt->execute()) {
                    $stmt->close();
                    header('Location: admin_room_edit.php?id=' . $roomId . '&saved=1');
                    exit;
                } else {
                    $flashError = 'ไม่สามารถแก้ไขข้อมูลห้องได้: ' . $stmt->error;
                    $stmt->close();
                }
            }
        }
    }
}

$room = null;
if ($conn) {
    if ($roomId > 0) {
        $selectSql = $hasRoomTypeCol
            ? 'SELECT id, building_name, room_name, room_type, details, capacity, room_image, status FROM rooms WHERE id = ? LIMIT 1'
            : 'SELECT id, building_name, room_name, details, capacity, room_image, status FROM rooms WHERE id = ? LIMIT 1';
        $stmt = $conn->prepare($selectSql);
        if ($stmt) {
            $stmt->bind_param('i', $roomId);
            $stmt->execute();
            $res = $stmt->get_result();
            $room = $res->fetch_assoc();
            $stmt->close();
        }
    } elseif ($roomNameParam !== '') {
        $selectSql = $hasRoomTypeCol
            ? 'SELECT id, building_name, room_name, room_type, details, capacity, room_image, status FROM rooms WHERE room_name = ? LIMIT 1'
            : 'SELECT id, building_name, room_name, details, capacity, room_image, status FROM rooms WHERE room_name = ? LIMIT 1';
        $stmt = $conn->prepare($selectSql);
        if ($stmt) {
            $stmt->bind_param('s', $roomNameParam);
            $stmt->execute();
            $res = $stmt->get_result();
            $room = $res->fetch_assoc();
            $stmt->close();
        }
    }
}

if ($room) {
    $rawDetails = (string) ($room['details'] ?? '');
    $room['details'] = stripEditTypePrefix($rawDetails);
    $room['room_type'] = normalizeEditRoomType(
        (string) ($room['room_type'] ?? ''),
        (string) ($room['room_name'] ?? ''),
        $rawDetails
    );
    $imgSrc = resolveEditRoomImageSrc((string) ($room['room_image'] ?? ''));
} else {
    $imgSrc = '';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>แก้ไขข้อมูลห้อง<?= $room ? ' - ' . htmlspecialchars($room['room_name'], ENT_QUOTES, 'UTF-8') : '' ?> | ระบบจองห้องประชุม</title>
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
            <a href="admin_dashboard.php" class="flex items-center gap-4">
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

            <div class="flex items-center gap-6 sm:gap-8">
                <nav class="hidden md:flex items-center gap-3 text-base font-medium text-[#14234c]">
                    <a href="admin_dashboard.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">หน้าหลัก</a>
                    <a href="admin_bookings.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">จัดการการจอง</a>
                    <a href="admin_rooms.php" class="rounded-lg bg-[#c4c4c4] px-5 py-2.5 font-semibold text-[#14234c]">จัดการห้อง</a>
                </nav>

                <!-- Profile Dropdown -->
                <div class="relative inline-block">
                    <button type="button" onclick="toggleProfileMenu()"
                            class="flex w-full items-center justify-between gap-3 rounded-xl bg-slate-100 px-4 py-2.5 text-base font-medium text-slate-900 hover:bg-slate-200">
                        <span class="flex items-center gap-2.5">
                            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-800 text-sm text-white">👤</span>
                            <span><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></span>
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
            </div>
        </div>
    </header>

    <!-- Dark Navy Title Bar -->
    <section class="bg-[#182959] py-6 text-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-6 sm:px-8">
            <div class="flex items-center gap-3.5">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-white/40 text-lg">✎</span>
                <h1 class="text-xl font-semibold sm:text-2xl">
                    <?= $room ? 'แก้ไขข้อมูลรายละเอียด: ' . htmlspecialchars($room['room_name'], ENT_QUOTES, 'UTF-8') : 'แก้ไขข้อมูลห้องประชุม' ?>
                </h1>
            </div>

            <a href="admin_rooms.php"
               class="inline-flex items-center gap-2 rounded-xl bg-white/15 px-4 py-2 text-sm font-medium text-white transition hover:bg-white/25">
                <span>←</span>
                <span>กลับรายการห้องทั้งหมด</span>
            </a>
        </div>
    </section>

    <!-- Main Content -->
    <main class="mx-auto w-full max-w-5xl flex-1 px-6 py-10 sm:px-8">

        <?php if ($justSaved): ?>
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-300 bg-emerald-50 px-5 py-4 text-sm font-semibold text-emerald-800 shadow-sm">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-emerald-200 text-emerald-800">✓</span>
                    <span>บันทึกการแก้ไขข้อมูลห้องเรียบร้อยแล้ว</span>
                </div>
                <a href="admin_rooms.php" class="rounded-lg bg-emerald-700 px-4 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">
                    กลับหน้ารายการห้อง
                </a>
            </div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 px-5 py-3.5 text-sm font-medium text-rose-800">
                ✕ <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (!$room): ?>
            <div class="rounded-2xl border border-slate-200 bg-white p-12 text-center shadow-sm">
                <p class="text-lg text-slate-600">ไม่พบข้อมูลห้องที่ต้องการแก้ไข</p>
                <a href="admin_rooms.php"
                   class="mt-5 inline-flex rounded-xl bg-[#182959] px-6 py-2.5 text-sm font-medium text-white hover:bg-blue-900">
                    กลับไปหน้าจัดการห้อง
                </a>
            </div>
        <?php else: ?>
            <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-md">
                <form method="post" action="admin_room_edit.php?id=<?= (int) $room['id'] ?>" enctype="multipart/form-data">
                    <input type="hidden" name="room_id" value="<?= (int) $room['id'] ?>">
                    <input type="hidden" name="existing_room_image" value="<?= htmlspecialchars((string) $room['room_image'], ENT_QUOTES, 'UTF-8') ?>">

                    <div class="grid grid-cols-1 lg:grid-cols-12">
                        <!-- Left: Room Image Preview -->
                        <div class="lg:col-span-5 bg-slate-100 p-6 sm:p-8 flex flex-col items-center justify-center border-b lg:border-b-0 lg:border-r border-slate-200">
                            <div class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm aspect-[4/3] flex items-center justify-center">
                                <?php if ($imgSrc !== ''): ?>
                                    <img id="preview_img"
                                         src="<?= htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') ?>"
                                         alt="<?= htmlspecialchars($room['room_name'], ENT_QUOTES, 'UTF-8') ?>"
                                         class="h-full w-full object-cover">
                                <?php else: ?>
                                    <img id="preview_img" src="" alt="" class="hidden h-full w-full object-cover">
                                    <div id="preview_placeholder" class="flex flex-col items-center justify-center gap-1 text-slate-400">
                                        <span class="text-3xl">🖼️</span>
                                        <span class="text-sm">ไม่มีรูปภาพห้อง</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="mt-5 w-full space-y-3">
                                <div>
                                    <label for="room_image_file" class="mb-1.5 block text-sm font-medium text-slate-800">อัปโหลดรูปห้องใหม่</label>
                                    <input id="room_image_file" name="room_image_file" type="file" accept="image/*"
                                           onchange="previewSelectedImage(this)"
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800">
                                </div>
                                <div>
                                    <label for="room_image_text" class="mb-1.5 block text-sm font-medium text-slate-800">หรือระบุชื่อไฟล์ / URL รูป</label>
                                    <input id="room_image_text" name="room_image_text" type="text"
                                           value="<?= htmlspecialchars((string) $room['room_image'], ENT_QUOTES, 'UTF-8') ?>"
                                           placeholder="เช่น uploads/rooms/room1.jpg"
                                           class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500">
                                </div>
                            </div>
                        </div>

                        <!-- Right: Room Detail Fields -->
                        <div class="lg:col-span-7 p-6 sm:p-8 space-y-5">
                            <div class="border-b border-slate-200 pb-4">
                                <h2 class="text-xl font-bold text-[#14234c]">รายละเอียดเฉพาะ<?= htmlspecialchars($room['room_name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                <p class="mt-0.5 text-xs text-slate-500">แก้ไขข้อมูลและรายละเอียดอุปกรณ์ของห้องนี้ แล้วกดบันทึกข้อมูล</p>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="room_type" class="mb-1.5 block text-sm font-medium text-slate-800">ประเภทห้อง</label>
                                    <select id="room_type" name="room_type" required
                                            class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm font-medium text-slate-900 outline-none focus:border-blue-500">
                                        <option value="ห้องประชุม" <?= $room['room_type'] === 'ห้องประชุม' ? 'selected' : '' ?>>ห้องประชุม</option>
                                        <option value="ห้องคอมพิวเตอร์" <?= $room['room_type'] === 'ห้องคอมพิวเตอร์' ? 'selected' : '' ?>>ห้องคอมพิวเตอร์</option>
                                    </select>
                                </div>

                                <div>
                                    <label for="room_name" class="mb-1.5 block text-sm font-medium text-slate-800">ชื่อห้องประชุม / ห้องคอมพิวเตอร์</label>
                                    <input id="room_name" name="room_name" type="text" required
                                           value="<?= htmlspecialchars((string) $room['room_name'], ENT_QUOTES, 'UTF-8') ?>"
                                           class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500">
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div>
                                    <label for="building_name" class="mb-1.5 block text-sm font-medium text-slate-800">ชื่ออาคาร</label>
                                    <input id="building_name" name="building_name" type="text" required
                                           value="<?= htmlspecialchars((string) $room['building_name'], ENT_QUOTES, 'UTF-8') ?>"
                                           class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500">
                                </div>

                                <div>
                                    <label for="capacity" class="mb-1.5 block text-sm font-medium text-slate-800">ความจุ (คน)</label>
                                    <input id="capacity" name="capacity" type="number" min="1" required
                                           value="<?= (int) $room['capacity'] ?>"
                                           class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500">
                                </div>

                                <div>
                                    <label for="status" class="mb-1.5 block text-sm font-medium text-slate-800">สถานะห้อง</label>
                                    <select id="status" name="status"
                                            class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500">
                                        <option value="available" <?= $room['status'] === 'available' ? 'selected' : '' ?>>เปิดใช้งาน (available)</option>
                                        <option value="maintenance" <?= $room['status'] !== 'available' ? 'selected' : '' ?>>ปิดปรับปรุง (maintenance)</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label for="details" class="mb-1.5 block text-sm font-medium text-slate-800">รายละเอียดห้อง / อุปกรณ์</label>
                                <textarea id="details" name="details" rows="5"
                                          placeholder="ระบุรายละเอียดห้อง หรืออุปกรณ์ภายในห้อง"
                                          class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-900 outline-none focus:border-blue-500"><?= htmlspecialchars((string) $room['details'], ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-3 pt-3 border-t border-slate-100">
                                <a href="admin_rooms.php"
                                   class="rounded-xl bg-slate-200 px-6 py-2.5 text-sm font-medium text-slate-800 transition hover:bg-slate-300">
                                    ยกเลิก / ย้อนกลับ
                                </a>
                                <button type="submit"
                                        class="rounded-xl bg-[#5475e8] px-7 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-600">
                                    บันทึกข้อมูลห้อง
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

    </main>

    <!-- Footer -->
    <footer class="bg-[#182959] py-8 text-white">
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
    function previewSelectedImage(input) {
        const preview = document.getElementById('preview_img');
        const placeholder = document.getElementById('preview_placeholder');
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function (e) {
                preview.src = e.target.result;
                preview.classList.remove('hidden');
                if (placeholder) placeholder.classList.add('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function toggleProfileMenu() {
        const menu = document.getElementById('profile_menu');
        menu.classList.toggle('hidden');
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
