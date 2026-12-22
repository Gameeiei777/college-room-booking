<?php
require __DIR__ . '/db.php';
require __DIR__ . '/notifications_helper.php';

if (!isset($_SESSION['user_id']) || !in_array(($_SESSION['role'] ?? ''), ['admin', 'teacher'], true)) {
    header('Location: index.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$role = strtolower(trim((string) ($_SESSION['role'] ?? 'teacher')));
$isAdmin = ($role === 'admin');

$userEmail = trim((string) ($_SESSION['email'] ?? ''));
$userName = trim((string) ($_SESSION['full_name'] ?? 'ผู้ใช้งาน'));
$userDept = trim((string) ($_SESSION['department'] ?? ''));

$flashError = '';
$justSaved = (($_GET['saved'] ?? '') === '1');

// โหลดข้อมูลล่าสุดจากตาราง users ในฐานข้อมูล
if ($conn && $userId > 0) {
    $uStmt = $conn->prepare('SELECT id, email, full_name, department, role FROM users WHERE id = ? LIMIT 1');
    if ($uStmt) {
        $uStmt->bind_param('i', $userId);
        $uStmt->execute();
        $uRes = $uStmt->get_result();
        if ($uRow = $uRes->fetch_assoc()) {
            $userEmail = trim((string) ($uRow['email'] ?? $userEmail));
            $userName = trim((string) ($uRow['full_name'] ?? $userName));
            $userDept = trim((string) ($uRow['department'] ?? ''));
            $dbRole = strtolower(trim((string) ($uRow['role'] ?? $role)));
            if (in_array($dbRole, ['admin', 'teacher'], true)) {
                $role = $dbRole;
                $isAdmin = ($role === 'admin');
                $_SESSION['role'] = $role;
            }
            $_SESSION['email'] = $userEmail;
            $_SESSION['full_name'] = $userName;
            $_SESSION['department'] = $userDept;
        }
        $uStmt->close();
    }
}

// บันทึกการแก้ไขข้อมูลส่วนตัว (ชื่อ-นามสกุล และแผนก)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn && $userId > 0) {
    $newFullName = trim((string) ($_POST['full_name'] ?? ''));
    $newDepartment = trim((string) ($_POST['department'] ?? ''));

    if ($newFullName === '') {
        $flashError = 'กรุณากรอกชื่อ-นามสกุล';
    } else {
        $deptParam = ($newDepartment !== '') ? $newDepartment : null;
        $updStmt = $conn->prepare('UPDATE users SET full_name = ?, department = ? WHERE id = ? LIMIT 1');
        if ($updStmt) {
            $updStmt->bind_param('ssi', $newFullName, $deptParam, $userId);
            if ($updStmt->execute()) {
                $updStmt->close();
                $_SESSION['full_name'] = $newFullName;
                $_SESSION['department'] = $newDepartment;
                header('Location: profile.php?saved=1');
                exit;
            } else {
                $flashError = 'ไม่สามารถบันทึกข้อมูลได้ กรุณาลองใหม่อีกครั้ง';
                $updStmt->close();
            }
        } else {
            $flashError = 'ไม่สามารถเตรียมคำสั่งอัปเดตข้อมูลได้';
        }
    }

    $userName = $newFullName !== '' ? $newFullName : $userName;
    $userDept = $newDepartment;
}

$homeUrl = $isAdmin ? 'admin_dashboard.php' : 'teacher_dashboard.php';
$roleThaiLabel = $isAdmin ? 'ผู้ดูแลระบบ (Admin)' : 'ครู / อาจารย์ (Teacher)';
$roleBadgeClass = $isAdmin
    ? 'bg-indigo-100 text-[#14234c] border-indigo-200'
    : 'bg-blue-100 text-blue-800 border-blue-200';

$notifData = $isAdmin
    ? getAdminNotifications($conn)
    : getTeacherNotifications($conn, $userEmail, $userId);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ข้อมูลส่วนตัว | ระบบจองห้องประชุมและห้องคอมพิวเตอร์</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Prompt', sans-serif; }
        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .card-smooth-in {
            animation: fadeSlideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
    </style>
</head>
<body class="min-h-screen bg-[#fdf5f4] text-slate-900 flex flex-col">

    <!-- Top Navbar -->
    <header class="bg-white shadow-sm border-b border-slate-200">
        <div class="mx-auto flex h-24 max-w-7xl items-center justify-between px-6 sm:px-8">
            <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-4">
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
                    <?php if ($isAdmin): ?>
                        <a href="admin_dashboard.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">หน้าหลัก</a>
                        <a href="admin_bookings.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">อนุมัติการจอง</a>
                        <a href="admin_rooms.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">จัดการห้อง</a>
                    <?php else: ?>
                        <a href="teacher_dashboard.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">หน้าหลัก</a>
                        <a href="my_bookings.php" class="rounded-lg px-4 py-2 hover:bg-slate-100 hover:text-blue-700">ประวัติการจอง</a>
                    <?php endif; ?>
                </nav>

                <?php
                if ($isAdmin) {
                    renderAdminNotificationBell($notifData);
                } else {
                    renderNotificationBell($notifData);
                }
                ?>

                <!-- Profile Dropdown -->
                <div class="relative inline-block">
                    <button type="button" onclick="toggleProfileMenu()"
                            class="flex w-full items-center justify-between gap-3 rounded bg-slate-100 px-4 py-2.5 text-base font-medium text-slate-900 hover:bg-slate-200">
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
            </div>
        </div>
    </header>

    <!-- Dark Navy Title Bar -->
    <section class="bg-[#14234c] py-6 text-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 sm:px-8">
            <div class="flex items-center gap-3.5">
                <h1 class="text-xl font-semibold sm:text-2xl">ข้อมูลส่วนตัว</h1>
            </div>
            <div class="hidden sm:block text-sm text-slate-300">
                ตรวจสอบและแก้ไขข้อมูลผู้ใช้งานในระบบ
            </div>
        </div>
    </section>

    <!-- Main Content -->
    <main class="mx-auto w-full max-w-6xl flex-1 px-6 py-10 sm:px-8">

        <?php if ($justSaved): ?>
            <div class="mb-6 flex items-center gap-3 rounded-2xl border border-emerald-300 bg-emerald-50 px-6 py-4 text-base font-semibold text-emerald-800 shadow-sm">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-200 text-emerald-800">✓</span>
                <span>บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว</span>
            </div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="mb-6 rounded-2xl border border-rose-200 bg-rose-50 px-6 py-4 text-base font-medium text-rose-800">
                ✕ <?= htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-12 items-start">

            <!-- Left Profile Summary Card -->
            <section class="card-smooth-in lg:col-span-5 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-md">
                <div class="relative overflow-hidden bg-gradient-to-br from-[#14234c] via-[#1c3570] to-[#2e58b8] px-8 py-10 text-center text-white">
                    <div class="pointer-events-none absolute -right-10 -top-10 h-36 w-36 rounded-full bg-white/10"></div>
                    <div class="pointer-events-none absolute -bottom-12 -left-10 h-40 w-40 rounded-full bg-blue-300/10"></div>

                    <div class="relative z-10">
                        <div class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3.5 py-1 text-xs font-medium tracking-wide text-blue-100 backdrop-blur-sm">
                            <span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                            <span>วิทยาลัยเทคนิคสุพรรณบุรี</span>
                        </div>

                        <h2 class="mt-4 text-3xl font-bold tracking-wide text-white break-words">
                            <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                        </h2>

                        <div class="mt-4">
                            <span class="inline-flex items-center rounded-full border px-4 py-1.5 text-sm font-semibold shadow-sm <?= $roleBadgeClass ?>">
                                <?= htmlspecialchars($roleThaiLabel, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="p-7 space-y-4">
                    <div class="rounded-2xl border border-slate-100 border-l-4 border-l-[#3573d4] bg-slate-50/90 px-5 py-4 transition hover:bg-slate-50">
                        <div class="text-xs font-medium uppercase tracking-wider text-slate-400">อีเมลที่ล็อคอิน</div>
                        <div class="mt-1 text-base font-semibold text-slate-900 break-all">
                            <?= htmlspecialchars($userEmail !== '' ? $userEmail : '-', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-100 border-l-4 border-l-[#14234c] bg-slate-50/90 px-5 py-4 transition hover:bg-slate-50">
                        <div class="text-xs font-medium uppercase tracking-wider text-slate-400">แผนก / ฝ่าย</div>
                        <div class="mt-1 text-base font-semibold text-slate-900">
                            <?= htmlspecialchars($userDept !== '' ? $userDept : 'ยังไม่ได้ระบุแผนก', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>

                    <div class="pt-3 space-y-2.5">
                        <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>"
                           class="flex w-full items-center justify-center rounded-xl bg-[#14234c] px-5 py-3 text-base font-semibold text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-[#1e3570]">
                            ← กลับหน้าหลัก
                        </a>

                        <?php if ($isAdmin): ?>
                            <div class="grid grid-cols-2 gap-2.5">
                                <a href="admin_bookings.php"
                                   class="flex items-center justify-center rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-[#14234c] transition hover:bg-slate-200">
                                    หน้าอนุมัติ
                                </a>
                                <a href="admin_rooms.php"
                                   class="flex items-center justify-center rounded-xl bg-slate-100 px-4 py-2.5 text-sm font-semibold text-[#14234c] transition hover:bg-slate-200">
                                    จัดการห้อง
                                </a>
                            </div>
                        <?php else: ?>
                            <a href="my_bookings.php"
                               class="flex w-full items-center justify-center rounded-xl bg-slate-100 px-5 py-3 text-base font-semibold text-[#14234c] transition hover:bg-slate-200">
                                ประวัติการจอง
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Right Edit Profile Form Card -->
            <section class="card-smooth-in lg:col-span-7 rounded-3xl border border-slate-200 bg-white p-8 sm:p-10 shadow-md">
                <div class="border-b border-slate-200 pb-5">
                    <h2 class="text-2xl font-bold text-[#14234c]">แก้ไขข้อมูลส่วนตัว</h2>
                    <p class="mt-1 text-sm text-slate-500">ปรับปรุงชื่อ-นามสกุล และแผนกที่สังกัดในระบบ</p>
                </div>

                <form method="post" action="profile.php" class="mt-7 space-y-6">
                    <div>
                        <label class="mb-2 block text-base font-semibold text-slate-700">อีเมลที่ล็อคอิน</label>
                        <input type="text"
                               value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>"
                               readonly
                               class="w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-100 px-4 py-3.5 text-base font-medium text-slate-600 outline-none">
                        <p class="mt-1.5 text-xs text-slate-400">อีเมลที่เชื่อมกับบัญชี Google สำหรับเข้าสู่ระบบไม่สามารถแก้ไขได้</p>
                    </div>

                    <div>
                        <label class="mb-2 block text-base font-semibold text-slate-700">ตำแหน่ง / บทบาท</label>
                        <input type="text"
                               value="<?= htmlspecialchars($roleThaiLabel, ENT_QUOTES, 'UTF-8') ?>"
                               readonly
                               class="w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-100 px-4 py-3.5 text-base font-medium text-slate-600 outline-none">
                    </div>

                    <div>
                        <label for="full_name" class="mb-2 block text-base font-semibold text-slate-800">
                            ชื่อ-นามสกุล <span class="text-rose-500">*</span>
                        </label>
                        <input id="full_name"
                               name="full_name"
                               type="text"
                               required
                               value="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="กรอกชื่อ-นามสกุลของคุณ"
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3.5 text-base font-medium text-slate-900 outline-none transition focus:border-[#5475e8] focus:ring-4 focus:ring-blue-100">
                    </div>

                    <div>
                        <label for="department" class="mb-2 block text-base font-semibold text-slate-800">
                            แผนก / ฝ่าย
                        </label>
                        <input id="department"
                               name="department"
                               type="text"
                               value="<?= htmlspecialchars($userDept, ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="เช่น Electronics, เทคโนโลยีสารสนเทศ"
                               class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3.5 text-base font-medium text-slate-900 outline-none transition focus:border-[#5475e8] focus:ring-4 focus:ring-blue-100">
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-6">
                        <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>"
                           class="rounded-xl bg-slate-200 px-6 py-3 text-base font-medium text-slate-800 transition hover:bg-slate-300">
                            กลับหน้าหลัก
                        </a>
                        <button type="submit"
                                class="rounded-xl bg-[#5475e8] px-8 py-3 text-base font-semibold text-white shadow-sm transition hover:bg-blue-600">
                            บันทึกข้อมูลส่วนตัว
                        </button>
                    </div>
                </form>
            </section>

        </div>

    </main>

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
    function toggleProfileMenu() {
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
