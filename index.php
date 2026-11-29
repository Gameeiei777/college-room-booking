<?php
$loginError = '';
$databaseError = '';

try {
    require __DIR__ . '/db.php';

    if (isset($_SESSION['login_error']) && is_string($_SESSION['login_error'])) {
        $loginError = $_SESSION['login_error'];
        unset($_SESSION['login_error']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $submittedEmail = $_POST['email'] ?? '';
        $email = is_string($submittedEmail) ? trim($submittedEmail) : '';

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $loginError = 'ผู้ใช้นี้ไม่สามารถเข้าสู่ระบบได้';
        } else {
            $stmt = $conn->prepare(
                'SELECT id, email, full_name, department, role
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );

            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->bind_result($userId, $userEmail, $fullName, $department, $role);

            if ($stmt->fetch() && in_array($role, ['admin', 'teacher'], true)) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $userId;
                $_SESSION['email'] = $userEmail;
                $_SESSION['full_name'] = $fullName;
                $_SESSION['department'] = $department;
                $_SESSION['role'] = $role;

                $stmt->close();

                header('Location: ' . ($role === 'admin'
                    ? 'admin_dashboard.php'
                    : 'teacher_dashboard.php'));
                exit;
            }

            $stmt->close();
            $loginError = 'ผู้ใช้นี้ไม่สามารถเข้าสู่ระบบได้';
        }
    }
} catch (mysqli_sql_exception $exception) {
    error_log($exception->getMessage());
    $databaseError = 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้ กรุณาลองใหม่ภายหลัง';
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>เข้าสู่ระบบ วิทยาลัยเทคนิคสุพรรณบุรี</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Prompt', sans-serif;
        }

        .google-login-box iframe {
            transform: scale(1.08);
            transform-origin: center center;
        }

        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-card-animate {
            animation: fadeSlideUp 0.45s cubic-bezier(0.16, 1, 0.3, 1) both;
        }
    </style>
</head>

<body class="min-h-screen bg-gradient-to-br from-slate-100 via-[#eef2f9] to-slate-200 text-slate-900 flex flex-col">

    <!-- Header -->
    <header class="h-20 bg-white/95 backdrop-blur border-b border-slate-200/80 shadow-sm">
        <nav class="mx-auto flex h-full max-w-7xl items-center justify-between px-6 sm:px-10"
             aria-label="เมนูหลัก">

            <div class="flex items-center gap-6 text-base font-semibold text-slate-900 sm:text-xl">
                <a class="inline-flex items-center gap-2 rounded-xl bg-slate-100 px-5 py-2.5 text-[#14234c] transition-all duration-200 hover:bg-[#14234c] hover:text-white shadow-sm"
                   href="teacher_dashboard.php">
                    <span>หน้าหลัก</span>
                </a>
            </div>

        </nav>
    </header>

    <!-- Main -->
    <main class="flex flex-1 items-center justify-center px-4 py-10">

        <section class="login-card-animate w-full max-w-[640px] overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-xl">
            <div class="h-2 w-full bg-gradient-to-r from-[#14234c] via-[#1f3b7a] to-[#3573d4]"></div>

            <div class="px-8 py-10 sm:px-12 sm:py-12">

                <!-- Logo and College Name -->
                <div class="flex flex-col items-center justify-center gap-4 text-center sm:flex-row sm:gap-6 sm:text-left">

                    <?php if (file_exists(__DIR__ . '/logo.png')): ?>

                        <img
                            src="logo.png"
                            alt="ตราวิทยาลัยเทคนิคสุพรรณบุรี"
                            class="w-[108px] h-[108px] shrink-0 object-contain drop-shadow-sm transition-transform duration-300 hover:scale-105 sm:w-[120px] sm:h-[120px]"
                        >

                    <?php else: ?>

                        <div class="w-[108px] h-[108px] shrink-0 rounded-full bg-red-900 text-amber-300 flex items-center justify-center font-bold text-base shadow-sm sm:w-[120px] sm:h-[120px]">
                            SPTC
                        </div>

                    <?php endif; ?>

                    <div>
                        <h1 class="text-2xl font-bold leading-snug text-[#14234c] sm:text-3xl">
                            วิทยาลัยเทคนิคสุพรรณบุรี
                        </h1>
                        <p class="mt-1 text-base font-medium text-blue-700">
                            ระบบจองห้องประชุมและห้องคอมพิวเตอร์
                        </p>
                        <p class="text-xs tracking-wide text-slate-400">
                            Suphan Buri Technical College • Meeting Room Booking System
                        </p>
                    </div>

                </div>

                <div class="my-8 flex items-center gap-4">
                    <div class="h-px flex-1 bg-slate-200"></div>
                    <span class="text-xs font-medium uppercase tracking-wider text-slate-400">เข้าสู่ระบบด้วยบัญชี Google</span>
                    <div class="h-px flex-1 bg-slate-200"></div>
                </div>

                <!-- Login Form -->
                <div class="mx-auto max-w-md text-black">

                    <?php if ($loginError !== ''): ?>

                        <div class="mb-6 rounded-xl border border-red-300 bg-red-50 px-4 py-3.5 text-center text-sm font-medium text-red-700"
                             role="alert">

                            <?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?>

                        </div>

                    <?php endif; ?>

                    <?php if ($databaseError !== ''): ?>

                        <div class="mb-6 rounded-xl border border-red-300 bg-red-50 px-4 py-3.5 text-center text-sm font-medium text-red-700"
                             role="alert">

                            <?= htmlspecialchars($databaseError, ENT_QUOTES, 'UTF-8') ?>

                        </div>

                    <?php endif; ?>

                    <script src="https://accounts.google.com/gsi/client" async defer></script>

                    <div id="g_id_onload"
                         data-client_id="473322902719-s3qt7piqghfn5kj7p3bm6duo6rci3h1v.apps.googleusercontent.com"
                         data-context="signin"
                         data-ux_mode="popup"
                         data-login_uri="http://localhost/booking/google_login.php"
                         data-auto_prompt="false"
                         data-auto_select="false">
                    </div>

                    <div class="google-login-box rounded-2xl border border-slate-200 bg-slate-50/80 px-5 py-7 shadow-inner transition-all duration-200 hover:border-blue-300 hover:bg-white hover:shadow-md">
                        <div class="g_id_signin flex justify-center text-black"
                             data-type="standard"
                             data-shape="rectangular"
                             data-theme="outline"
                             data-text="signin_with"
                             data-size="large"
                             data-width="380"
                             data-logo_alignment="left"
                             data-locale="th">
                        </div>
                    </div>

                </div>

            </div>

        </section>

    </main>

</body>
</html>