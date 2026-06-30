<?php
// superadmin/includes/db.php

// Data di bawah ini didapatkan dari menu "Direct" di Supabase
$host     = 'db.bxsgmjdqebwvbuqrikld.supabase.co'; // <-- Ganti dengan Host Supabase
$port     = '5432';                                     // <-- Sesuaikan port (biasanya 5432 atau 6543)
$dbname   = 'postgres';                                 // Default database Supabase
$user     = 'postgres';                                 // Default user Supabase
$password = '@Frendekstyabud9';          // <-- Ganti dengan password database

// Supabase Auth configuration: digunakan oleh halaman login/register/forgot_password
$supabase_url          = 'https://bxsgmjdqebwvbuqrikld.supabase.co';
$supabase_key          = 'sb_publishable_NQ9h8NzaXFjFkLL0CcXFUg_4f35ouAs'; // Anon/Publishable Key
$supabase_service_key  = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6ImJ4c2dtamRxZWJ3dmJ1cXJpa2xkIiwicm9sZSI6InNlcnZpY2Vfcm9sZSIsImlhdCI6MTc3NDU3NDg4MywiZXhwIjoyMDkwMTUwODgzfQ.sMljkj9EwkMx2ORldQRrtE1SiZAo1ab8byaExFkikBU'; // Service Role Key (Project Settings > API)

try {
    // Membuat koneksi ke PostgreSQL Supabase menggunakan PDO
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Menampilkan error jika query bermasalah
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Hasil query otomatis berupa array asosiatif
    ]);

    // Koneksi berhasil (opsional: bisa dihapus jika sudah berjalan lancar)
    // echo "Koneksi ke Supabase Berhasil!";

} catch (PDOException $e) {
    // Jika koneksi gagal, hentikan aplikasi dan tampilkan error-nya
    die("Koneksi ke database Supabase gagal: " . $e->getMessage());
}
?>
