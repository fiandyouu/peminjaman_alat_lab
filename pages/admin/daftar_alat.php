<?php
session_start();
include '../../config/database.php';

// ✅ Pastikan hanya petugas lab
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

$result = mysqli_query($conn, "SELECT * FROM equipment ORDER BY nama_alat ASC");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daftar Alat Laboratorium</title>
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

    .btn-primary i {
        margin-right: 6px;
    }

    .table thead {
        background-color: #0d6efd;
        color: #fff;
    }

    .table tbody tr:hover {
        background-color: #f1f5ff;
    }

    .table {
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    }

    .btn-sm {
        border-radius: 8px;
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
<!-- Main Content -->
<div class="main-content">
    <h2 class="section-title">🧰 Daftar Alat Laboratorium</h2>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <p class="text-muted mb-0">Berikut adalah daftar alat laboratorium yang terdaftar dalam sistem.</p>
        <a href="tambah_alat.php" class="btn btn-primary">
            <i class="bi bi-plus-circle"></i> Tambah Alat
        </a>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Alat</th>
                    <th>Kategori</th>
                    <th>Stok Awal</th>
                    <th>Stok Tersedia</th>
                    <th>Kondisi</th>
                    <th>Lokasi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $no = 1; while ($row = mysqli_fetch_assoc($result)) : ?>
                <tr>
                    <td><?= $no++ ?></td>
                    <td><?= htmlspecialchars($row['nama_alat']) ?></td>
                    <td><?= htmlspecialchars($row['kategori']) ?></td>
                    <td><?= htmlspecialchars($row['stok_total']) ?></td>
                    <td><?= htmlspecialchars($row['stok_tersedia']) ?></td>
                    <td>
                        <?php if ($row['kondisi'] == 'Baik'): ?>
                            <span class="badge bg-success">Baik</span>
                    
                        <?php elseif ($row['kondisi'] == 'Rusak'): ?>
                            <span class="badge bg-danger">Rusak</span>
                    
                        <?php elseif ($row['kondisi'] == 'Perbaikan'): ?>
                            <span class="badge bg-warning text-dark">Perbaikan</span>
                    
                        <?php elseif ($row['kondisi'] == 'Hilang'): ?>
                            <span class="badge bg-dark">Hilang</span>
                    
                        <?php elseif ($row['kondisi'] == 'Tidak Layak'): ?>
                            <span class="badge" style="background:#6f42c1; color:white;">Tidak Layak</span>
                    
                        <?php else: ?>
                            <span class="badge bg-secondary">Tidak Diketahui</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['lokasi']) ?></td>
                    <td>
                        <a href="edit_alat.php?id=<?= $row['equipment_id'] ?>" class="btn btn-sm btn-warning">
                            <i class="bi bi-pencil-square"></i>
                        </a>
                        <a href="hapus_alat.php?id=<?= $row['equipment_id'] ?>"
                            onclick="return confirm('Yakin ingin menghapus alat ini?')"
                            class="btn btn-sm btn-danger">
                            <i class="bi bi-trash"></i>
                        </a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
