<?php
// superadmin/auth/reset_password.php
session_start();
require_once "../includes/db.php";

$error_message = "";
$success_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accessToken = trim($_POST["access_token"] ?? "");
    $newPassword = $_POST["new_password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (!$accessToken) {
        $error_message = "Token reset tidak ditemukan. Buka ulang tautan dari email terbaru.";
    } elseif (!$newPassword || !$confirmPassword) {
        $error_message = "Kata sandi baru dan konfirmasi wajib diisi.";
    } elseif (strlen($newPassword) < 6) {
        $error_message = "Kata sandi minimal 6 karakter.";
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
                "Authorization: Bearer " . $accessToken,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            $error_message = "Gagal menghubungi server reset password.";
        } elseif ($httpCode >= 200 && $httpCode < 300) {
            $success_message = "Kata sandi berhasil diperbarui. Silakan masuk kembali.";
        } else {
            $result = json_decode($response, true);
            $error_message = $result["msg"] ?? $result["error_description"] ?? "Tautan reset tidak valid atau sudah kedaluwarsa.";
        }
    }
}
?>

<!DOCTYPE html>
<html class="h-full" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>SAPA SuperAdmin Portal | Password Baru</title>
    <link rel="icon" type="image/png" href="../assets/favicon.png"/>
    <link href="https://fonts.googleapis.com" rel="preconnect"/>
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script>
      tailwind.config = {
        theme: {
          extend: {
            colors: {
              "primary": "#3525cd",
              "background": "#fcf8ff",
              "on-surface": "#1b1b24",
              "on-surface-variant": "#464555",
              "outline-variant": "#c7c4d8",
              "surface-container-lowest": "#ffffff"
            },
            borderRadius: { "lg": "0.5rem", "xl": "0.75rem" },
            spacing: { "margin-mobile": "16px" }
          }
        }
      }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #fcf8ff; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .precision-shadow { box-shadow: 0 1px 1px 0 rgba(226, 232, 240, 1), 0 4px 12px 0 rgba(0, 0, 0, 0.02); }
    </style>
</head>
<body class="bg-background h-full flex items-center justify-center p-6">

<main class="w-full max-w-[440px]">
    <div class="flex flex-col items-center mb-10">
        <div class="w-12 h-12 bg-primary rounded-xl flex items-center justify-center mb-4 shadow-lg shadow-primary/20">
            <span class="material-symbols-outlined text-white text-[28px]">lock_reset</span>
        </div>
        <h1 class="text-xl font-bold text-primary tracking-tight">SAPA SuperAdmin Portal</h1>
    </div>

    <div class="bg-surface-container-lowest rounded-xl p-8 md:p-10 precision-shadow border border-outline-variant/30">
        <?php if (!empty($error_message)): ?>
            <div class="mb-4 p-3 bg-red-100 text-red-700 text-sm font-semibold rounded-lg flex items-center gap-2">
                <span class="material-symbols-outlined">error</span>
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="text-center py-4">
                <div class="w-16 h-16 bg-green-50 rounded-full flex items-center justify-center mx-auto mb-4 border border-green-100">
                    <span class="material-symbols-outlined text-green-600 text-[32px]">check_circle</span>
                </div>
                <h2 class="text-lg font-bold text-on-surface mb-2">Password Berhasil Diubah</h2>
                <p class="text-sm text-on-surface-variant mb-6"><?= htmlspecialchars($success_message) ?></p>
                <a href="login.php" class="inline-flex items-center justify-center gap-2 w-full bg-primary text-white font-bold py-3.5 rounded-lg">
                    Masuk
                    <span class="material-symbols-outlined text-[20px]">arrow_forward</span>
                </a>
            </div>
        <?php else: ?>
            <div class="mb-8">
                <h2 class="text-lg font-bold text-on-surface mb-2">Buat Kata Sandi Baru</h2>
                <p class="text-sm text-on-surface-variant">Masukkan kata sandi baru untuk akun Anda.</p>
            </div>

            <div id="tokenWarning" class="hidden mb-4 p-3 bg-amber-100 text-amber-800 text-sm font-semibold rounded-lg">
                Token reset tidak ditemukan. Pastikan Anda membuka tautan langsung dari email terbaru.
            </div>

            <form class="space-y-5" method="POST" action="reset_password.php" id="resetPasswordForm">
                <input type="hidden" name="access_token" id="accessToken" value="">

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-on-surface-variant ml-1" for="new_password">Kata Sandi Baru</label>
                    <div class="relative">
                        <input class="w-full px-4 py-3 pr-11 bg-white border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-primary" id="new_password" name="new_password" required minlength="6" type="password" placeholder="Minimal 6 karakter">
                        <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 transition-colors" data-target="new_password" aria-label="Lihat kata sandi baru">
                            <span class="material-symbols-outlined text-[20px]">visibility</span>
                        </button>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-on-surface-variant ml-1" for="confirm_password">Konfirmasi Kata Sandi</label>
                    <div class="relative">
                        <input class="w-full px-4 py-3 pr-11 bg-white border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-primary" id="confirm_password" name="confirm_password" required minlength="6" type="password" placeholder="Ulangi kata sandi baru">
                        <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 transition-colors" data-target="confirm_password" aria-label="Lihat konfirmasi kata sandi">
                            <span class="material-symbols-outlined text-[20px]">visibility</span>
                        </button>
                    </div>
                </div>

                <button class="w-full bg-primary hover:bg-opacity-90 text-white font-bold py-3.5 rounded-lg flex items-center justify-center gap-2 shadow-md shadow-primary/20 disabled:opacity-50 disabled:cursor-not-allowed" id="submitBtn" type="submit" disabled>
                    Simpan Kata Sandi
                    <span class="material-symbols-outlined text-[20px]">check</span>
                </button>
            </form>
        <?php endif; ?>
    </div>
</main>

<script>
    const params = new URLSearchParams(window.location.hash.replace(/^#/, ''));
    const accessToken = params.get('access_token');
    const tokenInput = document.getElementById('accessToken');
    const submitBtn = document.getElementById('submitBtn');
    const tokenWarning = document.getElementById('tokenWarning');

    if (accessToken && tokenInput && submitBtn) {
        tokenInput.value = accessToken;
        submitBtn.disabled = false;
        window.history.replaceState(null, document.title, window.location.pathname);
    } else if (tokenWarning) {
        tokenWarning.classList.remove('hidden');
    }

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
</script>
</body>
</html>
