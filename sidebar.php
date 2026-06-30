<!-- includes/sidebar.php -->
<?php 
// Mengambil nama file yang sedang dibuka untuk efek menu aktif
$currentPage = basename($_SERVER['PHP_SELF']); 
?>

<aside class="fixed h-screen w-[280px] left-0 top-0 flex flex-col py-6 px-4 z-[100]" style="background-color: #0f172a;"> <!-- #0f172a adalah warna slate-900 standar -->
    
    <!-- Logo & Judul -->
    <div class="mb-10 px-4">
        <h1 class="text-xl font-bold tracking-tight" style="color: #ffffff;">SAPA</h1>
        <p class="text-xs font-semibold uppercase tracking-widest mt-1" style="color: #94a3b8;">Superadmin Portal</p>
    </div>
    
    <!-- Menu Navigasi -->
    <nav class="flex-1 space-y-2">
        
        <a href="index.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all duration-200 <?= $currentPage == 'index.php' ? 'shadow-lg' : 'hover:bg-white/10' ?>" style="<?= $currentPage == 'index.php' ? 'background-color: #2563eb; color: #ffffff;' : 'color: #94a3b8;' ?>">
            <span class="material-symbols-outlined" style="<?= $currentPage == 'index.php' ? 'font-variation-settings: \'FILL\' 1;' : '' ?>">dashboard</span>
            <span class="text-sm font-semibold">Dashboard</span>
        </a>
        
        <a href="guru.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all duration-200 <?= $currentPage == 'guru.php' ? 'shadow-lg' : 'hover:bg-white/10' ?>" style="<?= $currentPage == 'guru.php' ? 'background-color: #2563eb; color: #ffffff;' : 'color: #94a3b8;' ?>">
            <span class="material-symbols-outlined" style="<?= $currentPage == 'guru.php' ? 'font-variation-settings: \'FILL\' 1;' : '' ?>">school</span>
            <span class="text-sm font-semibold">Data Guru</span>
        </a>
        
        <a href="siswa.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all duration-200 <?= $currentPage == 'siswa.php' ? 'shadow-lg' : 'hover:bg-white/10' ?>" style="<?= $currentPage == 'siswa.php' ? 'background-color: #2563eb; color: #ffffff;' : 'color: #94a3b8;' ?>">
            <span class="material-symbols-outlined" style="<?= $currentPage == 'siswa.php' ? 'font-variation-settings: \'FILL\' 1;' : '' ?>">group</span>
            <span class="text-sm font-semibold">Data Siswa</span>
        </a>
        
        <a href="sekolah.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all duration-200 <?= $currentPage == 'sekolah.php' ? 'shadow-lg' : 'hover:bg-white/10' ?>" style="<?= $currentPage == 'sekolah.php' ? 'background-color: #2563eb; color: #ffffff;' : 'color: #94a3b8;' ?>">
            <span class="material-symbols-outlined" style="<?= $currentPage == 'sekolah.php' ? 'font-variation-settings: \'FILL\' 1;' : '' ?>">account_balance</span>
            <span class="text-sm font-semibold">Data Sekolah</span>
        </a>

        <a href="laporan.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all duration-200 <?= $currentPage == 'laporan.php' ? 'shadow-lg' : 'hover:bg-white/10' ?>" style="<?= $currentPage == 'laporan.php' ? 'background-color: #2563eb; color: #ffffff;' : 'color: #94a3b8;' ?>">
            <span class="material-symbols-outlined" style="<?= $currentPage == 'laporan.php' ? 'font-variation-settings: \'FILL\' 1;' : '' ?>">assessment</span>
            <span class="text-sm font-semibold">Laporan</span>
        </a>

        <a href="settings.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all duration-200 <?= $currentPage == 'settings.php' ? 'shadow-lg' : 'hover:bg-white/10' ?>" style="<?= $currentPage == 'settings.php' ? 'background-color: #2563eb; color: #ffffff;' : 'color: #94a3b8;' ?>">
            <span class="material-symbols-outlined" style="<?= $currentPage == 'settings.php' ? 'font-variation-settings: \'FILL\' 1;' : '' ?>">settings</span>
            <span class="text-sm font-semibold">Pengaturan</span>
        </a>
        
    </nav>
    
    <!-- Tombol Logout -->
    <div class="mt-auto border-t border-white/10 pt-6">
        <a href="logout.php" class="flex items-center gap-3 px-4 py-3 rounded-lg transition-colors duration-200 hover:bg-red-500/10" style="color: #94a3b8;">
            <span class="material-symbols-outlined">logout</span>
            <span class="text-sm font-semibold hover:text-red-400">Logout</span>
        </a>
    </div>
</aside>