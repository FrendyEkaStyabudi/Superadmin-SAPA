<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    empty($_SESSION["display_name"]) &&
    empty($_SESSION["nama_lengkap"]) &&
    !empty($_SESSION["user_id"]) &&
    isset($pdo)
) {
    $stmtHeaderUser = $pdo->prepare(
        "SELECT nama_lengkap, role, sekolah_id FROM public.users_info WHERE id = :id LIMIT 1",
    );
    $stmtHeaderUser->execute([":id" => $_SESSION["user_id"]]);
    $headerProfile = $stmtHeaderUser->fetch();

    if ($headerProfile) {
        $_SESSION["display_name"] = $headerProfile["nama_lengkap"];
        $_SESSION["nama_lengkap"] = $headerProfile["nama_lengkap"];
        $_SESSION["user_role"] = $headerProfile["role"] ?? ($_SESSION["user_role"] ?? "Superadmin");
        $_SESSION["sekolah_id"] = $headerProfile["sekolah_id"] ?? ($_SESSION["sekolah_id"] ?? null);
    }
}

$headerUserName = htmlspecialchars(
    $_SESSION["display_name"] ?? null ?:
    ($_SESSION["nama_lengkap"] ?? null ?:
    ($_SESSION["user_name"] ?? null ?:
    "Superadmin")),
);
$headerUserRole = htmlspecialchars($_SESSION["user_role"] ?? "Superadmin");
$headerInitials = strtoupper(substr($headerUserName, 0, 1));
?>
    <header class="fixed top-0 right-0 w-[calc(100%-280px)] h-16 bg-white border-b border-[#c7c4d8]/30 flex justify-between items-center px-6 z-40">
        <div class="flex-1"></div>

        <div class="flex items-center gap-6">
            <div class="flex items-center gap-3">
                <div class="text-right hidden md:block">
                    <p class="text-sm font-bold text-slate-900"><?= $headerUserName ?></p>
                    <p class="text-xs font-medium text-slate-500"><?= $headerUserRole ?></p>
                </div>
                <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center text-blue-700 font-bold border border-blue-200">
                    <?= $headerInitials ?>
                </div>
            </div>
        </div>
    </header>
