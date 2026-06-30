<?php
// superadmin/siswa.php
session_start();

if (empty($_SESSION["access_token"])) {
    header("Location: auth/login.php");
    exit();
}

require_once "includes/db.php";

try {
    $error_message = "";
    $success_message = "";

    $sekolahList = $pdo
        ->query(
            "SELECT id, nama_sekolah FROM public.sekolah ORDER BY nama_sekolah ASC",
        )
        ->fetchAll();

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $formType = $_POST["form_type"] ?? "";
        if ($formType === "add_siswa" || $formType === "update_siswa") {
            $recordId = trim($_POST["record_id"] ?? "");
            $namaSiswa = trim(
                filter_input(
                    INPUT_POST,
                    "nama_lengkap",
                    FILTER_SANITIZE_SPECIAL_CHARS,
                ),
            );
            $nis = trim(
                filter_input(
                    INPUT_POST,
                    "nis_nip",
                    FILTER_SANITIZE_SPECIAL_CHARS,
                ),
            );
            $gender = trim(
                filter_input(
                    INPUT_POST,
                    "gender",
                    FILTER_SANITIZE_SPECIAL_CHARS,
                ),
            );
            $sekolahId = filter_input(
                INPUT_POST,
                "sekolah_id",
                FILTER_VALIDATE_INT,
            );
            $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);
            $password = $_POST["password"] ?? "";

            if (
                !$namaSiswa ||
                !$nis ||
                !$email ||
                ($formType === "add_siswa" && !$password)
            ) {
                $error_message =
                    "Nama lengkap, NIS, email, dan password wajib diisi untuk siswa baru.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error_message = "Alamat email tidak valid.";
            } elseif ($formType === "add_siswa" && strlen($password) < 6) {
                $error_message = "Password minimal 6 karakter.";
            } else {
                if ($formType === "add_siswa") {
                    $signUpPayload = [
                        "email"         => $email,
                        "password"      => $password,
                        "email_confirm" => true,
                        "user_metadata" => [
                            "full_name"    => $namaSiswa,
                            "display_name" => $namaSiswa,
                            "role"         => "siswa",
                            "nis_nip"      => $nis,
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
                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $result = curl_exec($ch);
                    $curlError = curl_error($ch);
                    curl_close($ch);

                    if ($curlError) {
                        $error_message = "cURL error: " . $curlError;
                        error_log("[SISWA ADD] cURL error: " . $curlError);
                    } else {
                        $response = json_decode($result, true);
                        if (!empty($response["error"]) || !empty($response["error_code"]) || !empty($response["msg"])) {
                            $rawErr = $response["error_description"]
                                ?? $response["msg"]
                                ?? $response["message"]
                                ?? (is_string($response["error"]) ? $response["error"] : json_encode($response["error"]))
                                ?? "Error tidak diketahui dari Supabase.";
                            $error_message = "Gagal membuat akun: " . $rawErr;
                            error_log("[SISWA ADD] Supabase response (HTTP $httpCode): " . $result);
                        } else {
                            // Admin API mengembalikan user langsung di root, bukan nested di "user"
                            $userId = $response["id"] ?? ($response["user"]["id"] ?? null);
                            if ($userId) {
                                $stmtInsert = $pdo->prepare(
                                    "INSERT INTO public.users_info (id, nama_lengkap, role, nis_nip, sekolah_id, gender) VALUES (:id, :nama, 'siswa', :nis, :sekolah_id, :gender)",
                                );
                                $stmtInsert->execute([
                                    ":id"         => $userId, // pakai UUID dari Supabase Auth
                                    ":nama"       => $namaSiswa,
                                    ":nis"        => $nis,
                                    ":sekolah_id" => $sekolahId ?: null,
                                    ":gender"     => $gender ?: null,
                                ]);
                                $success_message = "Siswa baru berhasil ditambahkan.";
                            } else {
                                $error_message = "Gagal membuat akun: user ID tidak ditemukan. Response: " . $result;
                                error_log("[SISWA ADD] No user ID in response (HTTP $httpCode): " . $result);
                            }
                        }
                    }
                } else {
                    if (!$recordId) {
                        $error_message =
                            "Data siswa tidak ditemukan untuk diperbarui.";
                    } else {
                        $stmtUpdate = $pdo->prepare(
                            "UPDATE public.users_info SET nama_lengkap = :nama, nis_nip = :nis, sekolah_id = :sekolah_id, gender = :gender WHERE id = :id AND role ILIKE 'siswa'",
                        );
                        $stmtUpdate->execute([
                            ":id" => $recordId,
                            ":nama" => $namaSiswa,
                            ":nis" => $nis,
                            ":sekolah_id" => $sekolahId ?: null,
                            ":gender" => $gender ?: null,
                        ]);
                        $success_message = "Data siswa berhasil diperbarui.";
                    }
                }
            }
        } elseif (($formType ?? "") === "delete_siswa") {
            $recordId = trim($_POST["record_id"] ?? "");
            if ($recordId) {
                $stmtDelete = $pdo->prepare(
                    "DELETE FROM public.users_info WHERE id = :id AND role ILIKE 'siswa'",
                );
                $stmtDelete->execute([":id" => $recordId]);
                $success_message = "Data siswa berhasil dihapus.";
            } else {
                $error_message = "Data siswa tidak ditemukan untuk dihapus.";
            }
        }
    }

    // Pagination server-side
    $perPage = 10;
    $page = max(1, (int) ($_GET["page"] ?? 1));

    // Hitung total siswa dengan query COUNT terpisah
    $stmtCount = $pdo->query(
        "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'siswa'",
    );
    $totalSiswa = (int) $stmtCount->fetchColumn();

    $totalPages = (int) ceil($totalSiswa / $perPage);
    $page = min($page, max(1, $totalPages));
    $offset = ($page - 1) * $perPage;

    // Mengambil Data Siswa beserta Nama Sekolah asal (jika ada)
    $sql = "SELECT u.id, u.nama_lengkap, u.nis_nip, u.role, u.gender, u.sekolah_id, s.nama_sekolah
            FROM public.users_info u
            LEFT JOIN public.sekolah s ON u.sekolah_id = s.id
            WHERE u.role ILIKE 'siswa'
            ORDER BY u.nama_lengkap ASC
            LIMIT :limit OFFSET :offset";

    $stmtSiswa = $pdo->prepare($sql);
    $stmtSiswa->bindValue(":limit", $perPage, PDO::PARAM_INT);
    $stmtSiswa->bindValue(":offset", $offset, PDO::PARAM_INT);
    $stmtSiswa->execute();
    $dataSiswa = $stmtSiswa->fetchAll();

    // Statistik tambahan
    $totalSiswaLaki = (int) $pdo
        ->query(
            "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'siswa' AND gender ILIKE 'Laki-laki'",
        )
        ->fetchColumn();
    $totalSiswaPerem = (int) $pdo
        ->query(
            "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'siswa' AND gender ILIKE 'Perempuan'",
        )
        ->fetchColumn();
    $totalSekolahSiswa = (int) $pdo
        ->query(
            "SELECT COUNT(DISTINCT sekolah_id) FROM public.users_info WHERE role ILIKE 'siswa' AND sekolah_id IS NOT NULL",
        )
        ->fetchColumn();
    $siswaTanpaSekolah = (int) $pdo
        ->query(
            "SELECT COUNT(*) FROM public.users_info WHERE role ILIKE 'siswa' AND sekolah_id IS NULL",
        )
        ->fetchColumn();
} catch (PDOException $e) {
    die("Error mengambil data siswa: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html class="light" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Manajemen Data Siswa | EduAdmin Pro</title>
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
                "tertiary-fixed": "#ffdbcc", "secondary-fixed-dim": "#bec6e0", "primary-container": "#4f46e5",
                "error-container": "#ffdad6", "surface": "#fcf8ff", "on-surface-variant": "#464555",
                "surface-container-highest": "#e4e1ee", "on-primary": "#ffffff", "on-secondary-fixed-variant": "#3f465c",
                "on-error-container": "#93000a", "primary-fixed": "#e2dfff", "on-primary-fixed-variant": "#3323cc",
                "inverse-primary": "#c3c0ff", "on-tertiary": "#ffffff", "tertiary-container": "#a44100",
                "tertiary": "#7e3000", "on-primary-fixed": "#0f0069", "outline-variant": "#c7c4d8",
                "background": "#fcf8ff", "surface-tint": "#4d44e3", "inverse-surface": "#302f39",
                "surface-dim": "#dcd8e5", "outline": "#777587", "primary-fixed-dim": "#c3c0ff",
                "on-secondary-fixed": "#131b2e", "secondary-container": "#dae2fd", "primary": "#3525cd",
                "on-surface": "#1b1b24", "inverse-on-surface": "#f3effc", "secondary": "#565e74",
                "tertiary-fixed-dim": "#ffb695", "on-error": "#ffffff", "error": "#ba1a1a",
                "on-secondary-container": "#5c647a", "surface-container": "#f0ecf9", "on-secondary": "#ffffff",
                "on-primary-container": "#dad7ff", "on-background": "#1b1b24", "surface-container-lowest": "#ffffff",
                "secondary-fixed": "#dae2fd", "surface-container-low": "#f5f2ff", "surface-bright": "#fcf8ff",
                "surface-variant": "#e4e1ee", "on-tertiary-fixed-variant": "#7b2f00", "surface-container-high": "#eae6f4",
                "on-tertiary-fixed": "#351000", "on-tertiary-container": "#ffd2be"
            },
            borderRadius: { "DEFAULT": "0.25rem", "lg": "0.5rem", "xl": "0.75rem", "full": "9999px" },
            spacing: { "margin-mobile": "16px", "margin-desktop": "32px", "gutter": "24px", "sidebar-width": "280px", "unit": "4px", "container-max-width": "1440px" },
            fontFamily: {
                "body-lg": ["Plus Jakarta Sans"], "headline-lg": ["Plus Jakarta Sans"], "headline-md": ["Plus Jakarta Sans"],
                "label-md": ["Plus Jakarta Sans"], "title-lg": ["Plus Jakarta Sans"], "headline-lg-mobile": ["Plus Jakarta Sans"],
                "display-lg": ["Plus Jakarta Sans"], "body-md": ["Plus Jakarta Sans"], "label-sm": ["Plus Jakarta Sans"]
            }
          },
        },
      }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .sidebar-active { background-color: #4f46e5; color: #dad7ff; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    </style>
</head>
<body class="bg-surface text-on-surface antialiased custom-scrollbar">

    <!-- Memanggil Sidebar PHP -->
    <?php include "includes/sidebar.php"; ?>
    <?php include "includes/header.php"; ?>

    <!-- Main Content Canvas -->
    <main class="ml-sidebar-width pt-16 min-h-screen bg-slate-50">
        <div class="max-w-container-max-width mx-auto p-margin-desktop">

            <!-- Page Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
                <div>
                    <h2 class="text-headline-md font-headline-md text-on-surface">Manajemen Data Siswa</h2>
                    <p class="text-body-md text-on-surface-variant mt-1">Kelola profil siswa dan basis data akademik.</p>
                </div>
                <button id="openSiswaModal" class="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-indigo-600 to-indigo-700 text-on-primary rounded-lg font-label-md shadow-lg shadow-indigo-600/20 hover:scale-[1.02] active:scale-95 transition-all duration-200">
                    <span class="material-symbols-outlined">add</span>
                    Tambah Siswa Baru
                </button>
            </div>

            <?php if (!empty($error_message)): ?>
                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-700 mb-6 flex items-center gap-2 font-semibold">
                    <span class="material-symbols-outlined text-red-500 text-[18px]">error</span>
                    <?= htmlspecialchars($error_message) ?>
                </div>
            <?php endif; ?>
            <?php if (!empty($success_message)): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-700 mb-6 flex items-center gap-2 font-semibold">
                    <span class="material-symbols-outlined text-emerald-500 text-[18px]">check_circle</span>
                    <?= htmlspecialchars($success_message) ?>
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
                <div class="bg-white rounded-xl border border-outline-variant/50 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-primary text-[20px]">group</span>
                        </div>
                        <p class="text-xs font-bold text-on-surface-variant uppercase tracking-wide">Total Siswa</p>
                    </div>
                    <p class="text-3xl font-bold text-on-surface"><?= number_format(
                        $totalSiswa,
                    ) ?></p>
                    <p class="text-xs text-on-surface-variant mt-1">Terdaftar di sistem</p>
                </div>
                <div class="bg-white rounded-xl border border-outline-variant/50 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-blue-600 text-[20px]">man</span>
                        </div>
                        <p class="text-xs font-bold text-on-surface-variant uppercase tracking-wide">Laki-laki</p>
                    </div>
                    <p class="text-3xl font-bold text-on-surface"><?= number_format(
                        $totalSiswaLaki,
                    ) ?></p>
                    <p class="text-xs text-on-surface-variant mt-1"><?= $totalSiswa >
                    0
                        ? round(($totalSiswaLaki / $totalSiswa) * 100, 1)
                        : 0 ?>% dari total</p>
                </div>
                <div class="bg-white rounded-xl border border-outline-variant/50 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-pink-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-pink-500 text-[20px]">woman</span>
                        </div>
                        <p class="text-xs font-bold text-on-surface-variant uppercase tracking-wide">Perempuan</p>
                    </div>
                    <p class="text-3xl font-bold text-on-surface"><?= number_format(
                        $totalSiswaPerem,
                    ) ?></p>
                    <p class="text-xs text-on-surface-variant mt-1"><?= $totalSiswa >
                    0
                        ? round(($totalSiswaPerem / $totalSiswa) * 100, 1)
                        : 0 ?>% dari total</p>
                </div>
                <div class="bg-white rounded-xl border border-outline-variant/50 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 rounded-lg bg-amber-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-amber-600 text-[20px]">account_balance</span>
                        </div>
                        <p class="text-xs font-bold text-on-surface-variant uppercase tracking-wide">Sekolah Aktif</p>
                    </div>
                    <p class="text-3xl font-bold text-on-surface"><?= number_format(
                        $totalSekolahSiswa,
                    ) ?></p>
                    <p class="text-xs text-on-surface-variant mt-1"><?= number_format(
                        $siswaTanpaSekolah,
                    ) ?> belum ditugaskan</p>
                </div>
            </div>

            <div id="siswaModal" class="fixed inset-0 z-[1000] hidden flex items-center justify-center p-4">
                <div class="w-full max-w-3xl overflow-hidden rounded-3xl bg-white shadow-2xl mx-4">
                    <div class="flex items-center justify-between border-b border-slate-200 px-6 py-5">
                        <div>
                            <h3 id="siswaModalTitle" class="text-xl font-semibold text-slate-900">Tambah Siswa Baru</h3>
                            <p class="text-sm text-slate-500">Form input untuk menambahkan siswa baru ke sistem.</p>
                        </div>
                        <button type="button" id="closeSiswaModal" class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-700 hover:bg-slate-200">
                            <span class="material-symbols-outlined">close</span>
                        </button>
                    </div>
                    <div class="p-6">
                        <form method="POST" action="siswa.php" class="grid gap-4 md:grid-cols-2" id="siswaForm">
                            <input type="hidden" name="form_type" value="add_siswa" id="form_type">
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
                                <label class="text-sm font-semibold text-slate-700" for="nis_nip">NIS</label>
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
                                <input id="email" name="email" type="email" required class="w-full rounded-lg border border-slate-200 px-4 py-3 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none" placeholder="siswa@contoh.com">
                            </div>

                            <div class="space-y-2">
                                <label class="text-sm font-semibold text-slate-700" for="password">Password</label>
                                <div class="relative">
                                    <input id="password" name="password" type="password" required class="w-full rounded-lg border border-slate-200 px-4 py-3 pr-11 bg-white text-sm focus:border-primary focus:ring-primary/10 outline-none" placeholder="Minimal 6 karakter">
                                    <button type="button" id="toggleSiswaPasswordVisibility" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 transition-colors" tabindex="-1">
                                        <span class="material-symbols-outlined text-[20px]" id="siswaPasswordEyeIcon">visibility</span>
                                    </button>
                                </div>
                                <p id="siswaPasswordNote" class="text-xs text-slate-500">Masukkan password minimal 6 karakter. Kosongkan saat edit jika tidak ingin mengubah password.</p>
                            </div>

                            <div class="md:col-span-2 flex justify-end gap-3 mt-2">
                                <button type="button" id="cancelSiswaModal" class="inline-flex items-center gap-2 px-6 py-3 rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-50 transition">Batal</button>
                                <button type="submit" id="submitSiswaBtn" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-white rounded-lg font-semibold hover:bg-primary/90 transition">Simpan Siswa</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Table Section -->
            <div class="bg-surface-container-lowest rounded-xl border border-outline-variant/50 shadow-sm overflow-hidden">
                <div class="px-8 py-6 border-b border-outline-variant/30 flex items-center justify-between">
                    <div class="flex items-center gap-6">
                        <h3 class="text-lg font-bold text-slate-800">Daftar Siswa Aktif</h3>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">search</span>
                            <input id="siswaSearchInput" type="text" placeholder="Cari siswa..." class="pl-9 pr-4 py-2 text-sm border border-outline-variant rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-primary/50 transition-all w-56" />
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-surface-container-low/50">
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Profil & Nama Lengkap</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">NIS</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Peran</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Asal Sekolah</th>
                                <th class="px-8 py-5 text-label-sm text-on-surface-variant uppercase tracking-widest font-bold border-b border-outline-variant/30">Gender</th>
                                <th class="px-8 py-5 border-b border-outline-variant/30 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/20">
                            <?php if (empty($dataSiswa)): ?>
                                <tr>
                                    <td colspan="6" class="px-8 py-12 text-center text-slate-400 font-medium">Belum ada data siswa yang terdaftar.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dataSiswa as $siswa): ?>
                                <tr class="hover:bg-slate-50/80 transition-colors group">
                                    <td class="px-8 py-6">
                                        <div class="flex items-center gap-4">
                                            <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center flex-shrink-0 shadow-sm font-bold">
                                                <?= strtoupper(substr($siswa["nama_lengkap"], 0, 1)) ?>
                                            </div>
                                            <div>
                                                <p class="text-body-lg font-bold text-on-surface"><?= htmlspecialchars($siswa["nama_lengkap"]) ?></p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6 text-body-md text-on-surface-variant"><?= htmlspecialchars($siswa["nis_nip"]) ?></td>
                                    <td class="px-8 py-6">
                                        <span class="px-3 py-1 rounded-full text-label-sm bg-tertiary-fixed/30 text-tertiary-container font-semibold uppercase">
                                            <?= htmlspecialchars($siswa["role"]) ?>
                                        </span>
                                    </td>
                                    <td class="px-8 py-6 text-body-md text-on-surface-variant font-medium">
                                        <?= htmlspecialchars($siswa["nama_sekolah"] ?? "Belum Diatur") ?>
                                    </td>
                                    <td class="px-8 py-6 text-body-md text-on-surface-variant">
                                        <?= htmlspecialchars($siswa["gender"] ?? "-") ?>
                                    </td>
                                    <td class="px-8 py-6 text-right flex justify-end gap-2">
                                        <button type="button" class="edit-siswa-btn p-2 hover:bg-slate-200 text-blue-600 rounded-lg transition-all" title="Edit Data"
                                            data-id="<?= htmlspecialchars(
                                                $siswa["id"],
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-nama="<?= htmlspecialchars(
                                                $siswa["nama_lengkap"],
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-nis="<?= htmlspecialchars(
                                                $siswa["nis_nip"],
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-gender="<?= htmlspecialchars(
                                                $siswa["gender"] ?? "",
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-sekolah="<?= htmlspecialchars(
                                                $siswa["sekolah_id"] ?? "",
                                                ENT_QUOTES,
                                            ) ?>"
                                            data-email="<?= htmlspecialchars(
                                                $siswa["email"] ?? "",
                                                ENT_QUOTES,
                                            ) ?>"
                                        >
                                            <span class="material-symbols-outlined text-sm">edit</span>
                                        </button>
                                        <form method="POST" action="siswa.php" class="inline delete-form" data-item-name="<?= htmlspecialchars(
                                            $siswa["nama_lengkap"],
                                            ENT_QUOTES,
                                        ) ?>">
                                            <input type="hidden" name="form_type" value="delete_siswa">
                                            <input type="hidden" name="record_id" value="<?= htmlspecialchars(
                                                $siswa["id"],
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

                <!-- Pagination Bar -->
                <div class="px-8 py-4 bg-slate-50 border-t border-outline-variant/30 flex items-center justify-between">
                    <?php
                    $rangeStart = $totalSiswa === 0 ? 0 : $offset + 1;
                    $rangeEnd = min($offset + $perPage, $totalSiswa);
                    ?>
                    <p class="text-sm text-slate-500">Menampilkan <span class="font-semibold text-slate-800"><?= $rangeStart ?>–<?= $rangeEnd ?></span> dari <span class="font-semibold text-slate-800"><?= $totalSiswa ?></span> siswa</p>
                    <div class="flex items-center gap-1">
                        <?php
                        $prevDisabled = $page <= 1 ? 'opacity-40 pointer-events-none' : '';
                        echo '<a href="siswa.php?page=' . ($page - 1) . '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 transition-colors ' . $prevDisabled . '" aria-label="Sebelumnya">';
                        echo '<span class="material-symbols-outlined text-[18px]">chevron_left</span>';
                        echo '</a>';

                        if ($totalPages <= 7) {
                            for ($i = 1; $i <= $totalPages; $i++) {
                                if ($i === $page) {
                                    echo '<span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-primary text-white text-sm font-semibold">' . $i . '</span>';
                                } else {
                                    echo '<a href="siswa.php?page=' . $i . '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm transition-colors">' . $i . '</a>';
                                }
                            }
                        } else {
                            $pages = [];
                            for ($i = 1; $i <= $totalPages; $i++) {
                                if ($i === 1 || $i === $totalPages || ($i >= $page - 2 && $i <= $page + 2)) {
                                    $pages[] = $i;
                                }
                            }
                            $prev2 = null;
                            foreach ($pages as $p2) {
                                if ($prev2 !== null && $p2 - $prev2 > 1) {
                                    echo '<span class="inline-flex items-center justify-center w-9 h-9 text-slate-400">…</span>';
                                }
                                if ($p2 === $page) {
                                    echo '<span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-primary text-white text-sm font-semibold">' . $p2 . '</span>';
                                } else {
                                    echo '<a href="siswa.php?page=' . $p2 . '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-sm transition-colors">' . $p2 . '</a>';
                                }
                                $prev2 = $p2;
                            }
                        }

                        $nextDisabled = $page >= $totalPages ? 'opacity-40 pointer-events-none' : '';
                        echo '<a href="siswa.php?page=' . ($page + 1) . '" class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 transition-colors ' . $nextDisabled . '" aria-label="Berikutnya">';
                        echo '<span class="material-symbols-outlined text-[18px]">chevron_right</span>';
                        echo '</a>';
                        ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const siswaSearchInput = document.getElementById('siswaSearchInput');
        const siswaTableBody = document.querySelector('table tbody');

        siswaSearchInput?.addEventListener('input', () => {
            const keyword = siswaSearchInput.value.toLowerCase().trim();
            const rows = siswaTableBody.querySelectorAll('tr');
            let found = 0;

            rows.forEach(row => {
                if (row.querySelector('td[colspan]')) return;
                const text = row.textContent.toLowerCase();
                const match = text.includes(keyword);
                row.style.display = match ? '' : 'none';
                if (match) found++;
            });

            let emptyRow = siswaTableBody.querySelector('.search-empty-row');
            if (found === 0 && keyword !== '') {
                if (!emptyRow) {
                    emptyRow = document.createElement('tr');
                    emptyRow.className = 'search-empty-row';
                    emptyRow.innerHTML = `<td colspan="6" class="px-8 py-12 text-center text-slate-400">Tidak ada siswa yang cocok dengan pencarian "<span class="font-semibold text-slate-600"></span>".</td>`;
                    siswaTableBody.appendChild(emptyRow);
                }
                emptyRow.querySelector('span').textContent = siswaSearchInput.value;
                emptyRow.style.display = '';
            } else if (emptyRow) {
                emptyRow.style.display = 'none';
            }
        });

        const openSiswaModal = document.getElementById('openSiswaModal');
        const closeSiswaModal = document.getElementById('closeSiswaModal');
        const cancelSiswaModal = document.getElementById('cancelSiswaModal');
        const siswaModal = document.getElementById('siswaModal');

        const toggleSiswaModal = (show) => {
            siswaModal.classList.toggle('hidden', !show);
        };

        openSiswaModal?.addEventListener('click', () => {
            document.getElementById('siswaForm').reset();
            document.getElementById('form_type').value = 'add_siswa';
            document.getElementById('record_id').value = '';
            document.getElementById('siswaModalTitle').textContent = 'Tambah Siswa Baru';
            document.getElementById('submitSiswaBtn').textContent = 'Simpan Siswa';
            document.getElementById('password').placeholder = '••••••••';
            document.getElementById('password').required = true;
            toggleSiswaModal(true);
        });

        const editSiswaButtons = document.querySelectorAll('.edit-siswa-btn');
        editSiswaButtons.forEach((button) => {
            button.addEventListener('click', () => {
                const id = button.dataset.id;
                const nama = button.dataset.nama;
                const nis = button.dataset.nis;
                const gender = button.dataset.gender;
                const sekolah = button.dataset.sekolah;
                const email = button.dataset.email;

                document.getElementById('form_type').value = 'update_siswa';
                document.getElementById('record_id').value = id;
                document.getElementById('nama_lengkap').value = nama;
                document.getElementById('nis_nip').value = nis;
                document.getElementById('gender').value = gender;
                document.getElementById('sekolah_id').value = sekolah;
                document.getElementById('email').value = email;
                document.getElementById('password').value = '';
                document.getElementById('password').required = false;
                document.getElementById('siswaModalTitle').textContent = 'Edit Siswa';
                document.getElementById('submitSiswaBtn').textContent = 'Perbarui Siswa';
                toggleSiswaModal(true);
            });
        });

        closeSiswaModal?.addEventListener('click', () => {
            resetPasswordVisibility();
            toggleSiswaModal(false);
        });
        cancelSiswaModal?.addEventListener('click', () => {
            resetPasswordVisibility();
            toggleSiswaModal(false);
        });

        window.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && siswaModal && !siswaModal.classList.contains('hidden')) {
                resetPasswordVisibility();
                toggleSiswaModal(false);
            }
        });

        // Toggle show/hide password
        const toggleSiswaPasswordVisibility = document.getElementById('toggleSiswaPasswordVisibility');
        const siswaPasswordEyeIcon = document.getElementById('siswaPasswordEyeIcon');

        function resetPasswordVisibility() {
            const input = document.getElementById('password');
            if (input) {
                input.type = 'password';
                siswaPasswordEyeIcon.textContent = 'visibility';
            }
        }

        toggleSiswaPasswordVisibility?.addEventListener('click', () => {
            const input = document.getElementById('password');
            if (input.type === 'password') {
                input.type = 'text';
                siswaPasswordEyeIcon.textContent = 'visibility_off';
            } else {
                input.type = 'password';
                siswaPasswordEyeIcon.textContent = 'visibility';
            }
        });
    </script>
    <script>
        // Delete confirmation modal (shared)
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
                activeDeleteForm.submit();
            }
        });
    </script>
</body>
</html>
