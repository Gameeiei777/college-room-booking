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

        .google-pill-wrap {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 80px;
            width: 100%;
            overflow: visible;
        }

        .google-pill-wrap .g_id_signin {
            display: flex;
            justify-content: center;
        }

        .google-pill-wrap iframe {
            transform: scale(1.42);
            transform-origin: center center;
        }

        @media (max-width: 640px) {
            .google-pill-wrap iframe {
                transform: scale(1.08);
            }
        }

        @media (max-width: 400px) {
            .google-pill-wrap iframe {
                transform: scale(0.9);
            }
        }

        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(16px);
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

<body class="relative min-h-screen overflow-x-hidden bg-gradient-to-br from-[#e9eff8] via-[#f6f8fc] to-[#dde6f5] text-slate-900 flex flex-col">

    <!-- Subtle Decorative Background Glow -->
    <div class="pointer-events-none fixed inset-0 overflow-hidden">
        <div class="absolute -left-24 -top-24 h-96 w-96 rounded-full bg-blue-300/25 blur-3xl"></div>
        <div class="absolute -right-24 bottom-0 h-[28rem] w-[28rem] rounded-full bg-indigo-300/25 blur-3xl"></div>
    </div>

    <!-- Header -->
    <header class="relative z-10 h-20 bg-white/95 backdrop-blur border-b border-slate-200/80 shadow-sm">
        <nav class="mx-auto flex h-full max-w-7xl items-center justify-between px-6 sm:px-10"
             aria-label="เมนูหลัก">

            <div class="flex items-center gap-6 text-lg font-semibold text-slate-900 sm:text-xl">
                <a class="inline-flex items-center gap-2 rounded-xl bg-slate-100 px-6 py-2.5 text-[#14234c] transition-all duration-200 hover:bg-[#14234c] hover:text-white shadow-sm"
                   href="teacher_dashboard.php">
                    <span>หน้าหลัก</span>
                </a>
            </div>

        </nav>
    </header>

    <!-- Main -->
    <main class="relative z-10 flex flex-1 items-center justify-center px-4 py-8 sm:px-8 sm:py-12">

        <section class="login-card-animate grid w-full max-w-6xl min-h-[600px] grid-cols-1 overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-2xl lg:grid-cols-12">

            <!-- Left Brand Panel -->
            <div class="relative flex flex-col items-center justify-center bg-gradient-to-br from-[#14234c] via-[#1b326b] to-[#284b9e] px-8 py-14 text-center text-white lg:col-span-5 lg:px-12">
                <div class="pointer-events-none absolute -right-12 -top-12 h-52 w-52 rounded-full bg-white/5"></div>
                <div class="pointer-events-none absolute -bottom-16 -left-12 h-64 w-64 rounded-full bg-blue-400/10"></div>

                <div class="relative z-10 flex flex-col items-center">
                    <?php if (file_exists(__DIR__ . '/logo.png')): ?>
                        <div class="flex h-44 w-44 items-center justify-center rounded-full bg-white/95 p-3.5 shadow-xl ring-4 ring-white/20 sm:h-48 sm:w-48">
                            <img
                                src="logo.png"
                                alt="ตราวิทยาลัยเทคนิคสุพรรณบุรี"
                                class="h-full w-full object-contain transition-transform duration-300 hover:scale-105"
                            >
                        </div>
                    <?php else: ?>
                        <div class="flex h-40 w-40 items-center justify-center rounded-full bg-red-900 text-2xl font-bold text-amber-300 shadow-xl ring-4 ring-white/20">
                            SPTC
                        </div>
                    <?php endif; ?>

                    <h1 class="mt-8 text-3xl font-bold leading-snug tracking-wide sm:text-4xl">
                        วิทยาลัยเทคนิคสุพรรณบุรี
                    </h1>
                    <p class="mt-2.5 text-base font-medium text-blue-200 sm:text-lg">
                        Suphan Buri Technical College
                    </p>
                </div>
            </div>

            <!-- Right Login Panel -->
            <div class="flex flex-col justify-center px-8 py-14 sm:px-16 sm:py-20 lg:col-span-7">

                <div class="mx-auto w-full max-w-lg text-center">

                    <h2 class="text-4xl font-bold tracking-tight text-[#14234c] sm:text-5xl">
                        เข้าสู่ระบบ
                    </h2>
                    <p class="mt-3.5 text-lg font-medium text-slate-500 sm:text-xl">
                        ระบบจองห้องประชุมและห้องคอมพิวเตอร์
                    </p>

                    <div class="my-10 flex items-center gap-4">
                        <div class="h-px flex-1 bg-slate-200"></div>
                        <span class="text-sm font-medium uppercase tracking-wider text-slate-400 sm:text-base">บัญชีบุคลากร</span>
                        <div class="h-px flex-1 bg-slate-200"></div>
                    </div>

                    <?php if ($loginError !== ''): ?>

                        <div class="mb-6 rounded-2xl border border-red-300 bg-red-50 px-5 py-4 text-center text-base font-medium text-red-700"
                             role="alert">

                            <?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?>

                        </div>

                    <?php endif; ?>

                    <?php if ($databaseError !== ''): ?>

                        <div class="mb-6 rounded-2xl border border-red-300 bg-red-50 px-5 py-4 text-center text-base font-medium text-red-700"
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

                    <div class="google-pill-wrap my-6">
                        <div class="g_id_signin"
                             data-type="standard"
                             data-shape="pill"
                             data-theme="outline"
                             data-text="continue_with"
                             data-size="large"
                             data-width="350"
                             data-logo_alignment="center"
                             data-locale="th">
                        </div>
                    </div>

                </div>

            </div>

        </section>

    </main>

</body>
</html>