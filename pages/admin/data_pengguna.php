<?php
session_start();
include '../../config/database.php';

// ✅ Pastikan hanya petugas lab yang bisa akses
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}
// ✅ Update Pengguna
if (isset($_POST['update_user'])) {
    $uid     = intval($_POST['user_id']);
    $nama    = mysqli_real_escape_string($conn, $_POST['nama']);
    $nim     = mysqli_real_escape_string($conn, $_POST['nim']);
    $jurusan = mysqli_real_escape_string($conn, $_POST['jurusan']);
    $email   = mysqli_real_escape_string($conn, $_POST['email']);
    $no_hp   = mysqli_real_escape_string($conn, $_POST['no_hp']);
    $role    = mysqli_real_escape_string($conn, $_POST['role']);

    $updateQuery = "
        UPDATE users SET 
            nama='$nama',
            nim='$nim',
            jurusan='$jurusan',
            email='$email',
            no_hp='$no_hp',
            role='$role'
        WHERE user_id=$uid
    ";

    if (mysqli_query($conn, $updateQuery)) {
        echo "<script>alert('Data pengguna berhasil diperbarui!'); window.location='data_pengguna.php';</script>";
        exit;
    } else {
        echo "<script>alert('Gagal memperbarui data pengguna!');</script>";
    }
}

// ✅ Fungsi hapus pengguna
if (isset($_GET['hapus'])) {
    $hapus_id = intval($_GET['hapus']);
    $delete_query = "DELETE FROM users WHERE user_id = $hapus_id";
    if (mysqli_query($conn, $delete_query)) {
        echo "<script>alert('Pengguna berhasil dihapus!'); window.location='data_pengguna.php';</script>";
        exit;
    } else {
        echo "<script>alert('Gagal menghapus pengguna!');</script>";
    }
}

// ✅ Ambil filter & pencarian
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$role = isset($_GET['role']) ? mysqli_real_escape_string($conn, $_GET['role']) : '';

// ✅ Query dasar ambil data user
$query = "SELECT * FROM users WHERE 1=1";
if ($search) {
    $query .= " AND (nama LIKE '%$search%' OR nim LIKE '%$search%' OR email LIKE '%$search%' OR jurusan LIKE '%$search%')";
}
if ($role) {
    $query .= " AND role = '$role'";
}
$query .= " ORDER BY created_at DESC";

$result = mysqli_query($conn, $query);
if (!$result) die("Query error: " . mysqli_error($conn));

// ✅ Ambil daftar role unik
$roleResult = mysqli_query($conn, "SELECT DISTINCT role FROM users");
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Data Pengguna - Petugas Lab</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
body {
    font-family: 'Poppins', sans-serif;
    background-color: #f4f7fb;
    margin: 0;
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */
.sidebar {
    width: 250px;
    height: 100vh;
    padding: 25px 20px;
    background: linear-gradient(180deg, #2C1810, #DAA520);
    position: fixed;
    color: #fff;
}
.sidebar a {
    display: flex;
    align-items: center;
    padding: 10px 15px;
    color: #e6e6e6;
    text-decoration: none;
    margin-bottom: 8px;
    border-radius: 8px;
    transition: 0.2s;
}
.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,0.18);
    color: #fff;
}

/* USER INFO */
.user-info {
    width: 100%;
    display: flex;
    align-items: center;    /* SEJARAHKAN VERTIKAL */
    padding: 6px 12px;
    gap: 10px;
}

.user-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid #fff;
}

.user-text {
    display: flex;
    flex-direction: column;
    justify-content: center; /* TEKS TENGAH VERTIKAL */
    line-height: 1.1;        /* BIAR TIDAK TERLALU JAUH */
}

.user-name {
    font-size: 0.95rem;
    font-weight: 600;
    color: #f9e79f;
}

.user-text small {
    font-size: 0.75rem;
    color: #fff;
}

.user-info-separator {
    width: 100%;
    height: 1px;
    background: rgba(255,255,255,0.4);
    margin: 15px 0;
}

/* Main content */
.main-content {
    margin-left: 250px;
    padding: 40px;
    flex: 1;
}
.section-title {
    font-weight: 700;
    color: #0d6efd;
    margin-bottom: 25px;
    border-bottom: 2px solid #e3e7ee;
    padding-bottom: 10px;
}
.table thead {
    background-color: #0d6efd;
    color: #fff;
}
.table tbody tr:hover {
    background-color: #eef4ff;
}
</style>
</head>
<body>

