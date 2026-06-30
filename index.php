<?php
// superadmin/index.php
session_start();

if (empty($_SESSION["access_token"])) {
    header("Location: auth/login.php");
    exit();
}

require_once "includes/db.php";

$today = date("Y-m-d");
$selectedSekolahId =
    filter_input(INPUT_GET, "sekolah_id", FILTER_VALIDATE_INT) ?: null;
$userRole = strtolower($_SESSION["user_role"] ?? "superadmin");
$sessionSekolahId =
    filter_var($_SESSION["sekolah_id"] ?? null, FILTER_VALIDATE_INT) ?: null;
$isSuperadmin = in_array($userRole, ["superadmin", "super admin"], true);

if (!$isSuperadmin && !$sessionSekolahId && !empty($_SESSION["user_id"])) {
    $stmtProfile = $pdo->prepare(
        "SELECT sekolah_id FROM public.users_info WHERE id = :id LIMIT 1",
    );
    $stmtProfile->execute([":id" => $_SESSION["user_id"]]);
    $sessionSekolahId =
        filter_var($stmtProfile->fetchColumn(), FILTER_VALIDATE_INT) ?: null;
    $_SESSION["sekolah_id"] = $sessionSekolahId;
}

if (!$isSuperadmin) {
    $selectedSekolahId = $sessionSekolahId;
}

