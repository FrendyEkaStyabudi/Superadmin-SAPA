<?php
// superadmin/register.php
session_start();
require_once '../includes/db.php';

// Jika sudah login, lempar langsung ke dashboard
if (isset($_SESSION['access_token'])) {
    header("Location: ../index.php");
    exit();
}

$error_message = "";
$success_message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = filter_input(INPUT_POST, 'full_name', FILTER_SANITIZE_SPECIAL_CHARS);
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $invite_code = filter_input(INPUT_POST, 'invite_code', FILTER_SANITIZE_SPECIAL_CHARS);
    $password = $_POST['password'];

    // 1. Validasi Kode Super Admin secara hardcode di server demi keamanan
    // Anda bisa mengganti kode rahasia ini sesuai keinginan Anda
    $VALID_INVITE_CODE = "SA-SAPA-2026"; 

    if ($invite_code !== $VALID_INVITE_CODE) {
        $error_message = "Kode Super Admin tidak valid! Pendaftaran ditolak.";
    } elseif (strlen($password) < 6) {
        $error_message = "Kata sandi minimal harus 6 karakter.";
    } else {
        // Endpoint Sign Up Supabase Auth
        $url = $supabase_url . "/auth/v1/signup";

        $data = [
            "email" => $email,
            "password" => $password,
            "data" => [
                "full_name" => $full_name,
                "display_name" => $full_name,
                "role" => "superadmin"
            ]
        ];

        // Eksekusi CURL ke Supabase Auth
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

        $result = json_decode($response, true);

        if ($http_code === 200 || $http_code === 201) {
            // Berhasil mendaftar di Auth Supabase
            // Catatan: Jika Supabase Anda mengaktifkan 'Email Confirmation', user harus klik link di emailnya dulu sebelum bisa login.
            $success_message = "Akun berhasil dibuat! Silakan periksa kotak masuk email Anda untuk melakukan konfirmasi akun.";
        } else {
            if (!empty($result['msg'])) {
                $error_message = $result['msg'];
            } elseif (!empty($result['error_description'])) {
                $error_message = $result['error_description'];
            } elseif (!empty($result['error'])) {
                $error_message = is_string($result['error']) ? $result['error'] : json_encode($result['error']);
            } elseif (!empty($result['message'])) {
                $error_message = $result['message'];
            } else {
                $error_message = "Gagal melakukan registrasi. Kode error: {$http_code}.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html class="light" lang="id">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>Pengaturan Super Admin | SAPA SuperAdmin Portal</title>
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <link rel="shortcut icon" type="image/png" href="../assets/favicon.png">
    <link rel="apple-touch-icon" href="../assets/favicon.png">
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            colors: {
                "on-surface-variant": "#464555", "on-error": "#ffffff", "primary": "#3525cd", "surface": "#fcf8ff",
                "error": "#ba1a1a", "surface-container-lowest": "#ffffff", "surface-variant": "#e4e1ee"
            },
            borderRadius: { "lg": "1rem" },
            spacing: { "margin-mobile": "16px" }
          },
        },
      }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #fcf8ff; }
        .precision-shadow { box-shadow: 0 4px 20px -2px rgba(53, 37, 205, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.02); border: 1px solid #e2e8f0; }
        .focus-glow:focus { box-shadow: 0 0 0 3px rgba(53, 37, 205, 0.15); outline: none; }
        .strength-meter-segment { height: 4px; border-radius: 2px; transition: all 0.3s ease; }
    </style>
</head>
<body class="bg-surface min-h-screen flex flex-col items-center">

<main class="flex-grow w-full flex items-center justify-center p-6 md:p-12">
    <div class="w-full grid md:grid-cols-12 bg-surface-container-lowest precision-shadow rounded-lg overflow-hidden max-w-[600px]">
        <div class="p-8 md:p-12 flex flex-col justify-center md:col-span-12">
            
            <div class="mb-8">
                <h2 class="text-2xl font-bold text-slate-900 mb-2">Pengaturan Akun Baru</h2>
                <p class="text-sm text-on-surface-variant">Konfigurasikan kredensial administratif utama Anda.</p>
            </div>

            <?php if (!empty($error_message)): ?>
                <div class="mb-4 p-3 bg-red-100 text-red-700 text-sm font-semibold rounded-lg flex items-center gap-2">
                    <span class="material-symbols-outlined">error</span>
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php $_SESSION['access_token'] = null; endif; ?>

            <?php if (!empty($success_message)): ?>
                <div class="mb-4 p-3 bg-green-100 text-green-700 text-sm font-semibold rounded-lg flex items-center gap-2">
                    <span class="material-symbols-outlined">check_circle</span>
                    <?= htmlspecialchars($success_message) ?>
                </div>
            <?php endif; ?>

            <form class="space-y-5" id="registration-form" method="POST" action="register.php">
                
                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-on-surface-variant flex items-center gap-2" for="full_name">Nama Lengkap <span class="text-error">*</span></label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[20px]">person</span>
                        <input class="w-full pl-10 pr-4 py-3 rounded bg-white border border-slate-200 text-sm focus:border-primary focus-glow transition-all" id="full_name" name="full_name" placeholder="Budi Santoso" required type="text">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-on-surface-variant flex items-center gap-2" for="email">Alamat Email <span class="text-error">*</span></label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[20px]">mail</span>
                        <input class="w-full pl-10 pr-4 py-3 rounded bg-white border border-slate-200 text-sm focus:border-primary focus-glow transition-all" id="email" name="email" placeholder="budi@universitas.ac.id" required type="email">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-on-surface-variant flex items-center gap-2" for="invite_code">Kode Super Admin <span class="text-error">*</span><span class="material-symbols-outlined text-[14px] cursor-help text-slate-400" title="Kode rahasia dari pihak developer">help</span></label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[20px]">key</span>
                        <input class="w-full pl-10 pr-4 py-3 rounded bg-white border border-slate-200 text-sm font-mono tracking-widest text-on-surface focus:border-primary focus-glow transition-all" id="invite_code" name="invite_code" placeholder="SA-XXXX-XXXX" required type="text">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-on-surface-variant flex items-center gap-2" for="password">Kata Sandi <span class="text-error">*</span></label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[20px]">lock</span>
                        <input class="w-full pl-10 pr-12 py-3 rounded bg-white border border-slate-200 text-sm focus:border-primary focus-glow transition-all" id="password" name="password" placeholder="••••••••••••" required type="password">
                        <button class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-primary transition-colors" id="btn-toggle" type="button">
                            <span class="material-symbols-outlined" id="pwd-icon">visibility</span>
                        </button>
                    </div>
                    
                    <div class="mt-3"><p class="text-xs text-slate-400">Persyaratan: minimal 6 karakter, campuran huruf besar-kecil, angka, dan simbol khusus.</p></div>
                </div>

                <button class="w-full py-4 bg-primary text-white font-bold text-base rounded-lg precision-shadow hover:bg-opacity-90 transition-all active:scale-[0.98] flex items-center justify-center gap-3 mt-4" type="submit">
                    Buat Akun
                    <span class="material-symbols-outlined">arrow_forward</span>
                </button>
                
                <div class="mt-4 text-center">
                    <p class="text-sm text-on-surface-variant">
                        Sudah punya akun? <a class="text-primary font-bold hover:underline" href="login.php">Masuk</a>
                    </p>
                </div>
                <div class="mt-2 text-center">
                    <p class="text-sm text-on-surface-variant">
                        Lupa kata sandi? <a class="text-primary font-bold hover:underline" href="forgot_password.php">Reset password</a>
                    </p>
                </div>
            </form>
        </div>
    </div>
</main>

<script>
    // Toggle visibilitas password
    const passwordInput = document.getElementById('password');
    const toggleBtn = document.getElementById('btn-toggle');
    const icon = document.getElementById('pwd-icon');

    toggleBtn.addEventListener('click', () => {
        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            icon.innerText = 'visibility_off';
        } else {
            passwordInput.type = 'password';
            icon.innerText = 'visibility';
        }
    });

</script>

</body>
</html>