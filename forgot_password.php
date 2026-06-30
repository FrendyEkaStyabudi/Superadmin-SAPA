<?php
// superadmin/forgot_password.php
session_start();
require_once '../includes/db.php';

if (isset($_SESSION['access_token'])) {
    header("Location: ../index.php");
    exit();
}

$error_message = "";
$show_success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);

    if ($email) {
        $scheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
        $host = $_SERVER["HTTP_HOST"] ?? "localhost";
        $basePath = rtrim(dirname($_SERVER["SCRIPT_NAME"] ?? "/superadmin/auth/forgot_password.php"), "/\\");
        $redirectTo = $scheme . "://" . $host . $basePath . "/reset_password.php";
        $url = $supabase_url . "/auth/v1/recover?redirect_to=" . urlencode($redirectTo);

        $data = [
            "email" => $email
        ];

        // Inisialisasi request cURL
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: application/json",
            "apikey: " . $supabase_key
        ]);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code === 200) {
            // Berhasil memicu pengiriman email pemulihan dari Supabase
            $show_success = true;
        } else {
            $result = json_decode($response, true);
            $error_message = isset($result['msg']) ? $result['msg'] : "Gagal mengirimkan tautan pemulihan.";
        }
    } else {
        $error_message = "Alamat email tidak valid.";
    }
}
?>

<!DOCTYPE html>
<html class="h-full" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>SAPA SuperAdmin Portal | Atur Ulang Kata Sandi</title>
    <link rel="icon" type="image/png" href="../assets/favicon.png"/>
    <link rel="shortcut icon" type="image/png" href="../assets/favicon.png"/>
    <link rel="apple-touch-icon" href="../assets/favicon.png"/>
    <link href="https://fonts.googleapis.com" rel="preconnect"/>
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            colors: {
                "surface-tint": "#4d44e3", "secondary-container": "#dae2fd", "primary-container": "#4f46e5",
                "on-surface-variant": "#464555", "outline-variant": "#c7c4d8", "primary": "#3525cd",
                "surface-container-lowest": "#ffffff", "background": "#fcf8ff", "on-surface": "#1b1b24", "error": "#ba1a1a"
            },
            borderRadius: { "lg": "0.5rem", "xl": "0.75rem" },
            spacing: { "margin-mobile": "16px" }
          },
        },
      }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #fcf8ff; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .precision-shadow { box-shadow: 0 1px 1px 0 rgba(226, 232, 240, 1), 0 4px 12px 0 rgba(0, 0, 0, 0.02); }
        .focus-glow:focus { box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15); }
    </style>
</head>
<body class="bg-background text-on-background h-full flex items-center justify-center p-6">

<div class="fixed inset-0 overflow-hidden pointer-events-none z-0">
    <div class="absolute -top-1/4 -right-1/4 w-[600px] h-[600px] rounded-full bg-primary/5 blur-[120px] blob"></div>
    <div class="absolute -bottom-1/4 -left-1/4 w-[600px] h-[600px] rounded-full bg-secondary-container/10 blur-[120px] blob"></div>
</div>

<main class="relative z-10 w-full max-w-[440px]">
    <div class="flex flex-col items-center mb-10">
        <div class="w-12 h-12 bg-primary rounded-xl flex items-center justify-center mb-4 shadow-lg shadow-primary/20">
            <span class="material-symbols-outlined text-white text-[28px]" style="font-variation-settings: 'FILL' 1;">admin_panel_settings</span>
        </div>
        <h1 class="font-headline-md text-xl font-bold text-primary tracking-tight">SAPA SuperAdmin Portal</h1>
    </div>

    <div class="bg-surface-container-lowest rounded-xl p-8 md:p-10 precision-shadow border border-outline-variant/30">
        
        <?php if (!empty($error_message)): ?>
            <div class="mb-4 p-3 bg-red-100 text-red-700 text-sm font-semibold rounded-lg flex items-center gap-2">
                <span class="material-symbols-outlined">error</span>
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <div class="mb-8 <?= $show_success ? 'hidden' : '' ?>" id="formHeader">
            <h2 class="text-lg font-bold text-on-surface mb-2">Atur Ulang Kata Sandi</h2>
            <p class="text-sm text-on-surface-variant">
                Masukkan alamat email Anda untuk menerima tautan atur ulang kata sandi yang aman.
            </p>
        </div>

        <form class="space-y-6 <?= $show_success ? 'hidden' : '' ?>" id="resetForm" method="POST" action="forgot_password.php">
            <div class="space-y-1.5">
                <label class="text-xs font-bold text-on-surface-variant ml-1" for="email">Alamat Email</label>
                <div class="relative group">
                    <div class="absolute inset-y-0 left-4 flex items-center pointer-events-none text-slate-400 group-focus-within:text-primary transition-colors">
                        <span class="material-symbols-outlined text-[20px]">mail</span>
                    </div>
                    <input class="w-full pl-12 pr-4 py-3 bg-white border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-primary focus-glow transition-all" id="email" name="email" placeholder="contoh: admin@sapa.edu" required type="email"/>
                </div>
            </div>
            <button class="w-full bg-primary hover:bg-opacity-90 text-white font-bold py-3.5 rounded-lg transition-all transform active:scale-[0.98] flex items-center justify-center gap-2 shadow-md shadow-primary/20" id="submitBtn" type="submit">
                <span>Kirim Tautan Atur Ulang</span>
                <span class="material-symbols-outlined text-[20px]">arrow_forward</span>
            </button>
        </form>

        <div class="<?= $show_success ? '' : 'hidden' ?> text-center py-4" id="successState">
            <div class="w-16 h-16 bg-green-50 rounded-full flex items-center justify-center mx-auto mb-4 border border-green-100">
                <span class="material-symbols-outlined text-green-600 text-[32px]" style="font-variation-settings: 'FILL' 1;">check_circle</span>
            </div>
            <h3 class="text-lg font-bold text-on-surface mb-2">Tautan Terkirim!</h3>
            <p class="text-sm text-on-surface-variant">
                Periksa kotak masuk email **<?= htmlspecialchars($email ?? '') ?>** untuk instruksi pengaturan ulang kata sandi Anda.
            </p>
        </div>
    </div>

    <div class="mt-8 text-center space-y-3">
        <a class="inline-flex items-center gap-2 text-sm font-bold text-primary hover:opacity-80 transition-colors group" href="login.php">
            <span class="material-symbols-outlined text-[18px] group-hover:-translate-x-1 transition-transform">arrow_back</span>
            Kembali ke Halaman Masuk
        </a>
        <p class="text-sm text-on-surface-variant">
            Belum punya akun? <a class="text-primary font-bold hover:underline" href="register.php">Daftar</a>
        </p>
    </div>
</main>

<script>
    // Efek paralaks interaksi mouse untuk dekorasi latar belakang
    document.addEventListener('mousemove', (e) => {
        const blobs = document.querySelectorAll('.blob');
        const x = e.clientX / window.innerWidth;
        const y = e.clientY / window.innerHeight;
        
        blobs.forEach((blob, index) => {
            const speed = (index + 1) * 15;
            blob.style.transform = `translate(${x * speed}px, ${y * speed}px)`;
        });
    });
</script>
</body>
</html>
