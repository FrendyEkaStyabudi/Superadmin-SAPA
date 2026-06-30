<?php
// superadmin/settings.php
require_once "includes/db.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["access_token"])) {
    header("Location: auth/login.php");
    exit();
}

$success_message = "";
$error_message = "";

// ── Handle POST: ubah password ────────────────────────────────────────────────
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["form_type"] ?? "") === "change_password"
) {
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (!$newPassword || !$confirmPassword) {
        $error_message = "Semua kolom kata sandi wajib diisi.";
    } elseif (strlen($newPassword) < 6) {
        $error_message = "Kata sandi baru minimal 6 karakter.";
    } elseif ($newPassword !== $confirmPassword) {
        $error_message = "Konfirmasi kata sandi tidak cocok.";
    } else {
        $ch = curl_init($supabase_url . "/auth/v1/user");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => "PUT",
            CURLOPT_POSTFIELDS => json_encode(["password" => $newPassword]),
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/json",
                "apikey: " . $supabase_key,
                "Authorization: Bearer " . ($_SESSION["access_token"] ?? ""),
            ],
        ]);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlError) {
            $error_message = "Gagal menghubungi server autentikasi.";
        } elseif ($http_code >= 200 && $http_code < 300) {
            $success_message = "Kata sandi berhasil diperbarui.";
        } else {
            $r = json_decode($response, true);
            $error_message =
                $r["message"] ??
                ($r["error_description"] ?? "Gagal memperbarui kata sandi.");
        }
    }
}

// ── Statistik ringkas ─────────────────────────────────────────────────────────
$adminName =
    $_SESSION["display_name"] ?? null ?:
    ($_SESSION["nama_lengkap"] ?? null ?:
    ($_SESSION["user_name"] ?? null ?:
    "Superadmin"));
