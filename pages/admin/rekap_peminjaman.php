<?php
session_start();
include '../../config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

// Ambil filter tanggal
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date   = isset($_GET['end_date']) ? $_GET['end_date'] : '';

$query = "
    SELECT 
        lr.request_id,
        lr.waktu_pinjam,
        lr.waktu_kembali,
        lr.status,
        u.nama AS nama_mahasiswa,
        u.nim,
        u.jurusan,
        (
            SELECT GROUP_CONCAT(e.nama_alat SEPARATOR ', ')
            FROM loan_request_items lri
            JOIN equipment e ON e.equipment_id = lri.equipment_id
            WHERE lri.request_id = lr.request_id
        ) AS daftar_alat,
        (
            SELECT SUM(lri.quantity)
            FROM loan_request_items lri
            WHERE lri.request_id = lr.request_id
        ) AS total_qty
    FROM loan_requests lr
    JOIN users u ON lr.user_id = u.user_id
    WHERE 1=1
";

// Tambahkan kondisi jika filter digunakan
if ($start_date != "") {
    $query .= " AND DATE(lr.waktu_pinjam) >= '$start_date' ";
}
if ($end_date != "") {
    $query .= " AND DATE(lr.waktu_pinjam) <= '$end_date' ";
}

$query .= " ORDER BY lr.waktu_pinjam DESC";


$result = mysqli_query($conn, $query);

if (!$result) {
    die("SQL ERROR: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Rekap Peminjaman - Petugas Lab</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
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
.status-badge {
  padding: 6px 12px;
  border-radius: 10px;
  font-size: 0.8rem;
  font-weight: 500;
}
.status-Approved { background-color: #2ecc71; color: #fff; }
.status-Borrowed { background-color: #6C63FF; color: #fff; }
.status-Returned { background-color: #2ECC71; color: #fff; }
.status-Rejected { background-color: #e74c3c; color: #fff; }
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
    <a href="dashboard_admin.php" class="<?= basename($_SERVER['PHP_SELF'])=='dashboard_admin.php'?'active':'' ?>">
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
<div class="main-content">
    <h2 class="section-title">📊 Rekap Peminjaman Barang Laboratorium</h2>

    <!-- Filter Tanggal -->
<form method="GET" class="row g-3 mb-4">
    <div class="col-md-4">
        <label class="fw-bold">Dari Tanggal</label>
        <input type="date" name="start_date" class="form-control"
               value="<?= isset($_GET['start_date']) ? $_GET['start_date'] : '' ?>">
    </div>

    <div class="col-md-4">
        <label class="fw-bold">Sampai Tanggal</label>
        <input type="date" name="end_date" class="form-control"
               value="<?= isset($_GET['end_date']) ? $_GET['end_date'] : '' ?>">
    </div>

    <div class="col-md-2 d-flex align-items-end">
        <button class="btn btn-primary w-100">
            <i class="bi bi-search"></i> Filter
        </button>
    </div>

    <div class="col-md-2 d-flex align-items-end">
        <a href="rekap_peminjaman.php" class="btn btn-secondary w-100">
            <i class="bi bi-arrow-repeat"></i> Reset
        </a>
    </div>
</form>

<?php if (mysqli_num_rows($result) > 0): ?>

<div class="mb-3 text-end">
    <button class="btn btn-success btn-sm">
        <i class="bi bi-file-earmark-excel"></i> Export Excel
    </button>
    <button class="btn btn-danger btn-sm">
        <i class="bi bi-file-earmark-pdf"></i> Export PDF
    </button>
</div>

<div class="table-responsive">
<table class="table table-bordered align-middle text-center">
    <thead class="table-primary">
        <tr>
            <th>No</th>
            <th>Mahasiswa</th>
            <th>NIM</th>
            <th>Jurusan</th>
            <th>Alat Dipinjam</th>
            <th>Total Item</th>
            <th>Pinjam</th>
            <th>Kembali</th>
            <th>Status</th>
        </tr>
    </thead>

    <tbody>
    <?php 
    $no = 1;
    while($row = mysqli_fetch_assoc($result)):

        // Query multi item setiap request
        $items = mysqli_query($conn,"
            SELECT lri.quantity, e.nama_alat
            FROM loan_request_items lri
            JOIN equipment e ON lri.equipment_id=e.equipment_id
            WHERE lri.request_id={$row['request_id']}
        ");

        $item_list = "";
        $total_qty = 0;

        while($i = mysqli_fetch_assoc($items)) {
            $item_list .= "<li>{$i['nama_alat']} — {$i['quantity']} pcs</li>";
            $total_qty += $i['quantity'];
        }

    ?>
    <tr>
        <td><?= $no++ ?></td>
        <td><?= htmlspecialchars($row['nama_mahasiswa']) ?></td>
        <td><?= htmlspecialchars($row['nim']) ?></td>
        <td><?= htmlspecialchars($row['jurusan']) ?></td>

        <td class="text-start">
            <ul class="mb-0">
                <?= $item_list ?>
            </ul>
        </td>

        <td><b><?= $total_qty ?></b></td>

        <td>
            <?= date('d M Y', strtotime($row['waktu_pinjam'])) ?><br>
            <small><?= date('H:i', strtotime($row['waktu_pinjam'])) ?></small>
        </td>

        <td>
            <?= date('d M Y', strtotime($row['waktu_kembali'])) ?><br>
            <small><?= date('H:i', strtotime($row['waktu_kembali'])) ?></small>
        </td>

        <td>
            <span class="status-badge status-<?= $row['status'] ?>">
                <?= $row['status'] ?>
            </span>
        </td>
    </tr>

    <?php endwhile; ?>
    </tbody>
</table>
</div>

<?php else: ?>

<div class="alert alert-info">Belum ada data peminjaman yang tercatat.</div>

<?php endif; ?>

</body>
</html>
