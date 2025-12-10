<?php
session_start();
include '../../config/database.php';

// ✅ Pastikan hanya petugas
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'petugas_lab') {
    header("Location: ../../auth/login.php");
    exit;
}

if (isset($_POST['submit'])) {

    // Sanitasi input
    $nama      = trim(mysqli_real_escape_string($conn, $_POST['nama_alat']));
    $kategori  = trim(mysqli_real_escape_string($conn, $_POST['kategori']));
    $stok_total = (int) $_POST['stok_awal'];
    $max_pinjam = (int) $_POST['max_pinjam'];   // <<--- BARU
    $kondisi   = mysqli_real_escape_string($conn, $_POST['kondisi']);
    $lokasi    = mysqli_real_escape_string($conn, $_POST['lokasi']);

    // ❗ Validasi stok
    if ($stok_total < 0) {
        echo "<script>alert('Stok awal tidak boleh kurang dari 0!'); history.back();</script>";
        exit;
    }

    // ❗ Validasi max pinjam
    if ($max_pinjam < 1) {
        echo "<script>alert('Maksimal peminjaman minimal harus 1!'); history.back();</script>";
        exit;
    }

    // ❗ Validasi kondisi
    $allowedKondisi = ['Baik', 'Rusak', 'Perbaikan', 'Hilang', 'Tidak Layak'];
    if (!in_array($kondisi, $allowedKondisi)) {
        echo "<script>alert('Kondisi alat tidak valid!'); history.back();</script>";
        exit;
    }

    // ❗ Validasi lokasi
    $allowedLokasi = ['Lab Basis Data', 'Lab Pemrograman', 'Lab Jaringan'];
    if (!in_array($lokasi, $allowedLokasi)) {
        echo "<script>alert('Lokasi tidak valid!'); history.back();</script>";
        exit;
    }

    // ❗ Validasi nama alat duplikat
    $cekNama = mysqli_query($conn, "SELECT 1 FROM equipment WHERE nama_alat = '$nama' LIMIT 1");
    if (mysqli_num_rows($cekNama) > 0) {
        echo "<script>alert('Nama alat sudah ada! Gunakan nama lain.'); history.back();</script>";
        exit;
    }

    // ==========================
    //  🔵 Upload Gambar
    // ==========================
    $gambarName = NULL;

    if (!empty($_FILES['gambar']['name'])) {

        $fileName = $_FILES['gambar']['name'];
        $tmpName  = $_FILES['gambar']['tmp_name'];

        // folder penyimpanan
        $folder = "../../assets/img/";

        // buat folder jika belum ada
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }

        // nama file unik
        $ext = pathinfo($fileName, PATHINFO_EXTENSION);
        $gambarName = time() . "_" . uniqid() . "." . $ext;

        // pindahkan file
        move_uploaded_file($tmpName, "../../assets/img/" . $gambarName);
    }

    // ==========================
    //  🔵 INSERT DATABASE
    // ==========================
    $query = "
        INSERT INTO equipment 
        (nama_alat, kategori, stok_total, stok_tersedia, kondisi, lokasi, max_pinjam, gambar, created_at)
        VALUES 
        ('$nama', '$kategori', $stok_total, $stok_total, '$kondisi', '$lokasi', $max_pinjam, '$gambarName', NOW())
    ";

    if (mysqli_query($conn, $query)) {
        echo "<script>alert('Alat berhasil ditambahkan!'); window.location='daftar_alat_petugas.php';</script>";
        exit;
    } else {
        echo "<script>alert('Gagal menambah alat: " . mysqli_error($conn) . "'); history.back();</script>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Tambah Alat</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light p-4">

<div class="container">
    <h3 class="mb-4">➕ Tambah Alat Laboratorium</h3>

    <form method="POST" enctype="multipart/form-data">

        <div class="mb-3">
            <label>Nama Alat</label>
            <input type="text" name="nama_alat" class="form-control" required>
        </div>

        <div class="mb-3">
            <label>Kategori</label>
            <input type="text" name="kategori" class="form-control">
        </div>

        <div class="mb-3">
            <label>Stok Awal</label>
            <input type="number" name="stok_awal" class="form-control" required min="0">
        </div>

        <div class="mb-3">
            <label>Maksimal Alat Dipinjaman (per mahasiswa)</label>
            <input type="number" name="max_pinjam" class="form-control" required min="1" value="1">
        </div>

        <div class="mb-3">
            <label>Kondisi</label>
            <select name="kondisi" class="form-select">
                <option value="Baik">Baik</option>
                <option value="Rusak">Rusak</option>
                <option value="Perbaikan">Perbaikan</option>
                <option value="Hilang">Hilang</option>
                <option value="Tidak Layak">Tidak Layak</option>
            </select>
        </div>

        <div class="mb-3">
            <label>Lokasi</label>
            <select name="lokasi" class="form-select">
                <option value="Lab Basis Data">Lab Basis Data</option>
                <option value="Lab Pemrograman">Lab Pemrograman</option>
                <option value="Lab Jaringan">Lab Jaringan</option>
            </select>
        </div>

        <div class="mb-3">
            <label>Foto Alat</label>
            <input type="file" name="gambar" class="form-control" accept="image/*">
        </div>

        <button type="submit" name="submit" class="btn btn-primary">Simpan</button>
        <a href="daftar_alat_petugas.php" class="btn btn-secondary">Batal</a>

    </form>

</div>

</body>
</html>