try {
    // Daftar sekolah untuk dropdown
    if ($isSuperadmin) {
        $daftarSekolah = $pdo
            ->query(
                "SELECT id, nama_sekolah FROM public.sekolah ORDER BY nama_sekolah ASC",
            )
            ->fetchAll();
    } elseif ($sessionSekolahId) {
        $stmtSekolah = $pdo->prepare(
            "SELECT id, nama_sekolah FROM public.sekolah WHERE id = :id",
        );
        $stmtSekolah->execute([":id" => $sessionSekolahId]);
        $daftarSekolah = $stmtSekolah->fetchAll();
    } else {
        $daftarSekolah = [];
    }

    $namaSekolahFilter = "Semua Sekolah";
    foreach ($daftarSekolah as $sk) {
        if ($sk["id"] == $selectedSekolahId) {
            $namaSekolahFilter = $sk["nama_sekolah"];
            break;
        }
    }

    // ── WHERE helpers ──────────────────────────────────────────────────────
    $whereU = $selectedSekolahId ? "AND u.sekolah_id = :sid" : "";
    $whereUI = $selectedSekolahId ? "AND ui.sekolah_id = :sid" : "";
    $p = $selectedSekolahId ? [":sid" => $selectedSekolahId] : [];

    // ── 1. Kartu Statistik Utama ───────────────────────────────────────────
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM public.users_info u WHERE u.role ILIKE 'siswa' $whereU",
    );
    $st->execute($p);
    $totalSiswa = (int) $st->fetchColumn();

    $gt = $pdo->prepare(
        "SELECT COUNT(*) FROM public.users_info u WHERE u.role ILIKE 'guru' $whereU",
    );
    $gt->execute($p);
    $totalGuru = (int) $gt->fetchColumn();

    $sekolahCount = (int) $pdo
        ->query("SELECT COUNT(*) FROM public.sekolah")
        ->fetchColumn();

    // Hadir hari ini
    $hd = $pdo->prepare(
        "SELECT COUNT(DISTINCT a.user_id) FROM public.absensi a
         JOIN public.users_info ui ON a.user_id = ui.id
         WHERE a.tanggal::date = :today $whereUI",
    );
    $hd->execute(array_merge([":today" => $today], $p));
    $hadirHariIni = (int) $hd->fetchColumn();

    $totalPengguna = $totalSiswa + $totalGuru;
    $pctHadir =
        $totalPengguna > 0
            ? round(($hadirHariIni / $totalPengguna) * 100, 1)
            : 0;

    // ── 2. Tren kehadiran 7 hari ───────────────────────────────────────────
    $trendLabels = $trendData = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date("Y-m-d", strtotime("-{$i} days"));
        $trendLabels[] = date("d/m", strtotime($d));
        $td = $pdo->prepare(
            "SELECT COUNT(DISTINCT a.user_id) FROM public.absensi a
             JOIN public.users_info ui ON a.user_id = ui.id
             WHERE a.tanggal::date = :d $whereUI",
        );
        $td->execute(array_merge([":d" => $d], $p));
        $trendData[] = (int) $td->fetchColumn();
    }

    // ── 3. Perbandingan per sekolah (hanya mode semua sekolah) ────────────
    $perSekolah = [];
    $totalSekolahRows = 0;
    $pageSekolah = 1;
    $totalPagesSekolah = 1;
    $perPageSekolah = 10;
    if (!$selectedSekolahId) {
        $totalSekolahRows = (int) $pdo
            ->query("SELECT COUNT(*) FROM public.sekolah")
            ->fetchColumn();
        $totalPagesSekolah = (int) ceil($totalSekolahRows / $perPageSekolah);
        $pageSekolah = min(
            max(1, (int) ($_GET["page_sekolah"] ?? 1)),
            max(1, $totalPagesSekolah),
        );
        $offsetSekolah = ($pageSekolah - 1) * $perPageSekolah;

        $stmtPerSekolah = $pdo->prepare(
            "SELECT s.id, s.nama_sekolah,
                    COUNT(DISTINCT CASE WHEN ui.role ILIKE 'siswa' THEN ui.id END) AS total_siswa,
                    COUNT(DISTINCT CASE WHEN ui.role ILIKE 'guru'  THEN ui.id END) AS total_guru,
                    COUNT(DISTINCT CASE WHEN a.tanggal::date = '$today'::date THEN a.user_id END) AS hadir_hari_ini
             FROM public.sekolah s
             LEFT JOIN public.users_info ui ON ui.sekolah_id = s.id
             LEFT JOIN public.absensi a ON a.user_id = ui.id
             GROUP BY s.id, s.nama_sekolah
             ORDER BY hadir_hari_ini DESC
             LIMIT :limit OFFSET :offset",
        );
        $stmtPerSekolah->bindValue(":limit", $perPageSekolah, PDO::PARAM_INT);
        $stmtPerSekolah->bindValue(":offset", $offsetSekolah, PDO::PARAM_INT);
        $stmtPerSekolah->execute();
        $perSekolah = $stmtPerSekolah->fetchAll();
    }

    // ── 4. Log absensi terbaru ─────────────────────────────────────────────
    $logStmt = $pdo->prepare(
        "SELECT a.jam, a.tanggal, a.foto_url, ui.nama_lengkap, ui.role, s.nama_sekolah
         FROM public.absensi a
         JOIN public.users_info ui ON a.user_id = ui.id
         LEFT JOIN public.sekolah s ON ui.sekolah_id = s.id
         WHERE 1=1 $whereUI
         ORDER BY a.tanggal::date DESC, a.jam DESC
         LIMIT 8",
    );
    $logStmt->execute($p);
    $recentLogs = $logStmt->fetchAll();

    // ── 5. Kehadiran per kelas hari ini (mode sekolah dipilih) ────────────
    $kelasHariIni = [];
    if ($selectedSekolahId) {
        $ks = $pdo->prepare(
            "SELECT k.nama_kelas,
                    COUNT(DISTINCT ui.id) AS total_hadir
             FROM public.kelas k
             LEFT JOIN public.absensi a ON a.kelas_id = k.id AND a.tanggal::date = :today::date
             LEFT JOIN public.users_info ui ON a.user_id = ui.id AND ui.sekolah_id = :sid
             WHERE k.sekolah_id = :sid
             GROUP BY k.id, k.nama_kelas
             ORDER BY total_hadir DESC
             LIMIT 8",
        );
        $ks->execute([":today" => $today, ":sid" => $selectedSekolahId]);
        $kelasHariIni = $ks->fetchAll();
    }

    // ── 6. Distribusi gender siswa ─────────────────────────────────────────
    $genderStmt = $pdo->prepare(
        "SELECT gender, COUNT(*) as total FROM public.users_info u
         WHERE u.role ILIKE 'siswa' $whereU
         GROUP BY gender",
    );
    $genderStmt->execute($p);
    $genderRows = $genderStmt->fetchAll();
    $genderLaki = $genderPerem = $genderLain = 0;
    foreach ($genderRows as $g) {
        $val = strtolower($g["gender"] ?? "");
        if (str_contains($val, "laki")) {
            $genderLaki += (int) $g["total"];
        } elseif (str_contains($val, "perem")) {
            $genderPerem += (int) $g["total"];
        } else {
            $genderLain += (int) $g["total"];
        }
    }
} catch (PDOException $e) {
    die("Error dashboard: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html class="light" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Dashboard | SAPA Superadmin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: { extend: {
                colors: {
                    "surface-bright": "#fcf8ff", "surface-container-highest": "#e4e1ee", "outline-variant": "#c7c4d8",
                    "error": "#ba1a1a", "surface-container": "#f0ecf9", "primary": "#3525cd",
                    "on-background": "#1b1b24", "on-surface-variant": "#464555",
                    "on-primary": "#ffffff", "surface-container-lowest": "#ffffff", "surface-container-low": "#f5f2ff",
                    "background": "#fcf8ff", "primary-container": "#4f46e5",
                    "on-surface": "#1b1b24", "surface": "#fcf8ff",
                },
                spacing: { "sidebar-width": "280px", "margin-desktop": "32px", "container-max-width": "1440px" }
            }}
        }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900">

    <?php include "includes/sidebar.php"; ?>
    <?php include "includes/header.php"; ?>

    <main class="ml-[280px] pt-16 min-h-screen">
        <div class="max-w-[1400px] mx-auto p-8 space-y-8">

            <!-- ── Page Header & Filter ──────────────────────────────── -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-bold text-slate-900">Dashboard</h2>
                    <p class="text-sm text-slate-500 mt-1">
                        Menampilkan data untuk:
                        <span class="font-bold text-primary"><?= htmlspecialchars(
                            $namaSekolahFilter,
                        ) ?></span>
                        &mdash; <?= date("d F Y") ?>
                    </p>
                </div>
                <form method="GET" action="index.php" class="flex items-center gap-3">
                    <div class="relative">
                        <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">account_balance</span>
                        <select name="sekolah_id" onchange="this.form.submit()"
                            class="pl-9 pr-8 py-2.5 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-primary/30 appearance-none cursor-pointer font-medium text-slate-700 shadow-sm">
                            <option value="">Semua Sekolah</option>
                            <?php foreach ($daftarSekolah as $sk): ?>
                                <option value="<?= $sk[
                                    "id"
                                ] ?>" <?= $selectedSekolahId == $sk["id"]
    ? "selected"
    : "" ?>>
                                    <?= htmlspecialchars($sk["nama_sekolah"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>

            <!-- ── Kartu Statistik Utama ─────────────────────────────── -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-5">
                <!-- Total Siswa -->
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-primary text-[22px]">group</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Total Siswa</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $totalSiswa,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1"><?= $selectedSekolahId
                        ? "Di sekolah ini"
                        : "Di semua sekolah" ?></p>
                </div>
                <!-- Total Guru -->
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-indigo-600 text-[22px]">school</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Total Guru</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $totalGuru,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1"><?= $selectedSekolahId
                        ? "Di sekolah ini"
                        : "Di semua sekolah" ?></p>
                </div>
                <!-- Hadir Hari Ini -->
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-emerald-600 text-[22px]">how_to_reg</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Hadir Hari Ini</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $hadirHariIni,
                    ) ?></p>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="flex-1 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-1.5 bg-emerald-400 rounded-full" style="width:<?= min(
                                $pctHadir,
                                100,
                            ) ?>%"></div>
                        </div>
                        <span class="text-xs font-bold text-emerald-600"><?= $pctHadir ?>%</span>
                    </div>
                </div>
                <!-- Total Sekolah / Gender -->
                <?php if (!$selectedSekolahId): ?>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-amber-600 text-[22px]">account_balance</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Mitra Sekolah</p>
                    </div>
                    <p class="text-3xl font-bold text-slate-900"><?= number_format(
                        $sekolahCount,
                    ) ?></p>
                    <p class="text-xs text-slate-400 mt-1">Sekolah terdaftar</p>
                </div>
                <?php else: ?>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-violet-50 flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-violet-600 text-[22px]">diversity_3</span>
                        </div>
                        <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Gender Siswa</p>
                    </div>
                    <div class="flex items-end gap-4">
                        <div>
                            <p class="text-xl font-bold text-blue-600"><?= number_format(
                                $genderLaki,
                            ) ?></p>
                            <p class="text-xs text-slate-400">Laki-laki</p>
                        </div>
                        <div class="w-px h-8 bg-slate-200"></div>
                        <div>
                            <p class="text-xl font-bold text-pink-500"><?= number_format(
                                $genderPerem,
                            ) ?></p>
                            <p class="text-xs text-slate-400">Perempuan</p>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- ── Tren Kehadiran 7 Hari + Log Terbaru ───────────────── -->
            <div class="grid grid-cols-12 gap-6">

                <!-- Tren Chart -->
                <div class="col-span-12 lg:col-span-8 bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex flex-col" style="height:260px">
                    <div class="flex items-center justify-between mb-4 flex-shrink-0">
                        <h3 class="font-bold text-slate-900 flex items-center gap-2">
                            <span class="w-1 h-4 bg-primary rounded-full inline-block"></span>
                            Tren Kehadiran 7 Hari Terakhir
                        </h3>
                        <a href="laporan.php<?= $selectedSekolahId
                            ? "?sekolah_id=" . $selectedSekolahId
                            : "" ?>"
                           class="text-xs font-bold text-primary hover:underline flex items-center gap-1">
                            Lihat laporan lengkap
                            <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
                        </a>
                    </div>
                    <div class="relative flex-1 min-h-0">
                        <canvas id="trendChart"></canvas>
                    </div>
                </div>

                <!-- Log Terbaru -->
                <div class="col-span-12 lg:col-span-4 bg-white rounded-xl border border-slate-200 shadow-sm flex flex-col" style="height:260px">
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                        <h3 class="font-bold text-slate-900">Log Absensi Terbaru</h3>
                        <span class="text-xs text-slate-400"><?= date(
                            "d M",
                        ) ?></span>
                    </div>
                    <div class="flex-1 overflow-y-auto no-scrollbar divide-y divide-slate-100">
                        <?php if (empty($recentLogs)): ?>
                            <p class="text-sm text-slate-400 text-center py-8">Belum ada log hari ini.</p>
                        <?php else: ?>
                            <?php foreach ($recentLogs as $log): ?>
                            <div class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50 transition-colors">
                                <div class="w-9 h-9 rounded-full bg-slate-200 flex items-center justify-center text-slate-600 font-bold text-sm flex-shrink-0 overflow-hidden">
                                    <?php if ($log["foto_url"]): ?>
                                        <img src="<?= htmlspecialchars(
                                            $log["foto_url"],
                                        ) ?>" alt="" class="w-full h-full object-cover">
                                    <?php else: ?>
                                        <?= strtoupper(
                                            substr($log["nama_lengkap"], 0, 1),
                                        ) ?>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold text-slate-900 truncate"><?= htmlspecialchars(
                                        $log["nama_lengkap"],
                                    ) ?></p>
                                    <p class="text-xs text-slate-400 truncate">
                                        <?= htmlspecialchars($log["jam"]) ?>
                                        <?php if (
                                            !$selectedSekolahId &&
                                            $log["nama_sekolah"]
                                        ): ?>
                                            &middot; <?= htmlspecialchars(
                                                $log["nama_sekolah"],
                                            ) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <span class="text-xs font-bold px-2 py-0.5 rounded-full <?= strtolower(
                                    $log["role"],
                                ) === "siswa"
                                    ? "bg-blue-50 text-blue-600"
                                    : "bg-indigo-50 text-indigo-600" ?>">
                                    <?= htmlspecialchars($log["role"]) ?>
                                </span>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ── Perbandingan Sekolah (mode: semua) ────────────────── -->
            <?php if (!$selectedSekolahId && !empty($perSekolah)): ?>
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[20px]">leaderboard</span>
                        <h3 class="font-bold text-slate-900">Rangkuman Per Sekolah — Hari Ini</h3>
                    </div>
                    <a href="laporan.php" class="text-xs font-bold text-primary hover:underline">Lihat laporan &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-slate-50 border-b border-slate-100">
                            <tr>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Sekolah</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Siswa</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Guru</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Hadir Hari Ini</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Kehadiran</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($perSekolah as $row):

                                $totalRow =
                                    (int) $row["total_siswa"] +
                                    (int) $row["total_guru"];
                                $pctRow =
                                    $totalRow > 0
                                        ? round(
                                            ((int) $row["hadir_hari_ini"] /
                                                $totalRow) *
                                                100,
                                        )
                                        : 0;
                                $barColor =
                                    $pctRow >= 75
                                        ? "bg-emerald-400"
                                        : ($pctRow >= 40
                                            ? "bg-amber-400"
                                            : "bg-red-400");
                                ?>
                            <tr class="hover:bg-slate-50 transition-colors">
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-lg bg-primary/10 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                                            <?= strtoupper(
                                                substr(
                                                    $row["nama_sekolah"],
                                                    0,
                                                    1,
                                                ),
                                            ) ?>
                                        </div>
                                        <span class="text-sm font-semibold text-slate-900"><?= htmlspecialchars(
                                            $row["nama_sekolah"],
                                        ) ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-600 text-right"><?= number_format(
                                    $row["total_siswa"],
                                ) ?></td>
                                <td class="px-6 py-4 text-sm text-slate-600 text-right"><?= number_format(
                                    $row["total_guru"],
                                ) ?></td>
                                <td class="px-6 py-4 text-sm font-bold text-slate-900 text-right"><?= number_format(
                                    $row["hadir_hari_ini"],
                                ) ?></td>
                                <td class="px-6 py-4 w-40">
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                            <div class="h-2 rounded-full <?= $barColor ?>" style="width:<?= $pctRow ?>%"></div>
                                        </div>
                                        <span class="text-xs font-bold text-slate-500 w-8 text-right"><?= $pctRow ?>%</span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <a href="index.php?sekolah_id=<?= $row[
                                        "id"
                                    ] ?>"
                                       class="text-xs font-bold text-primary hover:underline">Detail &rarr;</a>
                                </td>
                            </tr>
                            <?php
                            endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php
                $firstSekolahRow =
                    $totalSekolahRows === 0
                        ? 0
                        : ($pageSekolah - 1) * $perPageSekolah + 1;
                $lastSekolahRow = min(
                    $pageSekolah * $perPageSekolah,
                    $totalSekolahRows,
                );
                ?>
                <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
                    <p class="text-sm text-slate-500">
                        Menampilkan <span class="font-bold text-slate-700"><?= $firstSekolahRow ?>-<?= $lastSekolahRow ?></span>
                        dari <span class="font-bold text-slate-700"><?= number_format(
                            $totalSekolahRows,
                        ) ?></span> sekolah
                    </p>
                    <nav class="flex items-center gap-1">
                        <?php
                        $btnBase =
                            "w-9 h-9 flex items-center justify-center rounded-lg text-sm font-bold border border-slate-200 text-slate-600 hover:bg-slate-100";
                        $btnDisabled =
                            $btnBase . " opacity-40 pointer-events-none";
                        $btnActive =
                            "w-9 h-9 flex items-center justify-center rounded-lg text-sm font-bold bg-primary text-white";
                        $baseQuery = $_GET;
                        unset($baseQuery["page_sekolah"]);

                        if ($pageSekolah <= 1) {
                            echo '<span class="' .
                                $btnDisabled .
                                '">&#8249;</span>';
                        } else {
                            $baseQuery["page_sekolah"] = $pageSekolah - 1;
                            echo '<a href="index.php?' .
                                htmlspecialchars(http_build_query($baseQuery)) .
                                '" class="' .
                                $btnBase .
                                '">&#8249;</a>';
                        }

                        $rangeSekolah = [];
                        for ($i = 1; $i <= $totalPagesSekolah; $i++) {
                            if (
                                $i === 1 ||
                                $i === $totalPagesSekolah ||
                                ($i >= $pageSekolah - 2 &&
                                    $i <= $pageSekolah + 2)
                            ) {
                                $rangeSekolah[] = $i;
                            }
                        }
                        $prevSekolah = null;
                        foreach ($rangeSekolah as $i) {
                            if (
                                $prevSekolah !== null &&
                                $i - $prevSekolah > 1
                            ) {
                                echo '<span class="w-9 h-9 flex items-center justify-center text-sm text-slate-400">...</span>';
                            }
                            if ($i === $pageSekolah) {
                                echo '<span class="' .
                                    $btnActive .
                                    '">' .
                                    $i .
                                    "</span>";
                            } else {
                                $baseQuery["page_sekolah"] = $i;
                                echo '<a href="index.php?' .
                                    htmlspecialchars(http_build_query($baseQuery)) .
                                    '" class="' .
                                    $btnBase .
                                    '">' .
                                    $i .
                                    "</a>";
                            }
                            $prevSekolah = $i;
                        }

                        if ($pageSekolah >= $totalPagesSekolah) {
                            echo '<span class="' .
                                $btnDisabled .
                                '">&#8250;</span>';
                        } else {
                            $baseQuery["page_sekolah"] = $pageSekolah + 1;
                            echo '<a href="index.php?' .
                                htmlspecialchars(http_build_query($baseQuery)) .
                                '" class="' .
                                $btnBase .
                                '">&#8250;</a>';
                        }
                        ?>
                    </nav>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── Kehadiran Per Kelas (mode: sekolah dipilih) ────────── -->
            <?php if ($selectedSekolahId && !empty($kelasHariIni)): ?>
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-indigo-600 text-[20px]">class</span>
                        <h3 class="font-bold text-slate-900">Kehadiran Per Kelas — Hari Ini</h3>
                    </div>
                    <a href="laporan.php?sekolah_id=<?= $selectedSekolahId ?>" class="text-xs font-bold text-primary hover:underline">Lihat laporan &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-slate-50 border-b border-slate-100">
                            <tr>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Kelas</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Hadir</th>
                                <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Grafik</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php
                            $maxHadir = max(
                                array_column($kelasHariIni, "total_hadir") ?: [
                                    1,
                                ],
                            );
                            foreach ($kelasHariIni as $kl):
                                $pctKl =
                                    $maxHadir > 0
                                        ? round(
                                            ((int) $kl["total_hadir"] /
                                                $maxHadir) *
                                                100,
                                        )
                                        : 0; ?>
                            <tr class="hover:bg-slate-50 transition-colors">
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-7 h-7 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600 font-bold text-xs flex-shrink-0">
                                            <?= strtoupper(
                                                substr($kl["nama_kelas"], 0, 2),
                                            ) ?>
                                        </div>
                                        <span class="text-sm font-semibold text-slate-800"><?= htmlspecialchars(
                                            $kl["nama_kelas"],
                                        ) ?></span>
                                    </div>
                                </td>
                                <td class="px-6 py-3 text-sm font-bold text-slate-900 text-right"><?= number_format(
                                    $kl["total_hadir"],
                                ) ?></td>
                                <td class="px-6 py-3 w-48">
                                    <div class="h-2 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-2 bg-indigo-400 rounded-full transition-all" style="width:<?= $pctKl ?>%"></div>
                                    </div>
                                </td>
                            </tr>
                            <?php
                            endforeach;
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── Distribusi Gender (mode: sekolah dipilih) ──────────── -->
            <?php if ($selectedSekolahId): ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-center gap-4">
                    <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-blue-600 text-[22px]">man</span>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-slate-900"><?= number_format(
                            $genderLaki,
                        ) ?></p>
                        <p class="text-xs text-slate-500 mt-0.5">Siswa Laki-laki</p>
                    </div>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-center gap-4">
                    <div class="w-10 h-10 rounded-xl bg-pink-50 flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-pink-500 text-[22px]">woman</span>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-slate-900"><?= number_format(
                            $genderPerem,
                        ) ?></p>
                        <p class="text-xs text-slate-500 mt-0.5">Siswa Perempuan</p>
                    </div>
                </div>
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm flex items-center gap-4">
                    <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-slate-500 text-[22px]">person</span>
                    </div>
                    <div>
                        <p class="text-2xl font-bold text-slate-900"><?= number_format(
                            $totalGuru,
                        ) ?></p>
                        <p class="text-xs text-slate-500 mt-0.5">Guru Terdaftar</p>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </main>

    <script>
        Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
        Chart.defaults.color = '#94a3b8';

        const canvas = document.getElementById('trendChart');
        const ctx    = canvas.getContext('2d');

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($trendLabels) ?>,
                datasets: [{
                    label: 'Hadir',
                    data: <?= json_encode($trendData) ?>,
                    backgroundColor: (context) => {
                        const chart = context.chart;
                        const { ctx: c, chartArea } = chart;
                        if (!chartArea) return '#4f46e5';
                        const grad = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                        grad.addColorStop(0, 'rgba(79,70,229,0.9)');
                        grad.addColorStop(1, 'rgba(99,102,241,0.4)');
                        return grad;
                    },
                    borderRadius: 8,
                    borderSkipped: false,
                    barPercentage: 0.55,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 },
                        grid: { color: '#f1f5f9', borderDash: [4, 4] }
                    },
                    x: { grid: { display: false } }
                }
            }
        });
    </script>
</body>
</html>