$adminEmail = $_SESSION["user_email"] ?? "-";
$adminRole = $_SESSION["user_role"] ?? "Superadmin";
?>
<!DOCTYPE html>
<html class="light" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Pengaturan | SAPA Superadmin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: { extend: {
                colors: {
                    "primary": "#3525cd", "outline-variant": "#c7c4d8",
                    "surface-container-lowest": "#ffffff", "surface-container-low": "#f5f2ff",
                    "on-surface": "#1b1b24", "on-surface-variant": "#464555", "surface": "#fcf8ff"
                },
                spacing: { "sidebar-width": "280px" }
            }}
        }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900">

    <?php include "includes/sidebar.php"; ?>
    <?php include "includes/header.php"; ?>

    <main class="ml-[280px] pt-16 min-h-screen">
        <div class="max-w-[860px] mx-auto p-8 py-10 space-y-8">

            <!-- Page Header -->
            <div>
                <h2 class="text-2xl font-bold text-slate-900">Pengaturan</h2>
                <p class="text-slate-500 text-sm mt-1">Kelola akun dan informasi sistem.</p>
            </div>

            <!-- Alert -->
            <?php if ($success_message): ?>
                <div class="flex items-center gap-3 p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm font-semibold">
                    <span class="material-symbols-outlined text-emerald-600">check_circle</span>
                    <?= htmlspecialchars($success_message) ?>
                </div>
            <?php elseif ($error_message): ?>
                <div class="flex items-center gap-3 p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-sm font-semibold">
                    <span class="material-symbols-outlined text-red-600">error</span>
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>

            <!-- ── Statistik Jaringan ───────────────────────────────────── -->
            <!-- ── Profil Akun ─────────────────────────────────────────── -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-[20px]">manage_accounts</span>
                    <h3 class="font-bold text-slate-900">Profil Akun</h3>
                </div>
                <div class="p-6 flex items-center gap-5">
                    <div class="w-14 h-14 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold text-2xl flex-shrink-0 border border-primary/20">
                        <?= strtoupper(substr($adminName, 0, 1)) ?>
                    </div>
                    <div>
                        <p class="font-bold text-slate-900 text-lg"><?= htmlspecialchars(
                            $adminName,
                        ) ?></p>
                        <p class="text-sm text-slate-500"><?= htmlspecialchars(
                            $adminEmail,
                        ) ?></p>
                        <span class="inline-block mt-1.5 px-2.5 py-0.5 bg-primary/10 text-primary text-xs font-bold rounded-full uppercase tracking-wide">
                            <?= htmlspecialchars($adminRole) ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- ── Ubah Kata Sandi ─────────────────────────────────────── -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[20px]">lock</span>
                        <h3 class="font-bold text-slate-900">Kata Sandi</h3>
                    </div>
                    <button id="togglePasswordForm"
                        class="px-4 py-2 text-sm font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 rounded-lg transition-all">
                        Ubah Kata Sandi
                    </button>
                </div>

                <div id="passwordForm" class="hidden p-6">
                    <form method="POST" action="settings.php" class="space-y-4 max-w-md">
                        <input type="hidden" name="form_type" value="change_password">
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-1.5">Kata Sandi Baru</label>
                            <div class="relative">
                                <input type="password" name="new_password" id="new_password" required placeholder="Minimal 6 karakter"
                                    class="w-full px-4 py-2.5 pr-11 rounded-lg border border-slate-200 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all">
                                <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 transition-colors" data-target="new_password" aria-label="Lihat kata sandi baru">
                                    <span class="material-symbols-outlined text-[20px]">visibility</span>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-1.5">Konfirmasi Kata Sandi</label>
                            <div class="relative">
                                <input type="password" name="confirm_password" id="confirm_password" required placeholder="Ulangi kata sandi baru"
                                    class="w-full px-4 py-2.5 pr-11 rounded-lg border border-slate-200 text-sm focus:ring-2 focus:ring-primary/20 focus:border-primary outline-none transition-all">
                                <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 transition-colors" data-target="confirm_password" aria-label="Lihat konfirmasi kata sandi">
                                    <span class="material-symbols-outlined text-[20px]">visibility</span>
                                </button>
                            </div>
                        </div>
                        <div class="flex gap-3 pt-1">
                            <button type="submit"
                                class="px-6 py-2.5 bg-primary text-white rounded-lg text-sm font-bold hover:bg-primary/90 transition-all">
                                Simpan
                            </button>
                            <button type="button" id="cancelPasswordForm"
                                class="px-6 py-2.5 border border-slate-200 text-slate-600 rounded-lg text-sm font-bold hover:bg-slate-50 transition-all">
                                Batal
                            </button>
                        </div>
                    </form>
                </div>

                <div class="px-6 py-4 border-t border-slate-100 flex items-center justify-between">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">Keluar dari semua sesi</p>
                        <p class="text-xs text-slate-400 mt-0.5">Akhiri semua sesi aktif dan kembali ke halaman login.</p>
                    </div>
                    <a href="logout.php"
                        class="px-4 py-2 text-sm font-bold border border-red-200 text-red-600 hover:bg-red-50 rounded-lg transition-all">
                        Logout
                    </a>
                </div>
            </div>

            <!-- ── Info Sistem ─────────────────────────────────────────── -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary text-[20px]">info</span>
                    <h3 class="font-bold text-slate-900">Info Sistem</h3>
                </div>
                <div class="divide-y divide-slate-100">
                    <div class="px-6 py-3 flex items-center justify-between">
                        <p class="text-sm text-slate-500">Nama Sistem</p>
                        <p class="text-sm font-semibold text-slate-800">SAPA Superadmin Portal</p>
                    </div>
                    <div class="px-6 py-3 flex items-center justify-between">
                        <p class="text-sm text-slate-500">Versi PHP</p>
                        <p class="text-sm font-semibold text-slate-800"><?= phpversion() ?></p>
                    </div>
                    <div class="px-6 py-3 flex items-center justify-between">
                        <p class="text-sm text-slate-500">Database</p>
                        <p class="text-sm font-semibold text-slate-800">PostgreSQL (Supabase)</p>
                    </div>
                    <div class="px-6 py-3 flex items-center justify-between">
                        <p class="text-sm text-slate-500">Waktu Server</p>
                        <p class="text-sm font-semibold text-slate-800"><?= date(
                            "d M Y, H:i",
                        ) ?> WIB</p>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <script>
        const toggleBtn    = document.getElementById('togglePasswordForm');
        const cancelBtn    = document.getElementById('cancelPasswordForm');
        const passwordForm = document.getElementById('passwordForm');

        toggleBtn.addEventListener('click', () => {
            passwordForm.classList.toggle('hidden');
        });

        cancelBtn.addEventListener('click', () => {
            passwordForm.classList.add('hidden');
            passwordForm.querySelector('form').reset();
            document.querySelectorAll('.toggle-password').forEach((button) => {
                const input = document.getElementById(button.dataset.target);
                const icon = button.querySelector('.material-symbols-outlined');
                if (input && icon) {
                    input.type = 'password';
                    icon.textContent = 'visibility';
                }
            });
        });

        document.querySelectorAll('.toggle-password').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.target);
                const icon = button.querySelector('.material-symbols-outlined');
                if (!input || !icon) return;

                const showPassword = input.type === 'password';
                input.type = showPassword ? 'text' : 'password';
                icon.textContent = showPassword ? 'visibility_off' : 'visibility';
            });
        });

        <?php if ($success_message || $error_message): ?>
            passwordForm.classList.remove('hidden');
        <?php endif; ?>
    </script>
</body>
</html>