<!-- Sidebar -->
<div class="sidebar d-flex flex-column justify-content-start">

    <!-- User Info -->
    <div class="user-info">
        <img src="../../assets/icon/icon_admin.jpg"
            alt="Avatar"
            class="user-avatar">
    
        <div class="user-text">
            <h6 class="mb-0 fw-bold user-name"><?= $_SESSION['user']['nama'] ?></h6>
            <small>Admin Lab</small>
        </div>
    </div>
    <div class="user-info-separator"></div>

    <!-- Sidebar Menu -->
    <a href="dashboard_petugas.php" class="<?= basename($_SERVER['PHP_SELF'])=='dashboard_petugas.php'?'active':'' ?>">
        <i class="bi bi-house-door me-2"></i> Dashboard
    </a>
    <a href="konfirmasi_peminjaman.php" class="<?= basename($_SERVER['PHP_SELF'])=='konfirmasi_peminjaman.php'?'active':'' ?>">
        <i class="bi bi-list-check me-2"></i> Konfirmasi
    </a>
    <a href="data_pengguna.php" class="<?= basename($_SERVER['PHP_SELF'])=='data_pengguna.php'?'active':'' ?>">
        <i class="bi bi-people me-2"></i> Mahasiswa
    </a>
    <a href="daftar_alat.php" class="<?= basename($_SERVER['PHP_SELF'])=='daftar_alat.php'?'active':'' ?>">
        <i class="bi bi-box me-2"></i> Daftar Alat
    </a>
        <a href="rekap_peminjaman.php" class="<?= basename($_SERVER['PHP_SELF'])=='rekap_peminjaman.php'?'active':'' ?>">
        <i class="bi bi-bar-chart me-2"></i> Rekap
    </a>
    <a href="../../auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i> Logout</a>
</div>
<!-- Main Content -->
<div class="main-content">
  <h2 class="section-title">👥 Data Pengguna</h2>

  <!-- Form Pencarian -->
  <form method="GET" class="row g-3 mb-4">
    <div class="col-md-4">
      <input type="text" name="search" class="form-control" placeholder="Cari nama, NIM, jurusan, atau email..." value="<?= htmlspecialchars($search) ?>">
    </div>
    <div class="col-md-3">
      <select name="role" class="form-select">
        <option value="">Semua Role</option>
        <?php while ($r = mysqli_fetch_assoc($roleResult)): ?>
          <option value="<?= htmlspecialchars($r['role']) ?>" <?= $role == $r['role'] ? 'selected' : '' ?>>
            <?= htmlspecialchars(ucfirst($r['role'])) ?>
          </option>
        <?php endwhile; ?>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-primary w-100" type="submit">
        <i class="bi bi-search"></i> Cari
      </button>
    </div>
    <div class="col-md-3 text-end">
      <a href="data_pengguna.php" class="btn btn-secondary w-100">
        <i class="bi bi-arrow-repeat"></i> Reset
      </a>
    </div>
  </form>

  <!-- Tabel Data Pengguna -->
  <div class="table-responsive">
    <table class="table table-bordered align-middle text-center">
      <thead>
        <tr>
          <th>No</th>
          <th>Nama</th>
          <th>NIM</th>
          <th>Jurusan</th>
          <th>Email</th>
          <th>No HP</th>
          <th>Role</th>
          <th>Tanggal Daftar</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (mysqli_num_rows($result) > 0): ?>
          <?php $no = 1; while ($row = mysqli_fetch_assoc($result)): ?>
            <tr>
              <td><?= $no++ ?></td>
              <td><?= htmlspecialchars($row['nama']) ?></td>
              <td><?= htmlspecialchars($row['nim']) ?></td>
              <td><?= htmlspecialchars($row['jurusan'] ?? '-') ?></td>
              <td><?= htmlspecialchars($row['email']) ?></td>
              <td><?= htmlspecialchars($row['no_hp']) ?></td>
              <td><?= ucfirst(htmlspecialchars($row['role'])) ?></td>
              <td><?= htmlspecialchars($row['created_at'] ?? '-') ?></td>
              <td>
    <!-- Edit -->
    <button class="btn btn-sm btn-warning text-dark" 
            data-bs-toggle="modal" 
            data-bs-target="#editModal<?= $row['user_id'] ?>">
        <i class="bi bi-pencil-square"></i>
    </button>

    <!-- Detail -->
    <button class="btn btn-sm btn-info text-white" 
            data-bs-toggle="modal" 
            data-bs-target="#detailModal<?= $row['user_id'] ?>">
        <i class="bi bi-eye"></i>
    </button>

    <!-- Hapus -->
    <a href="?hapus=<?= $row['user_id'] ?>" 
       class="btn btn-sm btn-danger" 
       onclick="return confirm('Yakin ingin menghapus pengguna ini?')">
        <i class="bi bi-trash"></i>
    </a>
