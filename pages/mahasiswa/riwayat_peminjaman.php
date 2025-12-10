<?php 
session_start();

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    header("Location: ../../auth/login.php");
    exit;
}

$user = $_SESSION['user'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Riwayat Peminjaman - Mahasiswa</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* original styling kamu — tidak diubah */
body { font-family:'Poppins',sans-serif; background:#f4f7fb; margin:0; display:flex; min-height:100vh; }
.sidebar { width:250px; background:linear-gradient(135deg,#0d6efd,#42a5ff); color:#fff; padding:25px 20px; display:flex; flex-direction:column; position:fixed; height:100%; }
.sidebar a { display:flex; align-items:center; gap:10px; padding:12px 16px; color:#f1f5f9; text-decoration:none; border-radius:12px; margin-bottom:10px; font-weight:500; transition:all 0.25s; }
.sidebar a:hover, .sidebar a.active { background: rgba(255,255,255,0.2); transform:translateX(4px); }
.user-info { width:100%; display:flex; flex-direction:column; gap:2px; padding:6px 12px; }
.user-info .user-name { font-size:0.95rem; font-weight:600; color:#f9e79f; line-height:1.2; }
.user-info small { font-size:0.75rem; color:#fff; line-height:1.2; }
.user-info-separator { width:100%; height:1px; background:rgba(255,255,255,0.4); margin:15px 0; border-radius:2px; }
.main-content { margin-left:250px; padding:35px 45px; width:100%; display:flex; flex-direction:column; overflow:hidden; height:100vh; }
/* Welcome box */
.welcome-box {
  background: linear-gradient(135deg, #0d6efd, #42a5ff);
  padding: 28px;
  border-radius: 15px;
  color: white;
  margin-bottom: 30px;
  display: flex;
  flex-direction: column;
  gap: 15px;
  box-shadow: 0px 4px 14px rgba(0,0,0,0.15);
  text-align: center;
}
.welcome-header {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
}
.welcome-header h3 {
  margin: 0;
  font-weight: 700;
}
.welcome-box p {
  margin: 0;
  font-size: 1rem;
  line-height: 1.5;
  color: rgba(255, 255, 255, 0.95);
}

.filter-card {
    background: #fff;
    padding: 18px 20px;
    border-radius: 12px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 4px 10px rgba(0,0,0,0.05);
    margin-bottom: 20px;
}

.filter-label {
    font-size: 0.75rem;
    font-weight: 600;
    color: #4b5563;
    margin-bottom: 4px;
}

/* ====== TABEL PREMIUM ====== */
.table-premium {
    border-radius: 12px;
    overflow: hidden;
    background: #ffffff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.06);
}

/* header */
.table-premium thead {
    background: #0d6efd;
    color: white;
    font-size: 0.85rem;
}

.table-premium th {
    padding: 12px;
}

/* row */
.table-premium tbody tr {
    transition: 0.15s;
}

.table-premium tbody tr:hover {
    background: #f1f6ff;
}

/* petugas card */
.petugas-mini-table td {
    padding: 1px 4px;
    font-size: 0.78rem;
}

/* status badge */
.status-badge {
    padding: 6px 10px;
    border-radius: 8px;
    font-size: 0.78rem;
    font-weight: 600;
    display: inline-block;
}
/* ============================
   PREMIUM LOADING SKELETON
============================ */
.skeleton {
    background: linear-gradient(90deg, #f0f0f0 25%, #e6e6e6 50%, #f0f0f0 75%);
    background-size: 200% 100%;
    animation: skeleton-loading 1.4s ease infinite;
    border-radius: 8px;
}

@keyframes skeleton-loading {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
}

.skeleton-table-row {
    height: 52px;
    margin-bottom: 8px;
    border-radius: 6px;
}

.skeleton-badge {
    width: 40px;
    height: 18px;
}

.skeleton-text {
    height: 14px;
    width: 70%;
}

.skeleton-date {
    height: 12px;
    width: 50%;
}

</style>
</head>

<body>

<!-- SIDEBAR -->
<div class="sidebar d-flex flex-column justify-content-start">

<!-- User Info -->
<div class="user-info d-flex align-items-center gap-2">
    <img src="../../assets/icon/icon_mahasiswa.png" alt="Avatar"
        style="width:40px; height:40px; border-radius:50%; object-fit:cover; border:2px solid #fff;">
    <div>
    <h6 class="mb-0 fw-bold user-name"><?= $_SESSION['user']['nama'] ?></h6>
    <small class="text-white d-block"><?= $_SESSION['user']['nim'] ?> | <?= $_SESSION['user']['jurusan'] ?></small>
    </div>
</div>

<div class="user-info-separator"></div>

<!-- Sidebar Menu -->
<a href="dashboard_mahasiswa.php"
class="<?= basename($_SERVER['PHP_SELF'])=='dashboard_mahasiswa.php'?'active':'' ?>">
    <i class="bi bi-house-door me-2"></i> Dashboard
</a>

<a href="riwayat_peminjaman.php"
class="<?= basename($_SERVER['PHP_SELF'])=='riwayat_peminjaman.php'?'active':'' ?>">
    <i class="bi bi-clock-history me-2"></i> Riwayat
</a>

<a href="../../auth/logout.php">
    <i class="bi bi-box-arrow-right me-2"></i> Logout
</a>

</div>

<!-- MAIN -->
<div class="main-content">

<div class="welcome-box">
    <div class="welcome-header">
        <h3>Riwayat Peminjaman Alat Laboratorium📋</h3>
    </div>
    <p>
        Berikut daftar peminjaman alat laboratorium yang sudah Anda ajukan, 
        lengkap dengan status dan detailnya.
    </p>
</div>

    <!-- FILTER -->
    <div class="filter-card">
        <form id="filter-form" class="row g-3">

            <div class="col-md-3">
                <label class="filter-label">Cari Alat</label>
                <input type="text" name="search" id="search" class="form-control form-control-sm">
            </div>

            <div class="col-md-3">
                <label class="filter-label">Status</label>
                <select name="status" id="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="Pending">Pending</option>
                    <option value="Approved">Approved</option>
                    <option value="Borrowed">Borrowed</option>
                    <option value="Returned">Returned</option>
                    <option value="Rejected">Rejected</option>
                    <option value="Late">Late</option>
                </select>
            </div>

            <div class="col-md-3">
                <label class="filter-label">Mulai Tanggal</label>
                <input type="date" name="start_date" id="start_date" class="form-control form-control-sm">
            </div>

            <div class="col-md-3">
                <label class="filter-label">Sampai</label>
                <input type="date" name="end_date" id="end_date" class="form-control form-control-sm">
            </div>

        </form>
    </div>

    <!-- ⬇️ AJAX RESULT AREA -->
<!-- LOADING SKELETON -->
<div id="skeleton-loader" style="display:none;">
    <div class="table-premium p-3">
        <?php for ($i=0; $i<6; $i++): ?>
        <div class="d-flex justify-content-between align-items-center skeleton-table-row skeleton mb-3 px-3 py-2">
            <div class="skeleton skeleton-text"></div>
            <div class="skeleton skeleton-badge"></div>
            <div class="skeleton skeleton-text"></div>
            <div class="skeleton skeleton-date"></div>
            <div class="skeleton skeleton-date"></div>
            <div class="skeleton skeleton-text" style="width:80px;"></div>
        </div>
        <?php endfor; ?>
    </div>
</div>

<!-- AJAX result -->
<div id="result-container"></div>


</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- FILE AJAX -->
<script src="../../assets/js/riwayat.js"></script>

</body>
</html>