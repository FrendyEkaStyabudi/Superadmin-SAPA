<?php
// superadmin/laporan.php
session_start();

if (empty($_SESSION["access_token"])) {
    header("Location: auth/login.php");
    exit();
}

require_once "includes/db.php";

// ── Filter dari GET ───────────────────────────────────────────────────────
$selectedSekolahId =
    filter_input(INPUT_GET, "sekolah_id", FILTER_VALIDATE_INT) ?: null;
$selectedKelasId =
    filter_input(INPUT_GET, "kelas_id", FILTER_VALIDATE_INT) ?: null;
$selectedRange = in_array($_GET["range"] ?? "", ["7", "30", "90"])
    ? (int) $_GET["range"]
    : 7;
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

// Jika sekolah di-reset, buang filter kelas juga
if (!$selectedSekolahId) {
    $selectedKelasId = null;
}

try {
    // Daftar semua sekolah untuk dropdown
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

    // Nama sekolah yang dipilih
    $namaSekolahFilter = "Semua Sekolah";
    foreach ($daftarSekolah as $sk) {
        if ($sk["id"] == $selectedSekolahId) {
            $namaSekolahFilter = $sk["nama_sekolah"];
            break;
        }
    }

    // Daftar kelas milik sekolah yang dipilih
    $daftarKelas = [];
    $namaKelasFilter = "Semua Kelas";
    if ($selectedSekolahId) {
        $stmtKelas = $pdo->prepare(
            "SELECT k.id, k.nama_kelas
             FROM public.kelas k
             WHERE k.sekolah_id = :sekolah_id
             ORDER BY k.nama_kelas ASC",
        );
        $stmtKelas->execute([":sekolah_id" => $selectedSekolahId]);
        $daftarKelas = $stmtKelas->fetchAll();

        $kelasDitemukan = false;
        foreach ($daftarKelas as $kl) {
            if ($kl["id"] == $selectedKelasId) {
                $namaKelasFilter = $kl["nama_kelas"];
                $kelasDitemukan = true;
                break;
            }
        }

        if ($selectedKelasId && !$kelasDitemukan) {
            $selectedKelasId = null;
        }
    }

    // ── Kondisi WHERE ─────────────────────────────────────────────────────
    $whereSekolah = $selectedSekolahId ? "AND u.sekolah_id = :sekolah_id" : "";
    $whereSekolahAbsen = $selectedSekolahId
        ? "AND ui.sekolah_id = :sekolah_id"
        : "";
    $whereKelasAbsen = $selectedKelasId ? "AND a.kelas_id = :kelas_id" : "";

    $paramS = $selectedSekolahId ? [":sekolah_id" => $selectedSekolahId] : [];
    $paramSK = array_merge(
        $paramS,
        $selectedKelasId ? [":kelas_id" => $selectedKelasId] : [],
    );

    // ── 1. Statistik Ringkas ──────────────────────────────────────────────
    // Total siswa & guru: filter sekolah saja (kelas tidak terhubung langsung ke users_info)
    $stmtSiswa = $pdo->prepare(
        "SELECT COUNT(*) FROM public.users_info u WHERE u.role ILIKE 'siswa' $whereSekolah",
    );
    $stmtSiswa->execute($paramS);
    $totalSiswa = (int) $stmtSiswa->fetchColumn();

    $stmtGuru = $pdo->prepare(
        "SELECT COUNT(*) FROM public.users_info u WHERE u.role ILIKE 'guru' $whereSekolah",
    );
    $stmtGuru->execute($paramS);
    $totalGuru = (int) $stmtGuru->fetchColumn();

    $today = date("Y-m-d");
    $stmtHadir = $pdo->prepare(
        "SELECT COUNT(DISTINCT a.user_id)
         FROM public.absensi a
         JOIN public.users_info ui ON a.user_id = ui.id
         WHERE a.tanggal = :tanggal $whereSekolahAbsen $whereKelasAbsen",
    );
    $stmtHadir->execute(array_merge([":tanggal" => $today], $paramSK));
    $hadirHariIni = (int) $stmtHadir->fetchColumn();

    $totalDasar = $selectedKelasId ? $hadirHariIni : $totalSiswa + $totalGuru;
    $persentaseHadir =
        $totalDasar > 0
            ? round(($hadirHariIni / ($totalSiswa + $totalGuru)) * 100, 1)
            : 0;

    // Total absensi dalam rentang
    $startDate = date("Y-m-d", strtotime("-{$selectedRange} days"));
    $stmtTotalAbsen = $pdo->prepare(
        "SELECT COUNT(a.id)
         FROM public.absensi a
         JOIN public.users_info ui ON a.user_id = ui.id
         WHERE a.tanggal >= :start $whereSekolahAbsen $whereKelasAbsen",
    );
    $stmtTotalAbsen->execute(array_merge([":start" => $startDate], $paramSK));
    $totalAbsensiRentang = (int) $stmtTotalAbsen->fetchColumn();

    // ── 2. Tren Kehadiran ─────────────────────────────────────────────────
    $dates = [];
    $actualAttendance = [];
    for ($i = $selectedRange - 1; $i >= 0; $i--) {
        $date = date("Y-m-d", strtotime("-{$i} days"));
        $dates[] = date("d/m", strtotime($date));
        $stmtD = $pdo->prepare(
            "SELECT COUNT(DISTINCT a.user_id)
             FROM public.absensi a
             JOIN public.users_info ui ON a.user_id = ui.id
             WHERE a.tanggal = :tanggal $whereSekolahAbsen $whereKelasAbsen",
        );
        $stmtD->execute(array_merge([":tanggal" => $date], $paramSK));
        $actualAttendance[] = (int) $stmtD->fetchColumn();
    }

    $perPage = 10;

    // ── 3. Perbandingan Antar Sekolah (mode: semua sekolah) ───────────────
    $dataPerSekolah = [];
    $totalSekolahRows = 0;
    $pageSekolah = 1;
    $totalPagesSekolah = 1;
    if (!$selectedSekolahId) {
        $stmtCountS = $pdo->query("SELECT COUNT(*) FROM public.sekolah");
        $totalSekolahRows = (int) $stmtCountS->fetchColumn();
        $totalPagesSekolah = (int) ceil($totalSekolahRows / $perPage);
        $pageSekolah = min(
            max(1, (int) ($_GET["page_sekolah"] ?? 1)),
            max(1, $totalPagesSekolah),
        );
        $offsetS = ($pageSekolah - 1) * $perPage;

        $stmtPS = $pdo->prepare(
            "SELECT s.id, s.nama_sekolah,
                    COUNT(DISTINCT CASE WHEN ui.role ILIKE 'siswa' THEN ui.id END) AS total_siswa,
                    COUNT(DISTINCT CASE WHEN ui.role ILIKE 'guru'  THEN ui.id END) AS total_guru,
                    COUNT(a.id) AS total_absensi
             FROM public.sekolah s
             LEFT JOIN public.users_info ui ON ui.sekolah_id = s.id
             LEFT JOIN public.absensi a ON a.user_id = ui.id
             GROUP BY s.id, s.nama_sekolah
             ORDER BY total_absensi DESC
             LIMIT :limit OFFSET :offset",
        );
        $stmtPS->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmtPS->bindValue(":offset", $offsetS, PDO::PARAM_INT);
        $stmtPS->execute();
        $dataPerSekolah = $stmtPS->fetchAll();
    }

    // ── 4. Perbandingan Per Kelas (mode: sekolah dipilih, kelas belum dipilih) ─
    $dataPerKelas = [];
    $totalKelasRows = 0;
    $pageKelas = 1;
    $totalPagesKelas = 1;
    if ($selectedSekolahId && !$selectedKelasId && !empty($daftarKelas)) {
        $stmtCountK = $pdo->prepare(
            "SELECT COUNT(DISTINCT k.id)
             FROM public.kelas k
             WHERE k.sekolah_id = :sekolah_id",
        );
        $stmtCountK->execute([":sekolah_id" => $selectedSekolahId]);
        $totalKelasRows = (int) $stmtCountK->fetchColumn();
        $totalPagesKelas = (int) ceil($totalKelasRows / $perPage);
        $pageKelas = min(
            max(1, (int) ($_GET["page_kelas"] ?? 1)),
            max(1, $totalPagesKelas),
        );
        $offsetK = ($pageKelas - 1) * $perPage;

        $stmtPK = $pdo->prepare(
            "SELECT k.id, k.nama_kelas,
                    COUNT(DISTINCT ui.id) AS total_hadir,
                    COUNT(ui.id) AS total_absensi
             FROM public.kelas k
             LEFT JOIN public.absensi a ON a.kelas_id = k.id
             LEFT JOIN public.users_info ui ON a.user_id = ui.id AND ui.sekolah_id = k.sekolah_id
             WHERE k.sekolah_id = :sekolah_id
             GROUP BY k.id, k.nama_kelas
             ORDER BY total_absensi DESC
             LIMIT :limit OFFSET :offset",
        );
        $stmtPK->bindValue(":sekolah_id", $selectedSekolahId);
        $stmtPK->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmtPK->bindValue(":offset", $offsetK, PDO::PARAM_INT);
        $stmtPK->execute();
        $dataPerKelas = $stmtPK->fetchAll();
    }

    // ── 5. Log Absensi Terbaru (mode: kelas dipilih) ──────────────────────
    $logAbsensi = [];
    $totalLogRows = 0;
    $pageLog = 1;
    $totalPagesLog = 1;
    if ($selectedKelasId) {
        $stmtCountL = $pdo->prepare(
            "SELECT COUNT(*)
             FROM public.absensi a
             JOIN public.kelas k ON a.kelas_id = k.id
             JOIN public.users_info ui ON a.user_id = ui.id
             WHERE a.kelas_id = :kelas_id
               AND k.sekolah_id = :sekolah_id
               AND ui.sekolah_id = :sekolah_id",
        );
        $stmtCountL->execute([
            ":kelas_id" => $selectedKelasId,
            ":sekolah_id" => $selectedSekolahId,
        ]);
        $totalLogRows = (int) $stmtCountL->fetchColumn();
        $totalPagesLog = (int) ceil($totalLogRows / $perPage);
        $pageLog = min(
            max(1, (int) ($_GET["page_log"] ?? 1)),
            max(1, $totalPagesLog),
        );
        $offsetL = ($pageLog - 1) * $perPage;

        $stmtLog = $pdo->prepare(
            "SELECT a.tanggal, a.jam, ui.nama_lengkap, ui.role
             FROM public.absensi a
             JOIN public.kelas k ON a.kelas_id = k.id
             JOIN public.users_info ui ON a.user_id = ui.id
             WHERE a.kelas_id = :kelas_id
               AND k.sekolah_id = :sekolah_id
               AND ui.sekolah_id = :sekolah_id
             ORDER BY a.tanggal DESC, a.jam DESC
             LIMIT :limit OFFSET :offset",
        );
        $stmtLog->bindValue(":kelas_id", $selectedKelasId);
        $stmtLog->bindValue(":sekolah_id", $selectedSekolahId);
        $stmtLog->bindValue(":limit", $perPage, PDO::PARAM_INT);
        $stmtLog->bindValue(":offset", $offsetL, PDO::PARAM_INT);
        $stmtLog->execute();
        $logAbsensi = $stmtLog->fetchAll();
    }
} catch (PDOException $e) {
    die("Error mengambil data laporan: " . $e->getMessage());
}

