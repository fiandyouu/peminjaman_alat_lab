<?php
session_start();
include '../../config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'petugas_lab') {
    header("Location: ../../auth/login.php");
    exit;
}

$id = (int)$_GET['id'];

// ===============================
// 1️⃣ CEK APAKAH ALAT ADA DI CART
// ===============================
$cekCart = mysqli_query($conn, "
    SELECT 1 FROM cart WHERE equipment_id = $id LIMIT 1
");

if (mysqli_num_rows($cekCart) > 0) {
    echo "<script>
        alert('Alat tidak dapat dihapus karena masih ada di keranjang mahasiswa.');
        window.location='daftar_alat_petugas.php';
    </script>";
    exit;
}

// =======================================
// 2️⃣ CEK APAKAH ADA REQUEST PENDING
// =======================================
$cekPending = mysqli_query($conn, "
SELECT 1
FROM loan_request_items lri
JOIN loan_requests lr ON lr.request_id = lri.request_id
WHERE lri.equipment_id = $id
AND lr.status IN ('Pending', 'Approved', 'Borrowed', 'Late')
LIMIT 1

");

if (mysqli_num_rows($cekPending) > 0) {
    echo "<script>
        alert('Alat tidak dapat dihapus karena masih ada pengajuan peminjaman yang pending.');
        window.location='daftar_alat_petugas.php';
    </script>";
    exit;
}

// =======================================
// 3️⃣ CEK RIWAYAT PEMINJAMAN
// =======================================
$cekHistory = mysqli_query($conn, "
    SELECT 1 FROM loan_detail WHERE equipment_id = $id LIMIT 1
");

if (mysqli_num_rows($cekHistory) > 0) {
    echo "<script>
        alert('Alat tidak dapat dihapus karena memiliki riwayat peminjaman.');
        window.location='daftar_alat_petugas.php';
    </script>";
    exit;
}

// =======================================
// 4️⃣ CEK APAKAH SEDANG DIPINJAM
// =======================================
$cekBorrowed = mysqli_query($conn, "
    SELECT 1
    FROM loan_detail ld
    JOIN loan l ON l.loan_id = ld.loan_id
    WHERE ld.equipment_id = $id 
      AND l.status = 'Borrowed'
    LIMIT 1
");

if (mysqli_num_rows($cekBorrowed) > 0) {
    echo "<script>
        alert('Alat tidak dapat dihapus karena sedang dipinjam.');
        window.location='daftar_alat_petugas.php';
    </script>";
    exit;
}

// =======================================
// 5️⃣ HAPUS GAMBAR (kalau ada)
// =======================================
$getImg = mysqli_query($conn, "SELECT gambar FROM equipment WHERE equipment_id = $id");
$imgData = mysqli_fetch_assoc($getImg);

if (!empty($imgData['gambar'])) {
    $file = "../../assets/img/" . $imgData['gambar'];
    if (file_exists($file)) {
        unlink($file);
    }
}

// =======================================
// 6️⃣ AMAN → HAPUS DATA
// =======================================
$delete = mysqli_query($conn, "DELETE FROM equipment WHERE equipment_id = $id");

if ($delete) {
    echo "<script>
        alert('Alat berhasil dihapus.');
        window.location='daftar_alat_petugas.php';
    </script>";
} else {
    echo "<script>
        alert('Gagal menghapus alat. Silakan coba lagi.');
        window.location='daftar_alat_petugas.php';
    </script>";
}
?>
