<?php
session_start();
include '../../config/database.php';

// Pastikan hanya petugas
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'petugas_lab') {
    header("Location: ../../auth/login.php");
    exit;
}

if (!isset($_GET['id'])) {
    die("ID Alat tidak ditemukan!");
}

$id = (int)$_GET['id'];

// Ambil data alat
$q = mysqli_query($conn, "SELECT * FROM equipment WHERE equipment_id = $id");
$data = mysqli_fetch_assoc($q);

if (!$data) {
    die("Data alat tidak ditemukan!");
}

// ===============================
//  KETIKA SUBMIT UPDATE
// ===============================
if (isset($_POST['update'])) {

    $nama      = trim(mysqli_real_escape_string($conn, $_POST['nama_alat']));
    $kategori  = trim(mysqli_real_escape_string($conn, $_POST['kategori']));
    $stok_total = (int)$_POST['stok_awal'];
    $max_pinjam = (int)$_POST['max_pinjam'];  // <-- baru
    $kondisi   = mysqli_real_escape_string($conn, $_POST['kondisi']);
    $lokasi    = mysqli_real_escape_string($conn, $_POST['lokasi']);

    // VALIDASI stok
    if ($stok_total < 0) {
        echo "<script>alert('Stok awal tidak boleh negatif!'); history.back();</script>";
        exit;
    }

    // VALIDASI max pinjam
    if ($max_pinjam < 1) {
        echo "<script>alert('Maksimal peminjaman minimal 1!'); history.back();</script>";
        exit;
    }

    // CEK DUPLIKAT NAMA
    $cekNama = mysqli_query($conn, "
        SELECT 1 FROM equipment 
        WHERE nama_alat = '$nama' AND equipment_id != $id
    ");
    if (mysqli_num_rows($cekNama) > 0) {
        echo "<script>alert('Nama alat sudah digunakan!'); history.back();</script>";
        exit;
    }

    // ======================
    // HANDLE GAMBAR (OPSIONAL)
    // ======================
    $gambar_lama = $data['gambar'];
    $gambar_baru = $gambar_lama;

    if (!empty($_FILES['gambar']['name'])) {

        $fileName  = $_FILES['gambar']['name'];
        $tmpPath   = $_FILES['gambar']['tmp_name'];
        $ext       = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $validExt = ['jpg','jpeg','png','webp'];

        if (!in_array($ext, $validExt)) {
            echo "<script>alert('Format gambar tidak didukung!'); history.back();</script>";
            exit;
        }

        $newName = "alat_" . time() . "." . $ext;

        move_uploaded_file($tmpPath, "../../assets/img/" . $newName);

        // Hapus gambar lama
        if ($gambar_lama && file_exists("../../assets/img/" . $gambar_lama)) {
            unlink("../../assets/img/" . $gambar_lama);
        }

        $gambar_baru = $newName;
    }

    // ======================
    // UPDATE DATA
    // ======================
    $update = mysqli_query($conn, "
        UPDATE equipment SET
            nama_alat   = '$nama',
            kategori    = '$kategori',
            stok_total   = $stok_total,
            kondisi     = '$kondisi',
            lokasi      = '$lokasi',
            max_pinjam  = $max_pinjam,
            gambar      = '$gambar_baru'
        WHERE equipment_id = $id
    ");

    if ($update) {
        echo "<script>alert('Data alat berhasil diperbarui!'); window.location='daftar_alat_petugas.php';</script>";
        exit;
    } else {
        echo "<script>alert('Gagal memperbarui data: ".mysqli_error($conn)."');</script>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Edit Alat</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light p-4">

<div class="container">
    <h3 class="mb-4">✏️ Edit Data Alat</h3>

    <form method="POST" enctype="multipart/form-data">

        <div class="mb-3">
            <label>Nama Alat</label>
            <input type="text" name="nama_alat" class="form-control"
                   value="<?= htmlspecialchars($data['nama_alat']) ?>" required>
        </div>

        <div class="mb-3">
            <label>Kategori</label>
            <input type="text" name="kategori" class="form-control"
                   value="<?= htmlspecialchars($data['kategori']) ?>">
        </div>

        <div class="mb-3">
            <label>Stok Awal</label>
            <input type="number" name="stok_awal" class="form-control"
                   value="<?= $data['stok_total'] ?>" min="0" required>
        </div>

        <div class="mb-3">
            <label>Maksimal Peminjaman (per mahasiswa)</label>
            <input type="number" name="max_pinjam" class="form-control"
                   value="<?= $data['max_pinjam'] ?>" min="1" required>
        </div>

        <div class="mb-3">
            <label>Kondisi</label>
            <select name="kondisi" class="form-select">
                <option value="Baik"     <?= $data['kondisi']=='Baik'?'selected':'' ?>>Baik</option>
                <option value="Rusak"    <?= $data['kondisi']=='Rusak'?'selected':'' ?>>Rusak</option>
                <option value="Perbaikan"<?= $data['kondisi']=='Perbaikan'?'selected':'' ?>>Perbaikan</option>
                <option value="Hilang" <?= $data['kondisi']=='Hilang'?'selected':'' ?>>Hilang</option>
                <option value="Tidak Layak" <?= $data['kondisi']=='Tidak Layak'?'selected':'' ?>>Tidak Layak</option>
            </select>
        </div>

        <div class="mb-3">
            <label>Lokasi</label>
            <select name="lokasi" class="form-select">
                <option value="Lab Basis Data"  <?= $data['lokasi']=='Lab Basis Data'?'selected':'' ?>>Lab Basis Data</option>
                <option value="Lab Pemrograman" <?= $data['lokasi']=='Lab Pemrograman'?'selected':'' ?>>Lab Pemrograman</option>
                <option value="Lab Jaringan"    <?= $data['lokasi']=='Lab Jaringan'?'selected':'' ?>>Lab Jaringan</option>
            </select>
        </div>

        <!-- PREVIEW GAMBAR -->
        <div class="mb-3">
            <label>Gambar Saat Ini</label><br>
            <?php if ($data['gambar']): ?>
                <img src="../../assets/img/<?= $data['gambar'] ?>" width="150" class="rounded border mb-2">
            <?php else: ?>
                <p class="text-muted">Tidak ada gambar</p>
            <?php endif; ?>
        </div>

        <div class="mb-3">
            <label>Ganti Gambar (opsional)</label>
            <input type="file" name="gambar" class="form-control" accept="image/*">
        </div>

        <button type="submit" name="update" class="btn btn-primary">Update</button>
        <a href="daftar_alat_petugas.php" class="btn btn-secondary">Batal</a>

    </form>
</div>

</body>
</html>