// ── Helper: render pagination bar ───────────────────────────────────────
// $currentPage, $totalPages : angka halaman
// $pageParam                : nama parameter GET untuk halaman ini (misal 'page_sekolah')
// $totalRows, $label        : untuk teks info
function renderPagination(
    int $currentPage,
    int $totalPages,
    string $pageParam,
    int $totalRows,
    string $label,
): void {
    if ($totalPages <= 1) {
        return;
    }

    $firstRow = ($currentPage - 1) * 10 + 1;
    $lastRow = min($currentPage * 10, $totalRows);

    // Bangun query string dengan semua GET params yang ada, kecuali pageParam itu sendiri
    $params = $_GET;
    unset($params[$pageParam]);
    $baseQuery = $params ? "&" . http_build_query($params) : "";

    echo '<div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between">';
    echo '<p class="text-sm text-slate-500">Menampilkan <span class="font-semibold text-slate-800">' .
        $firstRow .
        "–" .
        $lastRow .
        '</span> dari <span class="font-semibold text-slate-800">' .
        $totalRows .
        "</span> " .
        htmlspecialchars($label) .
        "</p>";
    echo '<div class="flex items-center gap-1">';

    $btnBase =
        "w-9 h-9 flex items-center justify-center rounded-lg text-sm font-bold transition-colors";
    $btnActive = $btnBase . " bg-primary text-white";
    $btnNormal =
        $btnBase . " border border-slate-200 text-slate-600 hover:bg-slate-100";
    $btnDisabled =
        $btnBase .
        " border border-slate-200 text-slate-300 pointer-events-none";

    // Prev
    if ($currentPage <= 1) {
        echo '<span class="' .
            $btnDisabled .
            '"><span class="material-symbols-outlined text-[18px] leading-none">chevron_left</span></span>';
    } else {
        echo '<a href="?' .
            $pageParam .
            "=" .
            ($currentPage - 1) .
            $baseQuery .
            '" class="' .
            $btnNormal .
            '"><span class="material-symbols-outlined text-[18px] leading-none">chevron_left</span></a>';
    }

    // Nomor halaman dengan ellipsis
    $pages = [];
    if ($totalPages <= 7) {
        $pages = range(1, $totalPages);
    } else {
        $pages = array_unique(
            array_merge(
                [1, 2],
                range(
                    max(2, $currentPage - 2),
                    min($totalPages - 1, $currentPage + 2),
                ),
                [$totalPages - 1, $totalPages],
            ),
        );
        sort($pages);
    }

    $prev = null;
    foreach ($pages as $p) {
        if ($prev !== null && $p - $prev > 1) {
            echo '<span class="' . $btnDisabled . '">…</span>';
        }
        if ($p === $currentPage) {
            echo '<span class="' . $btnActive . '">' . $p . "</span>";
        } else {
            echo '<a href="?' .
                $pageParam .
                "=" .
                $p .
                $baseQuery .
                '" class="' .
                $btnNormal .
                '">' .
                $p .
                "</a>";
        }
        $prev = $p;
    }

    // Next
    if ($currentPage >= $totalPages) {
        echo '<span class="' .
            $btnDisabled .
            '"><span class="material-symbols-outlined text-[18px] leading-none">chevron_right</span></span>';
    } else {
        echo '<a href="?' .
            $pageParam .
            "=" .
            ($currentPage + 1) .
            $baseQuery .
            '" class="' .
            $btnNormal .
            '"><span class="material-symbols-outlined text-[18px] leading-none">chevron_right</span></a>';
    }

    echo "</div></div>";
}
?>
<!DOCTYPE html>
<html class="light" lang="id">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Laporan & Analitik | SAPA Superadmin</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "surface-bright": "#fcf8ff", "surface-container-highest": "#e4e1ee", "outline-variant": "#c7c4d8",
                        "error": "#ba1a1a", "surface-container": "#f0ecf9", "primary": "#3525cd", "on-error-container": "#93000a",
                        "on-background": "#1b1b24", "on-surface-variant": "#464555",
                        "on-primary": "#ffffff", "on-primary-container": "#dad7ff",
                        "surface-container-lowest": "#ffffff", "surface-container-low": "#f5f2ff",
                        "background": "#fcf8ff", "primary-container": "#4f46e5",
                        "secondary-container": "#dae2fd", "on-secondary-container": "#5c647a",
                        "error-container": "#ffdad6", "secondary": "#565e74",
                        "on-surface": "#1b1b24", "surface": "#fcf8ff",
                    },
                    spacing: { "sidebar-width": "280px" }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #fcf8ff; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; vertical-align: middle; }
        .no-scrollbar::-webkit-scrollbar { display: none; }
        .no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-[#fcf8ff] text-on-surface">

    <?php include "includes/sidebar.php"; ?>
    <?php include "includes/header.php"; ?>

    <main class="ml-[280px] mt-16 p-8 h-[calc(100vh-64px)] overflow-y-auto no-scrollbar">

        <!-- ── Page Header & Filter ─────────────────────────────────────── -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
            <div>
                <h2 class="text-3xl font-bold text-on-surface">Laporan & Analitik</h2>
                <p class="text-on-surface-variant text-sm mt-1">
                    Menampilkan data untuk:
                    <span class="font-bold text-primary"><?= htmlspecialchars(
                        $namaSekolahFilter,
                    ) ?></span>
                    <?php if ($selectedKelasId): ?>
                    <span class="text-slate-400 mx-1">/</span>
                    <span class="font-bold text-indigo-600"><?= htmlspecialchars(
                        $namaKelasFilter,
                    ) ?></span>
                    <?php endif; ?>
                </p>
            </div>

            <!-- Filter Form -->
            <form method="GET" action="laporan.php" class="flex items-center gap-3 flex-wrap" id="filterForm">
                <!-- Dropdown Sekolah -->
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">account_balance</span>
                    <select name="sekolah_id" id="sekolahSelect"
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

                <!-- Dropdown Kelas (hanya muncul jika sekolah dipilih) -->
                <?php if ($selectedSekolahId && !empty($daftarKelas)): ?>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-[18px]">meeting_room</span>
                    <select name="kelas_id"
                        class="pl-9 pr-8 py-2.5 text-sm border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300 appearance-none cursor-pointer font-medium text-slate-700 shadow-sm">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($daftarKelas as $kl): ?>
                            <option value="<?= $kl[
                                "id"
                            ] ?>" <?= $selectedKelasId == $kl["id"]
    ? "selected"
    : "" ?>>
                                <?= htmlspecialchars($kl["nama_kelas"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <!-- Tombol Terapkan -->
                <button type="submit" class="px-4 py-2.5 bg-primary text-white text-sm font-bold rounded-lg hover:bg-primary/90 transition-all shadow-sm">
                    Terapkan
                </button>

                <!-- Range Hari -->
                <input type="hidden" name="range" value="<?= $selectedRange ?>">
                <div class="flex rounded-lg border border-slate-200 overflow-hidden shadow-sm bg-white">
                    <?php foreach (
                        [7 => "7H", 30 => "30H", 90 => "90H"]
                        as $val => $label
                    ): ?>
                        <button type="button" onclick="setRange(<?= $val ?>)"
                            class="px-4 py-2.5 text-sm font-bold transition-colors <?= $selectedRange ==
                            $val
                                ? "bg-primary text-white"
                                : "text-slate-600 hover:bg-slate-50" ?>">
                            <?= $label ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </form>
        </div>

        <!-- ── Kartu Statistik ────────────────────────────────────────────────── -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-9 h-9 rounded-lg bg-blue-50 flex items-center justify-center">
                        <span class="material-symbols-outlined text-primary text-[20px]">group</span>
                    </div>
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Total Siswa</p>
                </div>
                <p class="text-3xl font-bold text-slate-900"><?= number_format(
                    $totalSiswa,
                ) ?></p>
                <?php if (
                    $selectedKelasId
                ): ?><p class="text-xs text-slate-400 mt-1">di sekolah ini</p><?php endif; ?>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-9 h-9 rounded-lg bg-indigo-50 flex items-center justify-center">
                        <span class="material-symbols-outlined text-indigo-600 text-[20px]">school</span>
                    </div>
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Total Guru</p>
                </div>
                <p class="text-3xl font-bold text-slate-900"><?= number_format(
                    $totalGuru,
                ) ?></p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-9 h-9 rounded-lg bg-emerald-50 flex items-center justify-center">
                        <span class="material-symbols-outlined text-emerald-600 text-[20px]">how_to_reg</span>
                    </div>
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Hadir Hari Ini</p>
                </div>
                <p class="text-3xl font-bold text-slate-900"><?= number_format(
                    $hadirHariIni,
                ) ?></p>
                <p class="text-xs text-slate-400 mt-1"><?= $persentaseHadir ?>% dari total</p>
            </div>
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <div class="flex items-center gap-3 mb-3">
                    <div class="w-9 h-9 rounded-lg bg-violet-50 flex items-center justify-center">
                        <span class="material-symbols-outlined text-violet-600 text-[20px]">event_note</span>
                    </div>
                    <p class="text-xs font-bold text-slate-500 uppercase tracking-wide">Total Absensi <?= $selectedRange ?>H</p>
                </div>
                <p class="text-3xl font-bold text-slate-900"><?= number_format(
                    $totalAbsensiRentang,
                ) ?></p>
                <p class="text-xs text-slate-400 mt-1"><?= $selectedKelasId
                    ? htmlspecialchars($namaKelasFilter)
                    : ($selectedSekolahId
                        ? "Seluruh kelas"
                        : "Seluruh sekolah") ?></p>
            </div>
        </div>

        <!-- ── Grafik Tren ──────────────────────────────────────────────── -->
        <div class="grid grid-cols-12 gap-6 mb-8">

            <!-- Tren Kehadiran -->
            <div class="col-span-12 bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <span class="w-1 h-5 bg-primary rounded-full inline-block"></span>
                        Tren Kehadiran (<?= $selectedRange ?> Hari Terakhir)
                    </h3>
                </div>
                <div class="h-64">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>

        <?php if (!$selectedSekolahId && !empty($dataPerSekolah)): ?>
        <!-- ── Perbandingan Antar Sekolah ─────────────────────────────────────── -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-8">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <span class="material-symbols-outlined text-primary text-[20px]">leaderboard</span>
                <h3 class="text-base font-bold text-slate-900">Perbandingan Aktivitas Antar Sekolah</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Sekolah</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Siswa</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Guru</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Total Absensi</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($dataPerSekolah as $row): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-primary/10 flex items-center justify-center text-primary font-bold text-sm flex-shrink-0">
                                        <?= strtoupper(
                                            substr($row["nama_sekolah"], 0, 1),
                                        ) ?>
                                    </div>
                                    <span class="text-sm font-semibold text-slate-900"><?= htmlspecialchars(
                                        $row["nama_sekolah"],
                                    ) ?></span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-sm text-slate-600 font-medium text-right"><?= number_format(
                                $row["total_siswa"],
                            ) ?></td>
                            <td class="px-6 py-4 text-sm text-slate-600 font-medium text-right"><?= number_format(
                                $row["total_guru"],
                            ) ?></td>
                            <td class="px-6 py-4 text-sm font-bold text-slate-900 text-right"><?= number_format(
                                $row["total_absensi"],
                            ) ?></td>
                            <td class="px-6 py-4 text-right">
                                <a href="laporan.php?sekolah_id=<?= $row[
                                    "id"
                                ] ?? "" ?>&range=<?= $selectedRange ?>"
                                   class="text-xs font-bold text-primary hover:underline">Lihat detail &rarr;</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php renderPagination(
                $pageSekolah,
                $totalPagesSekolah,
                "page_sekolah",
                $totalSekolahRows,
                "sekolah",
            ); ?>
        </div>
        <?php endif; ?>

        <?php if (
            $selectedSekolahId &&
            !$selectedKelasId &&
            !empty($dataPerKelas)
        ): ?>
        <!-- ── Perbandingan Per Kelas ──────────────────────────────────────────── -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-8">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center gap-3">
                <span class="material-symbols-outlined text-indigo-600 text-[20px]">class</span>
                <h3 class="text-base font-bold text-slate-900">Aktivitas Per Kelas — <?= htmlspecialchars(
                    $namaSekolahFilter,
                ) ?></h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Kelas</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Unik Hadir</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide text-right">Total Absensi</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($dataPerKelas as $kl): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600 font-bold text-sm flex-shrink-0">
                                        <?= strtoupper(
                                            substr($kl["nama_kelas"], 0, 2),
                                        ) ?>
                                    </div>
                                    <span class="text-sm font-semibold text-slate-900"><?= htmlspecialchars(
                                        $kl["nama_kelas"],
                                    ) ?></span>
                                </div>
                            </td>
                            <td class="px-6 py-4 text-sm text-slate-600 font-medium text-right"><?= number_format(
                                $kl["total_hadir"],
                            ) ?></td>
                            <td class="px-6 py-4 text-sm font-bold text-slate-900 text-right"><?= number_format(
                                $kl["total_absensi"],
                            ) ?></td>
                            <td class="px-6 py-4 text-right">
                                <a href="laporan.php?sekolah_id=<?= $selectedSekolahId ?>&kelas_id=<?= $kl[
    "id"
] ?>&range=<?= $selectedRange ?>"
                                   class="text-xs font-bold text-indigo-600 hover:underline">Lihat detail &rarr;</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php renderPagination(
                $pageKelas,
                $totalPagesKelas,
                "page_kelas",
                $totalKelasRows,
                "kelas",
            ); ?>
        </div>
        <?php endif; ?>

        <?php if ($selectedKelasId && $totalLogRows > 0): ?>
        <!-- ── Log Absensi Kelas ──────────────────────────────────────────────── -->
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden mb-8">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="material-symbols-outlined text-indigo-600 text-[20px]">format_list_bulleted</span>
                    <h3 class="text-base font-bold text-slate-900">Log Absensi — <?= htmlspecialchars(
                        $namaKelasFilter,
                    ) ?></h3>
                </div>
                <span class="text-xs text-slate-400">Halaman <?= $pageLog ?> dari <?= $totalPagesLog ?> (<?= $totalLogRows ?> total)</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 border-b border-slate-100">
                        <tr>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Tanggal</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Jam</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Nama</th>
                            <th class="px-6 py-3 text-xs font-bold text-slate-500 uppercase tracking-wide">Peran</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($logAbsensi as $log): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-6 py-4 text-sm text-slate-600"><?= date(
                                "d M Y",
                                strtotime($log["tanggal"]),
                            ) ?></td>
                            <td class="px-6 py-4 text-sm font-semibold text-slate-900"><?= htmlspecialchars(
                                $log["jam"],
                            ) ?></td>
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-2">
                                    <div class="w-7 h-7 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600 font-bold text-xs flex-shrink-0">
                                        <?= strtoupper(
                                            substr($log["nama_lengkap"], 0, 1),
                                        ) ?>
                                    </div>
                                    <span class="text-sm font-semibold text-slate-900"><?= htmlspecialchars(
                                        $log["nama_lengkap"],
                                    ) ?></span>
                                </div>
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2.5 py-1 bg-slate-100 text-slate-600 text-xs font-bold rounded-full uppercase">
                                    <?= htmlspecialchars($log["role"]) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php renderPagination(
                $pageLog,
                $totalPagesLog,
                "page_log",
                $totalLogRows,
                "entri",
            ); ?>
        </div>
        <?php endif; ?>



    </main>

    <script>
        // Tombol range: update hidden input lalu submit form
        function setRange(val) {
            document.querySelector('#filterForm input[name="range"]').value = val;
            document.getElementById('filterForm').submit();
        }

        Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
        Chart.defaults.color = '#94a3b8';

        // Tren Kehadiran
        const ctxTrend = document.getElementById('trendChart').getContext('2d');
        const gradBlue = ctxTrend.createLinearGradient(0, 0, 0, 260);
        gradBlue.addColorStop(0, 'rgba(79,70,229,0.18)');
        gradBlue.addColorStop(1, 'rgba(79,70,229,0)');

        new Chart(ctxTrend, {
            type: 'line',
            data: {
                labels: <?= json_encode($dates) ?>,
                datasets: [{
                    label: 'Hadir',
                    data: <?= json_encode($actualAttendance) ?>,
                    borderColor: '#4f46e5',
                    backgroundColor: gradBlue,
                    borderWidth: 3,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 4,
                    pointBackgroundColor: '#fff',
                    pointBorderWidth: 2,
                    pointBorderColor: '#4f46e5'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, grid: { color: '#f1f5f9', borderDash: [4,4] }, ticks: { precision: 0 } },
                    x: { grid: { display: false } }
                }
            }
        });


    </script>
</body>
</html>
