<?php
// superadmin/guru.php
session_start();

if (empty($_SESSION["access_token"])) {
    header("Location: auth/login.php");
    exit();
}

require_once "includes/db.php";

$error_message = "";
$success_message = "";

function uuidv4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf("%s%s-%s-%s-%s-%s%s%s", str_split(bin2hex($data), 4));
}

try {
    if (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        ($_POST["form_type"] ?? "") === "add_guru"
    ) {
        $namaGuru = trim(
            filter_input(
                INPUT_POST,
                "nama_lengkap",
                FILTER_SANITIZE_SPECIAL_CHARS,
            ),
        );
        $nip = trim(
            filter_input(INPUT_POST, "nis_nip", FILTER_SANITIZE_SPECIAL_CHARS),
        );
        $gender = trim(
            filter_input(INPUT_POST, "gender", FILTER_SANITIZE_SPECIAL_CHARS),
        );
        $sekolahId = filter_input(
            INPUT_POST,
            "sekolah_id",
            FILTER_VALIDATE_INT,
        );
        $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);
        $password = $_POST["password"] ?? "";

        if (!$namaGuru || !$nip || !$email || !$password) {
            $error_message =
                "Nama lengkap, NIP, email, dan password wajib diisi.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Alamat email tidak valid.";
        } elseif (strlen($password) < 6) {
            $error_message = "Password minimal 6 karakter.";
        } else {
            // Supabase Admin API — buat akun tanpa verifikasi email
            $signUpPayload = [
                "email"         => $email,
                "password"      => $password,
                "email_confirm" => true,
                "user_metadata" => [
                    "full_name"    => $namaGuru,
                    "display_name" => $namaGuru,
                    "role"         => "guru",
                    "nis_nip"      => $nip,
                    "gender"       => $gender,
                    "sekolah_id"   => $sekolahId ?: null,
                ],
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $supabase_url . "/auth/v1/admin/users");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json",
                "apikey: "         . $supabase_service_key,
                "Authorization: Bearer " . $supabase_service_key,
            ]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($signUpPayload));
            $result    = curl_exec($ch);
            $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                $error_message = "cURL error: " . $curlError;
                error_log("[GURU ADD] cURL error: " . $curlError);
            } else {
                $response = json_decode($result, true);
                if (!empty($response["error"]) || !empty($response["error_code"]) || !empty($response["msg"])) {
                    $rawErr = $response["error_description"]
                        ?? $response["msg"]
                        ?? $response["message"]
                        ?? (is_string($response["error"]) ? $response["error"] : json_encode($response["error"]))
                        ?? "Error tidak diketahui dari Supabase.";
                    $error_message = "Gagal membuat akun: " . $rawErr;
                    // Log raw response untuk debug
                    error_log("[GURU ADD] Supabase response: " . $result);
                } else {
                    // Admin API mengembalikan user langsung di root, bukan nested di "user"
                    $userId = $response["id"] ?? ($response["user"]["id"] ?? null);
                    if ($userId) {
                        $stmtInsert = $pdo->prepare(
                            "INSERT INTO public.users_info (id, nama_lengkap, role, nis_nip, sekolah_id, gender) VALUES (:id, :nama, 'guru', :nip, :sekolah_id, :gender)",
                        );
                        $stmtInsert->execute([
                            ":id"         => $userId, // pakai UUID dari Supabase Auth
                            ":nama"       => $namaGuru,
                            ":nip"        => $nip,
                            ":sekolah_id" => $sekolahId ?: null,
                            ":gender"     => $gender ?: null,
                        ]);
                        $success_message = "Guru baru berhasil ditambahkan.";
                    } else {
                        $error_message = "Gagal membuat akun: user ID tidak ditemukan. Response: " . $result;
                        error_log("[GURU ADD] No user ID in response (HTTP $httpCode): " . $result);
                    }
                }
            }
        }
    } elseif (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        ($_POST["form_type"] ?? "") === "update_guru"
    ) {
        $guruId = trim($_POST["record_id"] ?? "");
        $namaGuru = trim(
            filter_input(
                INPUT_POST,
                "nama_lengkap",
                FILTER_SANITIZE_SPECIAL_CHARS,
            ),
        );
        $nip = trim(
            filter_input(INPUT_POST, "nis_nip", FILTER_SANITIZE_SPECIAL_CHARS),
        );
        $gender = trim(
            filter_input(INPUT_POST, "gender", FILTER_SANITIZE_SPECIAL_CHARS),
        );
        $sekolahId = filter_input(
            INPUT_POST,
            "sekolah_id",
            FILTER_VALIDATE_INT,
        );
        $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);

        $password = $_POST['password'] ?? '';

        if (!$guruId || !$namaGuru || !$nip || !$email) {
            $error_message = "Semua data guru wajib diisi untuk pembaruan.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Alamat email tidak valid.";
        } elseif ($password !== '' && strlen($password) < 6) {
            $error_message = "Password baru minimal 6 karakter.";
        } else {
            // Update data di users_info
            $stmtUpdate = $pdo->prepare(
                "UPDATE public.users_info SET nama_lengkap = :nama, nis_nip = :nip, sekolah_id = :sekolah_id, gender = :gender WHERE id = :id AND role ILIKE 'guru'",
            );
            $stmtUpdate->execute([
                ":id"         => $guruId,
                ":nama"       => $namaGuru,
                ":nip"        => $nip,
                ":sekolah_id" => $sekolahId ?: null,
                ":gender"     => $gender ?: null,
            ]);

            // Jika password diisi, update password di Supabase Auth
            if ($password !== '') {
                $ch = curl_init($supabase_url . '/auth/v1/admin/users/' . $guruId);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CUSTOMREQUEST  => 'PUT',
                    CURLOPT_POSTFIELDS     => json_encode(['password' => $password]),
                    CURLOPT_HTTPHEADER     => [
                        'Content-Type: application/json',
                        'apikey: '         . $supabase_service_key,
                        'Authorization: Bearer ' . $supabase_service_key,
                    ],
                ]);
                $pwResult   = curl_exec($ch);
                $pwHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $pwCurlErr  = curl_error($ch);
                curl_close($ch);

                if ($pwCurlErr) {
                    $error_message = "Data tersimpan, tapi gagal update password: " . $pwCurlErr;
                    error_log("[GURU UPDATE PW] cURL error: " . $pwCurlErr);
                } elseif ($pwHttpCode !== 200) {
                    $pwResp = json_decode($pwResult, true);
                    $pwErr  = $pwResp['message'] ?? $pwResp['error_description'] ?? $pwResult;
                    $error_message = "Data tersimpan, tapi gagal update password: " . $pwErr;
                    error_log("[GURU UPDATE PW] Supabase error (HTTP $pwHttpCode): " . $pwResult);
                } else {
                    $success_message = "Data guru dan password berhasil diperbarui.";
                }
            } else {
                $success_message = "Data guru berhasil diperbarui.";
            }
        }
    } elseif (
        $_SERVER["REQUEST_METHOD"] === "POST" &&
        ($_POST["form_type"] ?? "") === "delete_guru"
    ) {
        $guruId = trim($_POST["record_id"] ?? "");
        if ($guruId) {
            $stmtDelete = $pdo->prepare(
                "DELETE FROM public.users_info WHERE id = :id AND role ILIKE 'guru'",
            );
            $stmtDelete->execute([":id" => $guruId]);
            $success_message = "Data guru berhasil dihapus.";
        } else {
            $error_message = "Data guru tidak ditemukan untuk dihapus.";
        }
    }

    $stmtSekolahList = $pdo->query(
        "SELECT id, nama_sekolah FROM public.sekolah ORDER BY nama_sekolah ASC",
    );
    $sekolahList = $stmtSekolahList->fetchAll();

    // 1. Menghitung Total Guru
    $stmtTotal = $pdo->query(
        "SELECT count(id) as total FROM public.users_info WHERE role ILIKE 'guru'",
    );
    $totalGuru = (int) $stmtTotal->fetch()["total"];

    // Paginasi server-side
    $perPage = 10;
    $page = max(1, (int) ($_GET["page"] ?? 1));
    $totalPages = (int) ceil($totalGuru / $perPage);
    $page = min($page, max(1, $totalPages)); // clamp ke halaman valid
    $offset = ($page - 1) * $perPage;

    // 2. Mengambil Data Guru beserta Nama Sekolah dan Email dari auth.users
    $sql = "SELECT u.id, u.nama_lengkap, u.nis_nip, u.role, u.gender, u.sekolah_id, s.nama_sekolah,
                   au.email
            FROM public.users_info u
            LEFT JOIN public.sekolah s ON u.sekolah_id = s.id
            LEFT JOIN auth.users au ON au.id = u.id
            WHERE u.role ILIKE 'guru'
            ORDER BY u.nama_lengkap ASC
            LIMIT :limit OFFSET :offset";

    $stmtGuru = $pdo->prepare($sql);
    $stmtGuru->bindValue(":limit", $perPage, PDO::PARAM_INT);
    $stmtGuru->bindValue(":offset", $offset, PDO::PARAM_INT);
    $stmtGuru->execute();
    $dataGuru = $stmtGuru->fetchAll();

    // Statistik tambahan
    $totalGuruLaki = (int) $pdo
        ->query(
            "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'guru' AND gender ILIKE 'Laki-laki'",
        )
        ->fetchColumn();
    $totalGuruPerem = (int) $pdo
        ->query(
            "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'guru' AND gender ILIKE 'Perempuan'",
        )
        ->fetchColumn();
    $totalSekolahGuru = (int) $pdo
        ->query(
            "SELECT COUNT(DISTINCT sekolah_id) FROM public.users_info WHERE role ILIKE 'guru' AND sekolah_id IS NOT NULL",
        )
        ->fetchColumn();
    $guruTanpaSekolah = (int) $pdo
        ->query(
            "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'guru' AND sekolah_id IS NULL",
        )
        ->fetchColumn();
} catch (PDOException $e) {
    die("Error mengambil data guru: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Manajemen Data Guru | EduAdmin Pro</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="shortcut icon" type="image/png" href="assets/favicon.png">
    <link rel="apple-touch-icon" href="assets/favicon.png">
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "surface-bright": "#fcf8ff", "surface-container-highest": "#e4e1ee", "outline-variant": "#c7c4d8",
                        "error": "#ba1a1a", "surface-container": "#f0ecf9", "primary": "#3525cd", "on-error-container": "#93000a",
                        "on-background": "#1b1b24", "on-tertiary-container": "#ffd2be", "on-surface-variant": "#464555",
                        "on-primary-fixed-variant": "#3323cc", "error-container": "#ffdad6", "secondary": "#565e74",
                        "surface-variant": "#e4e1ee", "secondary-fixed-dim": "#bec6e0", "on-error": "#ffffff",
                        "on-secondary-container": "#5c647a", "outline": "#777587", "tertiary-container": "#a44100",
                        "on-primary": "#ffffff", "on-primary-container": "#dad7ff", "on-secondary-fixed-variant": "#3f465c",
                        "tertiary-fixed-dim": "#ffb695", "surface-container-lowest": "#ffffff", "surface-container-low": "#f5f2ff",
                        "background": "#fcf8ff", "surface-tint": "#4d44e3", "inverse-surface": "#302f39", "primary-container": "#4f46e5",
                        "surface-dim": "#dcd8e5", "inverse-primary": "#c3c0ff", "on-tertiary-fixed-variant": "#7b2f00",
                        "on-tertiary": "#ffffff", "secondary-container": "#dae2fd", "primary-fixed": "#e2dfff", "inverse-on-surface": "#f3effc",
                        "on-tertiary-fixed": "#351000", "primary-fixed-dim": "#c3c0ff", "on-primary-fixed": "#0f0069",
                        "surface-container-high": "#eae6f4", "on-secondary-fixed": "#131b2e", "on-secondary": "#ffffff",
                        "tertiary-fixed": "#ffdbcc", "tertiary": "#7e3000", "on-surface": "#1b1b24", "surface": "#fcf8ff", "secondary-fixed": "#dae2fd"
                    },
                    borderRadius: { "DEFAULT": "0.25rem", "lg": "0.5rem", "xl": "0.75rem", "full": "9999px" },
                    spacing: { "gutter": "24px", "margin-desktop": "32px", "container-max-width": "1440px", "unit": "4px", "sidebar-width": "280px", "margin-mobile": "16px" },
                    fontFamily: { "body-md": ["Plus Jakarta Sans"], "display-lg": ["Plus Jakarta Sans"], "label-md": ["Plus Jakarta Sans"], "headline-lg-mobile": ["Plus Jakarta Sans"], "headline-lg": ["Plus Jakarta Sans"], "headline-md": ["Plus Jakarta Sans"], "body-lg": ["Plus Jakarta Sans"], "title-lg": ["Plus Jakarta Sans"], "label-sm": ["Plus Jakarta Sans"] }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    </style>
</head>
<body class="bg-surface text-on-surface antialiased custom-scrollbar">

    <?php include "includes/sidebar.php"; ?>
    <?php include "includes/header.php"; ?>

    <main class="ml-sidebar-width pt-16 min-h-screen bg-slate-50">
        <div class="max-w-container-max-width mx-auto p-margin-desktop space-y-10">

            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h2 class="text-headline-md font-headline-md text-on-surface">Manajemen Data Guru</h2>
                    <p class="text-body-md text-on-surface-variant mt-1">Direktori profil tenaga pendidik dan akses institusi.</p>
                </div>
                <button id="openGuruModal" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-lg font-label-md shadow-lg shadow-primary/20 hover:scale-[1.02] active:scale-95 transition-all duration-200">
                    <span class="material-symbols-outlined">person_add</span>
                    Tambah Guru Baru
                </button>
            </div>

            <?php if (!empty($error_message)): ?>
                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-700 space-y-1">
                    <div class="flex items-center gap-2 font-semibold">
                        <span class="material-symbols-outlined text-red-500 text-[18px]">error</span>
                        <?= htmlspecialchars($error_message) ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php if (!empty($success_message)): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-700 flex items-center gap-2 font-semibold">
                    <span class="material-symbols-outlined text-emerald-500 text-[18px]">check_circle</span>
                    <?= htmlspecialchars($success_message) ?>
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-5">
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-indigo-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-indigo-600 text-[20px]">school</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Total Guru</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $totalGuru,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1">Terdaftar di sistem</p>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-blue-600 text-[20px]">man</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Laki-laki</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $totalGuruLaki,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1"><?= $totalGuru > 0
                        ? round(($totalGuruLaki / $totalGuru) * 100, 1)
                        : 0 ?>% dari total</p>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-pink-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-pink-500 text-[20px]">woman</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Perempuan</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $totalGuruPerem,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1"><?= $totalGuru > 0
                        ? round(($totalGuruPerem / $totalGuru) * 100, 1)
                        : 0 ?>% dari total</p>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-amber-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-amber-600 text-[20px]">account_balance</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Sekolah Aktif</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $totalSekolahGuru,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1"><?= number_format(
                        $guruTanpaSekolah,
                    ) ?> belum ditugaskan</p>
                </div>
            </div>

            <div id="guruModal" class="fixed inset-0 z-[1000] hidden flex items-center justify-center p-4">
                <div class="w-full max-w-3xl overflow-hidden rounded-3xl bg-white shadow-2xl mx-4">
                    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-5">
                        <div>
                            <h3 id="guruModalTitle" class="text-xl font-semibold text-slate-900">Tambah Guru Baru</h3>
                            <p class="text-sm text-slate-500">Form input untuk menambahkan guru baru ke sistem.</p>
                        </div>
                        <button type="button" id="closeGuruModal" class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-700 hover:bg-slate-200">
                            <span class="material-symbols-outlined">close</span>
                        </button>
                    </div>
                    <div class="p-6">
                        <form method="POST" action="guru.php" class="grid gap-4 md:grid-cols-2" id="guruForm">
                            <input type="hidden" name="form_type" value="add_guru" id="form_type">
                            <input type="hidden" name="record_id" id="record_id" value="">

                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="nama_lengkap">Nama Lengkap</label>
                                <input id="nama_lengkap" name="nama_lengkap" type="text" required class="w-full rounded-lg border border-slate-200 px-4 py-3 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none" placeholder="Budi Santoso">
                            </div>

                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="sekolah_id">Nama Sekolah</label>
                                <select id="sekolah_id" name="sekolah_id" required class="w-full rounded-lg border border-slate-200 px-4 py-3 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none">
                                    <option value="">Pilih sekolah</option>
                                    <?php foreach ($sekolahList as $sekolah): ?>
                                        <option value="<?= htmlspecialchars(
                                            $sekolah["id"],
                                        ) ?>"><?= htmlspecialchars(
    $sekolah["nama_sekolah"],
) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="nis_nip">NIP</label>
                                <input id="nis_nip" name="nis_nip" type="text" required class="w-full rounded-lg border border-slate-200 px-4 py-3 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none" placeholder="1234567890">
                            </div>

                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="gender">Jenis Kelamin</label>
                                <select id="gender" name="gender" required class="w-full rounded-lg border border-slate-200 px-4 py-3 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none">
                                    <option value="">Pilih jenis kelamin</option>
                                    <option value="Laki-laki">Laki-laki</option>
                                    <option value="Perempuan">Perempuan</option>
                                </select>
                            </div>

                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="email">Alamat Email</label>
                                <input id="email" name="email" type="email" required class="w-full rounded-lg border border-slate-200 px-4 py-3 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none" placeholder="budi@contoh.com">
                            </div>

                                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="password">Password</label>
                                <div class="relative">
                                    <input id="password" name="password" type="password" class="w-full rounded-lg border border-slate-200 px-4 py-3 pr-11 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none" placeholder="Kosongkan bila tidak ingin mengubah password">
                                    <button type="button" id="togglePasswordVisibility" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 transition-colors" tabindex="-1">
                                        <span class="material-symbols-outlined text-[20px]" id="passwordEyeIcon">visibility</span>
                                    </button>
                                </div>
                                <p id="passwordNote" class="text-xs text-slate-500">Masukkan password minimal 6 karakter saat menambahkan guru baru. Kosongkan bila tidak ingin mengubah password saat edit.</p>
                            </div>

                            <div class="md:col-span-2 flex justify-end gap-3 mt-2">
                                <button type="button" id="cancelGuruModal" class="inline-flex items-center gap-2 px-6 py-3 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 transition">Batal</button>
                                <button type="submit" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-white rounded-lg font-semibold hover:bg-primary/90 transition">Simpan Guru</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>



            <div class="bg-surface-container-lowest rounded-xl border border-outline-variant/50 shadow-sm overflow-hidden">
                <div class="px-8 py-6 border-b border-outline-variant/30 flex items-center justify-between">
                    <div class="flex items-center gap-6">
                        <h3 class="text-lg font-bold text-slate-800">Daftar Guru Aktif</h3>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
                            <input id="guruSearchInput" type="text" placeholder="Cari guru..." class="pl-9 pr-4 py-2 text-sm border border-outline-variant rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-primary/50 transition-all w-56" />
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-surface-container-low/50">
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Profil & Nama Lengkap</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">NIP</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Peran</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Asal Sekolah</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Gender</th>
                                <th class="px-8 py-5 border-b border-outline-variant/30 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/20">
                            <?php if (empty($dataGuru)): ?>
                                <tr>
                                    <td colspan="6" class="px-8 py-12 text-center text-slate-400">Belum ada data guru yang terdaftar.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dataGuru as $guru): ?>
                                <tr class="hover:bg-slate-50/80 transition-colors group">
                                    <td class="px-8 py-6">
                                        <div class="flex items-center gap-4">
                                            <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center flex-shrink-0 shadow-sm font-bold">
                                                <?= strtoupper(
                                                    substr(
                                                        $guru["nama_lengkap"],
                                                        0,
                                                        1,
                                                    ),
                                                ) ?>
                                            </div>
                                            <div>
                                                <p class="text-body-lg font-bold text-on-surface"><?= htmlspecialchars(
                                                    $guru["nama_lengkap"],
                                                ) ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6 text-body-md text-on-surface-variant"><?= htmlspecialchars(
                                        $guru["nis_nip"],
                                    ) ?></td>
                                    <td class="px-8 py-6">
                                        <span class="px-3 py-1 rounded-full text-label-sm bg-tertiary-fixed/30 text-tertiary-container font-semibold uppercase">
                                            <?= htmlspecialchars(
                                                $guru["role"],
                                            ) ?>
                                        </span>
                                    </td>
                                    <td class="px-8 py-6 text-body-md text-on-surface-variant font-medium">
                                        <?= htmlspecialchars(
                                            $guru["nama_sekolah"] ??
                                                "Belum Diatur",
                                        ) ?>
                                    </td>
                                    <td class="px-8 py-6 text-body-md text-on-surface-variant">
                                        <?= htmlspecialchars(
                                            $guru["gender"] ?? "-",
                                        ) ?>
                                    </td>
                                    <td class="px-8 py-6 text-right flex justify-end gap-2">
                                        <button type="button" class="edit-guru-btn p-2 hover:bg-slate-200 text-blue-600 rounded-lg transition-all" title="Edit Data"
                                            data-id="<?= htmlspecialchars(
                                                $guru["id"],
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-nama="<?= htmlspecialchars(
                                                $guru["nama_lengkap"],
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-nip="<?= htmlspecialchars(
                                                $guru["nis_nip"],
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-gender="<?= htmlspecialchars(
                                                $guru["gender"] ?? "",
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-sekolah="<?= htmlspecialchars(
                                                $guru["sekolah_id"] ?? "",
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-email="<?= htmlspecialchars(
                                                $guru["email"] ?? "",
                                                ENT_QUOTES,
                                            ) ?>"
                                        >
                                            <span class="material-symbols-outlined text-sm">edit</span>
                                        </button>
                                        <form method="POST" action="guru.php" class="inline delete-form" data-item-name="<?= htmlspecialchars(
                                            $guru["nama_lengkap"],
                                            ENT_QUOTES,
                                        ) ?>">
                                            <input type="hidden" name="form_type" value="delete_guru">
                                            <input type="hidden" name="record_id" value="<?= htmlspecialchars(
                                                $guru["id"],
                                                ENT_QUOTES,
                                            ) ?>">
                                            <button type="button" class="p-2 hover:bg-red-100 text-red-600 rounded-lg transition-all delete-btn" title="Hapus Data">
                                                <span class="material-symbols-outlined text-sm">delete</span>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php
                $startRow = $totalGuru === 0 ? 0 : $offset + 1;
                $endRow = min($offset + $perPage, $totalGuru);
                ?>
                <div class="px-8 py-4 bg-slate-50 border-t border-outline-variant/30 flex items-center justify-between">
                    <p class="text-sm text-slate-500">Menampilkan <span class="font-semibold text-slate-800"><?= $startRow ?>–<?= $endRow ?></span> dari <span class="font-semibold text-slate-800"><?= $totalGuru ?></span> guru</p>
                    <div class="flex items-center gap-1">
                        <?php
                        // --- Tombol Prev ---
                        $prevDisabled =
                            $page <= 1 ? "opacity-40 pointer-events-none" : "";
                        echo '<a href="guru.php?page=' .
                            ($page - 1) .
                            '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 transition-colors ' .
                            $prevDisabled .
                            '" aria-label="Sebelumnya">';
                        echo '<span class="material-symbols-outlined text-[18px]">chevron_left</span>';
                        echo "</a>";

                        // --- Nomor Halaman ---
                        if ($totalPages <= 7) {
                            // Tampilkan semua nomor
                            for ($i = 1; $i <= $totalPages; $i++) {
                                if ($i === $page) {
                                    echo '<span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-primary text-white text-sm font-semibold">' .
                                        $i .
                                        "</span>";
                                } else {
                                    echo '<a href="guru.php?page=' .
                                        $i .
                                        '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm transition-colors">' .
                                        $i .
                                        "</a>";
                                }
                            }
                        } else {
                            // Tampilkan dengan ellipsis
                            $pages = [];
                            // Selalu tampilkan halaman 1 dan terakhir
                            // Tampilkan ±2 di sekitar halaman aktif
                            for ($i = 1; $i <= $totalPages; $i++) {
                                if (
                                    $i === 1 ||
                                    $i === $totalPages ||
                                    ($i >= $page - 2 && $i <= $page + 2)
                                ) {
                                    $pages[] = $i;
                                }
                            }
                            $prev = null;
                            foreach ($pages as $p) {
                                if ($prev !== null && $p - $prev > 1) {
                                    echo '<span class="inline-flex items-center justify-center w-9 h-9 text-slate-400 text-sm">…</span>';
                                }
                                if ($p === $page) {
                                    echo '<span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-primary text-white text-sm font-semibold">' .
                                        $p .
                                        "</span>";
                                } else {
                                    echo '<a href="guru.php?page=' .
                                        $p .
                                        '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm transition-colors">' .
                                        $p .
                                        "</a>";
                                }
                                $prev = $p;
                            }
                        }

                        // --- Tombol Next ---
                        $nextDisabled =
                            $page >= $totalPages
                                ? "opacity-40 pointer-events-none"
                                : "";
                        echo '<a href="guru.php?page=' .
                            ($page + 1) .
                            '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 transition-colors ' .
                            $nextDisabled .
                            '" aria-label="Berikutnya">';
                        echo '<span class="material-symbols-outlined text-[18px]">chevron_right</span>';
                        echo "</a>";
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const guruSearchInput = document.getElementById('guruSearchInput');
        const guruTableBody = document.querySelector('table tbody');

        guruSearchInput?.addEventListener('input', () => {
            const keyword = guruSearchInput.value.toLowerCase().trim();
            const rows = guruTableBody.querySelectorAll('tr');
            let found = 0;

            rows.forEach(row => {
                // skip the "no data" row
                if (row.querySelector('td[colspan]')) return;
                const text = row.textContent.toLowerCase();
                const match = text.includes(keyword);
                row.style.display = match ? '' : 'none';
                if (match) found++;
            });

            // show/hide empty-state row
            let emptyRow = guruTableBody.querySelector('.search-empty-row');
            if (found === 0 && keyword !== '') {
                if (!emptyRow) {
                    emptyRow = document.createElement('tr');
                    emptyRow.className = 'search-empty-row';
                    emptyRow.innerHTML = `<td colspan="6" class="px-8 py-12 text-center text-slate-400">Tidak ada guru yang cocok dengan pencarian "<span class="font-semibold text-slate-600"></span>".</td>`;
                    guruTableBody.appendChild(emptyRow);
                }
                emptyRow.querySelector('span').textContent = guruSearchInput.value;
                emptyRow.style.display = '';
            } else if (emptyRow) {
                emptyRow.style.display = 'none';
            }
        });

        const openGuruModal = document.getElementById('openGuruModal');
        const closeGuruModal = document.getElementById('closeGuruModal');
        const cancelGuruModal = document.getElementById('cancelGuruModal');
        const guruModal = document.getElementById('guruModal');
        const guruForm = document.getElementById('guruForm');
        const guruModalTitle = document.getElementById('guruModalTitle');
        const submitGuruBtn = document.querySelector('#guruForm button[type="submit"]');
        const formTypeInput = document.getElementById('form_type');
        const recordIdInput = document.getElementById('record_id');
        const passwordInput = document.getElementById('password');
        const passwordNote = document.getElementById('passwordNote');

        const resetGuruForm = () => {
            formTypeInput.value = 'add_guru';
            recordIdInput.value = '';
            guruModalTitle.textContent = 'Tambah Guru Baru';
            submitGuruBtn.textContent = 'Simpan Guru';
            guruForm.reset();
            passwordInput.required = true;
            passwordNote.textContent = 'Masukkan password minimal 6 karakter saat menambahkan guru baru.';
        };

        const openModal = () => {
            guruModal.classList.remove('hidden');
        };

        const closeModal = () => {
            resetGuruForm();
            passwordInput.type = 'password';
            document.getElementById('passwordEyeIcon').textContent = 'visibility';
            guruModal.classList.add('hidden');
        };

        openGuruModal?.addEventListener('click', () => {
            resetGuruForm();
            openModal();
        });
        closeGuruModal?.addEventListener('click', closeModal);
        cancelGuruModal?.addEventListener('click', closeModal);

        window.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !guruModal.classList.contains('hidden')) {
                closeModal();
            }
        });

        document.querySelectorAll('.edit-guru-btn').forEach((button) => {
            button.addEventListener('click', () => {
                formTypeInput.value = 'update_guru';
                recordIdInput.value = button.dataset.id || '';
                guruModalTitle.textContent = 'Ubah Data Guru';
                submitGuruBtn.textContent = 'Perbarui Data Guru';
                passwordInput.required = false;
                passwordNote.textContent = 'Kosongkan bila tidak ingin mengubah password.';

                document.getElementById('nama_lengkap').value = button.dataset.nama || '';
                document.getElementById('nis_nip').value = button.dataset.nip || '';
                document.getElementById('gender').value = button.dataset.gender || '';
                document.getElementById('sekolah_id').value = button.dataset.sekolah || '';
                document.getElementById('email').value = button.dataset.email || '';
                passwordInput.value = '';
                passwordInput.type = 'password';
                document.getElementById('passwordEyeIcon').textContent = 'visibility';

                openModal();
            });
        });
        // Delete confirmation modal handling
        const deleteModalHtml = `
            <div id="deleteModal" class="fixed inset-0 z-[1100] hidden flex items-center justify-center p-4">
                <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl">
                    <div class="p-6">
                        <h3 id="deleteModalTitle" class="text-lg font-bold">Konfirmasi Hapus</h3>
                        <p id="deleteModalMsg" class="text-sm text-slate-600 mt-2">Apakah Anda yakin ingin menghapus item ini?</p>
                        <div class="mt-6 flex justify-end gap-3">
                            <button id="deleteCancelBtn" class="px-4 py-2 rounded-lg border">Batal</button>
                            <button id="deleteConfirmBtn" class="px-4 py-2 rounded-lg bg-red-600 text-white">Hapus</button>
                        </div>
                    </div>
                </div>
            </div>`;

        document.body.insertAdjacentHTML('beforeend', deleteModalHtml);
        const deleteModal = document.getElementById('deleteModal');
        const deleteModalMsg = document.getElementById('deleteModalMsg');
        const deleteCancelBtn = document.getElementById('deleteCancelBtn');
        const deleteConfirmBtn = document.getElementById('deleteConfirmBtn');
        let activeDeleteForm = null;

        document.querySelectorAll('.delete-btn').forEach((btn) => {
            btn.addEventListener('click', (e) => {
                activeDeleteForm = btn.closest('form.delete-form');
                const name = activeDeleteForm?.dataset.itemName || 'item ini';
                deleteModalMsg.textContent = `Yakin ingin menghapus "${name}"? Tindakan ini tidak bisa dibatalkan.`;
                deleteModal.classList.remove('hidden');
            });
        });

        deleteCancelBtn.addEventListener('click', () => {
            deleteModal.classList.add('hidden');
            activeDeleteForm = null;
        });

        deleteConfirmBtn.addEventListener('click', () => {
            if (activeDeleteForm) {
                activeDeleteForm.querySelector('button[type="submit"]')?.click();
                activeDeleteForm.submit();
            }
        });

        // Toggle show/hide password
        const togglePasswordVisibility = document.getElementById('togglePasswordVisibility');
        const passwordEyeIcon = document.getElementById('passwordEyeIcon');
        togglePasswordVisibility?.addEventListener('click', () => {
            const input = document.getElementById('password');
            if (input.type === 'password') {
                input.type = 'text';
                passwordEyeIcon.textContent = 'visibility_off';
            } else {
                input.type = 'password';
                passwordEyeIcon.textContent = 'visibility';
            }
        });
    </script>
</body>
</html>
