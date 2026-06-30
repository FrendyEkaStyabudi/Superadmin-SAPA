<?php
// superadmin/login.php
session_start();
require_once '../includes/db.php';

// Jika sudah ada session login aktif, langsung lempar ke dashboard
if (isset($_SESSION['access_token'])) {
    header("Location: ../index.php");
    exit();
}

$error_message = "";

// Proses ketika form disubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    if ($email && $password) {
        // Endpoint otentikasi login email & password di Supabase
        $url = $supabase_url . "/auth/v1/token?grant_type=password";

        $data = [
            "email" => $email,
            "password" => $password
        ];

        // Inisialisasi cURL untuk request ke Supabase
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

        if ($http_code === 200 && isset($result['access_token'])) {
            // Login sukses! Simpan token JWT & info user ke session
            $_SESSION['access_token'] = $result['access_token'];
            $_SESSION['refresh_token'] = $result['refresh_token'] ?? null;
            $_SESSION['id_token'] = $result['id_token'] ?? null;
            $_SESSION['user_id'] = $result['user']['id'] ?? null;
            $_SESSION['user_email'] = $result['user']['email'] ?? null;

            $metadata = $result['user']['user_metadata'] ?? [];
            $displayName = $metadata['display_name'] ?? $metadata['full_name'] ?? $metadata['nama_lengkap'] ?? null;
            $profile = null;
            if (!empty($_SESSION['user_id'])) {
                $stmtProfile = $pdo->prepare(
                    "SELECT nama_lengkap, role, sekolah_id FROM public.users_info WHERE id = :id LIMIT 1"
                );
                $stmtProfile->execute([":id" => $_SESSION['user_id']]);
                $profile = $stmtProfile->fetch();
            }

            $_SESSION['user_name'] = $displayName ?? 'Superadmin';
            $_SESSION['display_name'] = $profile['nama_lengkap'] ?? $displayName;
            $_SESSION['nama_lengkap'] = $profile['nama_lengkap'] ?? $displayName;
            $_SESSION['user_role'] = $profile['role'] ?? ($metadata['role'] ?? 'Superadmin');
            $_SESSION['sekolah_id'] = $profile['sekolah_id'] ?? null;
            $_SESSION['user_metadata'] = $metadata;

            // Arahkan ke dashboard utama
            header("Location: ../index.php");
            exit();
        } else {
            // Gagal login (Email salah / Password keliru)
            if (!empty($result['error_description'])) {
                $error_message = $result['error_description'];
            } elseif (!empty($result['error'])) {
                $error_message = is_string($result['error']) ? $result['error'] : json_encode($result['error']);
            } else {
                $error_message = "Email atau password salah.";
            }
        }
    } else {
        $error_message = "Semua kolom wajib diisi.";
    }
}
?>

<!DOCTYPE html>
<html class="light" lang="id">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title>SAPA SuperAdmin Portal | Login</title>
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <link rel="shortcut icon" type="image/png" href="../assets/favicon.png">
    <link rel="apple-touch-icon" href="../assets/favicon.png">
    <link href="https://fonts.googleapis.com" rel="preconnect">
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@200..800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script id="tailwind-config">
      tailwind.config = {
        darkMode: "class",
        theme: {
          extend: {
            colors: {
                "on-surface-variant": "#464555", "on-error": "#ffffff", "primary": "#3525cd", "surface": "#fcf8ff", "error": "#ba1a1a",
                "surface-container-lowest": "#ffffff", "surface-container-low": "#f5f2ff", "outline-variant": "#c7c4d8"
            },
            borderRadius: { "lg": "1rem" },
            spacing: { "margin-mobile": "16px", "unit": "4px" }
          },
        },
      }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #fcf8ff; }
        .precision-shadow { box-shadow: 0 1px 3px rgba(0,0,0,0.02), 0 4px 12px rgba(53, 37, 205, 0.04); }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    </style>
</head>
<body class="min-h-screen flex flex-col items-center justify-between overflow-x-hidden">

<main class="flex-grow flex items-center justify-center w-full px-margin-mobile md:px-0 py-12">
    <div class="w-full max-w-[480px] space-y-8 py-8">
        
        <div class="text-center space-y-3">
            <div class="inline-flex items-center justify-center p-3 bg-primary rounded-xl precision-shadow mb-4">
                <span class="material-symbols-outlined text-white text-4xl">admin_panel_settings</span>
            </div>
            <h1 class="text-3xl font-bold text-slate-900 tracking-tight">SAPA SuperAdmin Portal</h1>
            <p class="text-sm text-on-surface-variant px-8">Sistem Monitoring Kehadiran Terpusat. Silakan masuk untuk mengelola data sekolah, guru, dan siswa.</p>
        </div>
        
        <div class="bg-surface-container-lowest rounded-lg precision-shadow p-8 md:p-10 border border-outline-variant/30">
            
            <?php if (!empty($error_message)): ?>
                <div class="mb-4 p-3 bg-red-100 text-red-700 text-sm font-semibold rounded-lg flex items-center gap-2">
                    <span class="material-symbols-outlined">error</span>
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>

            <form class="space-y-6" method="POST" action="login.php">
                
                <div class="space-y-2">
                    <label class="text-sm font-bold text-on-surface-variant block" for="admin-email">Alamat Email</label>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">mail</span>
                        <input class="w-full pl-12 pr-4 py-3.5 bg-white border border-outline-variant rounded-lg text-sm focus:ring-4 focus:ring-primary/10 focus:border-primary transition-all outline-none" id="admin-email" name="email" placeholder="nama@email.com" type="email" required>
                    </div>
                </div>
                
                <div class="space-y-2">
                    <div class="flex justify-between items-center">
                        <label class="text-sm font-bold text-on-surface-variant" for="password">Kata Sandi</label>
                        <a class="text-sm text-primary font-semibold hover:underline" href="forgot_password.php">Lupa Kata Sandi?</a>
                    </div>
                    <div class="relative group">
                        <span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-slate-400">key</span>
                        <input class="w-full pl-12 pr-12 py-3.5 bg-white border border-outline-variant rounded-lg text-sm focus:ring-4 focus:ring-primary/10 focus:border-primary transition-all outline-none" id="password" name="password" placeholder="••••••••••••" type="password" required>
                        <button class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-800 transition-colors" type="button" id="toggle-password">
                            <span class="material-symbols-outlined" id="eye-icon">visibility</span>
                        </button>
                    </div>
                </div>
                
                <div class="pt-2">
                    <button type="submit" class="w-full py-4 bg-primary text-white font-bold text-base rounded-lg precision-shadow hover:bg-opacity-90 transition-all active:scale-[0.98] flex items-center justify-center gap-3">
                        Masuk
                        <span class="material-symbols-outlined">arrow_forward</span>
                    </button>
                    
                    <div class="mt-4 text-center">
                        <p class="text-sm text-on-surface-variant">
                            Belum punya akun? <a class="text-primary font-bold hover:underline" href="register.php">Daftar</a>
                        </p>
                    </div>
                </div>
            </form>

        </div>
    </div>
</main>

<script>
    // Fitur Show/Hide Password Toggle
    const passwordInput = document.getElementById('password');
    const togglePasswordBtn = document.getElementById('toggle-password');
    const eyeIcon = document.getElementById('eye-icon');

    togglePasswordBtn.addEventListener('click', () => {
        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            eyeIcon.textContent = 'visibility_off';
        } else {
            passwordInput.type = 'password';
            eyeIcon.textContent = 'visibility';
        }
    });
</script>

</body>
</html>
