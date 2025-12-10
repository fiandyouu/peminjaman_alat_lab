<?php
session_start();
include '../../config/database.php';
include '../../config/helper.php';

// ==========================
// AUTO UPDATE STATUS TERLAMBAT
// ==========================
$now = date("Y-m-d H:i:s");

// loan yang seharusnya sudah kembali
$qLate = mysqli_query($conn, "
    SELECT loan_id 
    FROM loan
    WHERE status='Borrowed'
      AND waktu_kembali < '$now'
");

while ($row = mysqli_fetch_assoc($qLate)) {
    $loan_id = $row['loan_id'];

    mysqli_query($conn, "
        UPDATE loan SET
            status='Late',
            is_late=1,
            late_at='$now'
        WHERE loan_id=$loan_id
    ");
}



// Cek role petugas lab
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

// Statistik dasar
$total_alat = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM equipment"))['total'] ?? 0);
$permintaan_pending = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM loan_requests WHERE status = 'Pending'"))['total'] ?? 0);
$total_mahasiswa = (int) (mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'mahasiswa'"))['total'] ?? 0);

$alat_dipinjam = (int) (mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COALESCE(SUM(ld.quantity),0) AS total
    FROM loan l
    JOIN loan_detail ld ON l.loan_id = ld.loan_id
    WHERE l.status = 'Borrowed'
"))['total'] ?? 0);

// ===== tambahan: hitung rusak & hilang DI SINI (pastikan tersedia sebelum HTML) =====
$alat_rusak = (int) (mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM equipment WHERE kondisi='Rusak'"
))['total'] ?? 0);

$alat_hilang = (int) (mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT COUNT(*) AS total FROM equipment WHERE kondisi='Hilang'"
))['total'] ?? 0);
// ==================================================================================
// WHERE lr.status NOT IN ('Returned', 'Rejected') ini nnti taruh dibawah jika disembunyikan
// sekarang query list terbaru
$latest_loans = mysqli_query($conn, "
SELECT 
    lr.request_id,
    u.nama AS nama_mahasiswa,
    u.nim,
    lr.keterangan,
    lr.created_at,
    lr.status AS request_status,

    (
        SELECT l.status 
        FROM loan l
        WHERE l.request_id = lr.request_id
        ORDER BY l.loan_id DESC
        LIMIT 1
    ) AS loan_status

FROM loan_requests lr
JOIN users u ON lr.user_id = u.user_id
GROUP BY lr.request_id
ORDER BY lr.request_id DESC
LIMIT 6
");



$statusColors = [
    'Pending' => '#f1c40f',
    'Approved' => '#3FA7FF',
    'Borrowed' => '#6C63FF',
    'Returned' => '#2ECC71',
    'Rejected' => '#7f8c8d',
    'Late'     => '#C0392B'
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Dashboard Petugas Lab</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root { --primary: #5a189a; }

body {
    font-family: 'Poppins', sans-serif;
    background: #f4f7fb;
    margin: 0;
    display: flex;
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

/* MAIN CONTENT */
.main-content {
    margin-left: 250px;
    padding: 35px;
    width: 100%;
}

/* CARDS */
.card-summary {
    border: none;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.06);
    transition: 0.25s;
}
.card-summary:hover {
    transform: translateY(-6px);
    box-shadow: 0 7px 20px rgba(0,0,0,0.15);
}
.stats-row {
    padding: 4px 2px;
}

.stat-box {
    padding: 8px 14px;
    background: rgba(255,255,255,0.6);
    backdrop-filter: blur(6px);
    border-radius: 10px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
    transition: 0.2s;
    cursor: default;
}

.stat-box:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.12);
}

.stat-box i {
    font-size: 1.4rem;
}

.stat-value {
    font-size: 1.1rem;
    font-weight: 600;
    margin-top: -2px;
}

.stat-label {
    color: #6c757d;
    font-size: 0.75rem;
    letter-spacing: 0.3px;
}

/* TABLE */
.table thead {
    background: var(--primary);
    color: #fff;
}
.status-badge {
    display: inline-block;
    min-width: 90px;
    text-align: center;
    padding: 6px 12px;
    border-radius: 10px;
    font-size: 0.85rem;
    font-weight: 600;
    color: #fff;
}

.rotate {
    transform: rotate(180deg);
    transition: 0.2s;
}
.keterangan-text {
    display: inline-block;
    max-width: 180px;       /* sesuaikan lebar kolom */
    white-space: nowrap;    /* tetap satu baris */
    overflow: hidden;       /* sembunyikan sisa teks */
    text-overflow: ellipsis; /* tampilkan ... di akhir */
    vertical-align: middle;
}
.mini-stat {
    background: #fff;
    padding: 8px 14px;
    border-radius: 8px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.07);
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.95rem;
    transition: 0.2s;
}

.mini-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.12);
}

.mini-stat span {
    font-weight: 600;
}