</td>

            </tr>

<!-- Modal Detail -->
<div class="modal fade" id="detailModal<?= $row['user_id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">

      <!-- HEADER GOLD THEME -->
      <div class="modal-header text-white"
           style="background: linear-gradient(180deg, #2C1810, #DAA520);">
        <h5 class="modal-title">Detail Pengguna</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>

      <!-- BODY -->
      <div class="modal-body text-start">
        <p><strong>Nama:</strong> <?= htmlspecialchars($row['nama']) ?></p>
        <p><strong>NIM:</strong> <?= htmlspecialchars($row['nim']) ?></p>
        <p><strong>Jurusan:</strong> <?= htmlspecialchars($row['jurusan'] ?? '-') ?></p>
        <p><strong>Email:</strong> <?= htmlspecialchars($row['email']) ?></p>
        <p><strong>No HP:</strong> <?= htmlspecialchars($row['no_hp']) ?></p>
        <p><strong>Role:</strong> <?= ucfirst(htmlspecialchars($row['role'])) ?></p>
        <p><strong>Tanggal Daftar:</strong> <?= htmlspecialchars($row['created_at'] ?? '-') ?></p>
      </div>

      <!-- FOOTER -->
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
      </div>

    </div>
  </div>
</div>

<!-- Modal Edit Pengguna -->
<div class="modal fade" id="editModal<?= $row['user_id'] ?>" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">

      <!-- HEADER GOLD THEME -->
      <div class="modal-header text-white"
           style="background: linear-gradient(180deg, #2C1810, #DAA520);">
        <h5 class="modal-title">Edit Pengguna</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>

      <form method="POST">
        <div class="modal-body text-start">

          <input type="hidden" name="user_id" value="<?= $row['user_id'] ?>">

          <div class="mb-3">
            <label class="fw-bold">Nama</label>
            <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($row['nama']) ?>" required>
          </div>

          <div class="mb-3">
            <label class="fw-bold">NIM</label>
            <input type="text" name="nim" class="form-control" value="<?= htmlspecialchars($row['nim']) ?>" required>
          </div>

          <div class="mb-3">
            <label class="fw-bold">Jurusan</label>
            <input type="text" name="jurusan" class="form-control" value="<?= htmlspecialchars($row['jurusan']) ?>">
          </div>

          <div class="mb-3">
            <label class="fw-bold">Email</label>
            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($row['email']) ?>" required>
          </div>

          <div class="mb-3">
            <label class="fw-bold">No HP</label>
            <input type="text" name="no_hp" class="form-control" value="<?= htmlspecialchars($row['no_hp']) ?>">
          </div>

          <div class="mb-3">
            <label class="fw-bold">Role</label>
            <select name="role" class="form-select" required>
              <option value="mahasiswa" <?= $row['role']=='mahasiswa'?'selected':'' ?>>Mahasiswa</option>
              <option value="petugas_lab" <?= $row['role']=='petugas_lab'?'selected':'' ?>>Petugas Lab</option>
              <option value="admin" <?= $row['role']=='admin'?'selected':'' ?>>Admin</option>
            </select>
          </div>

        </div>

        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
          <button class="btn btn-primary" name="update_user">Simpan</button>
        </div>
      </form>

    </div>
  </div>
</div>

          <?php endwhile; ?>
        <?php else: ?>
          <tr><td colspan="9" class="text-center text-muted">Tidak ada data pengguna.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