.mini-stat small {
    font-size: 0.75rem;
    color: #6c757d;
    font-weight: normal;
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

<!-- MAIN CONTENT -->
<div class="main-content">

    <h2 class="mb-4">📊 Dashboard Petugas</h2>

    <!-- 4 Cards -->
    <div class="row g-4 mb-5">

    <!-- PERMINTAAN MASUK (Pending) -->
    <div class="col-md-3">
        <a href="konfirmasi_peminjaman.php?filter=Pending" class="text-dark text-decoration-none">
            <div class="card card-summary p-3 text-center" style="border-left: 6px solid #DAA520;">
                <i class="bi bi-hourglass-split fs-3 text-warning mb-2"></i>
                <h6>Permintaan Masuk</h6>
                <h3><?= $permintaan_pending ?></h3>
            </div>
        </a>
    </div>

    <!-- SUDAH DISETUJUI (Approved) -->
    <div class="col-md-3">
        <a href="konfirmasi_peminjaman.php?filter=Approved" class="text-dark text-decoration-none">
            <div class="card card-summary p-3 text-center" style="border-left: 6px solid #DAA520;">
                <i class="bi bi-check2-square fs-3 text-primary mb-2"></i>
                <h6>Menunggu Diambil</h6>
                <h3>
                    <?php 
                        echo mysqli_fetch_assoc(mysqli_query(
                            $conn, "SELECT COUNT(*) AS total FROM loan_requests WHERE status='Approved'"
                        ))['total'];
                    ?>
                </h3>
            </div>
        </a>
    </div>

    <!-- SEDANG DIPINJAM (Borrowed) -->
    <div class="col-md-3">
        <a href="konfirmasi_peminjaman.php?filter=Borrowed" class="text-dark text-decoration-none">
            <div class="card card-summary p-3 text-center" style="border-left: 6px solid #DAA520;">
                <i class="bi bi-arrow-left-right fs-3 text-success mb-2"></i>
                <h6>Alat Sedang Dipinjam (item)</h6>
                <h3>
                    <?= $alat_dipinjam ?>
                </h3>
            </div>
        </a>
    </div>

    <!-- TERLAMBAT MENGEMBALIKAN (Late) -->
    <div class="col-md-3">
        <a href="konfirmasi_peminjaman.php?filter=Late" class="text-dark text-decoration-none">
            <div class="card card-summary p-3 text-center" style="border-left: 6px solid #DAA520;">
                <i class="bi bi-exclamation-triangle fs-3 text-danger mb-2"></i>
                <h6>Terlambat</h6>
                <h3>
                    <?php 
                        echo mysqli_fetch_assoc(mysqli_query(
                            $conn, "SELECT COUNT(*) AS total FROM loan WHERE status='Late'"
                        ))['total'];
                    ?>
                </h3>
            </div>
        </a>
    </div>

</div>
    <h4 class="mb-3">📋 Peminjaman Aktif Mahasiswa</h4>
    
    <?php if (mysqli_num_rows($latest_loans) > 0): ?>
        <table class="table table-bordered align-middle">
            <thead class="table-primary text-center">
                <tr style="text-align: center;">
                    <th>No</th>
                    <th>Nama Mahasiswa</th>
                    <th>NIM</th>
                    <th>Detail Item</th>
                    <th>Keterangan</th>
                    <th>Dibuat Pada</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
<?php 
$no=1; 
while ($row = mysqli_fetch_assoc($latest_loans)): 

$acc_id = "items_" . $row['request_id'];

// Jika loan_status NULL → fallback ke status request (Pending/Approved/Rejected)
$status = $row['loan_status'] ?: $row['request_status'];
// ambil detail item
$items = mysqli_query($conn, "
    SELECT lri.quantity, e.nama_alat
    FROM loan_request_items lri
    JOIN equipment e ON lri.equipment_id = e.equipment_id
    WHERE lri.request_id = {$row['request_id']}
");

$total_qty = 0;
$item_list = "";
while ($i = mysqli_fetch_assoc($items)) {
    $item_list .= "<li>".htmlspecialchars($i['nama_alat'])." — ".$i['quantity']." pcs</li>";
    $total_qty += $i['quantity'];
}
?>
<tr style="text-align: center;">
    <td><?= $no++ ?></td>
    <td><?= htmlspecialchars($row['nama_mahasiswa']) ?></td>
    <td><?= $row['nim'] ?></td>
<td>
    <div class="d-flex justify-content-center">
        <button class="btn btn-outline-primary btn-sm d-flex align-items-center gap-2"
                data-bs-toggle="collapse" 
                data-bs-target="#<?= $acc_id ?>"
                aria-expanded="false">
            <i class="bi bi-list-ul"></i>
            <?= $total_qty ?> Item
            <i class="bi bi-chevron-down toggle-icon"></i>
        </button>
    </div>
</td>

<td class="text-center">
    <span class="keterangan-text"
        title="<?= htmlspecialchars($row['keterangan']) ?>">
        <?= !empty($row['keterangan']) ? htmlspecialchars($row['keterangan']) : "<em>-</em>" ?>
    </span>
</td>
    <td><?= date('d M Y H:i', strtotime($row['created_at'])) ?></td>
    
<td>
    <span class="status-badge"
        style="background:<?= $statusColors[$status] ?? '#6c757d' ?>">
        <?= htmlspecialchars($status) ?>
    </span>
</td>

</tr>
<tr class="collapse bg-light" id="<?= $acc_id ?>">
    <td colspan="10" class="p-3">
        <h6 class="fw-bold mb-2">Detail Alat:</h6>
        <ul class="mb-0">
            <?= $item_list?>
        </ul>
    </td>
</tr>

                <?php endwhile; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="alert alert-info">Tidak ada peminjaman aktif saat ini.</div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>