<?php
session_start();
include '../../config/database.php';
include '../../config/helper.php';

// ===============================
// 🔒 CEK ROLE
// ===============================
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    header("Location: ../../auth/login.php");
    exit;
}

$user_id = (int)$_SESSION['user']['user_id'];


// ===============================
// 🛒 HITUNG CART (AMAN)
// ===============================
$cartCount = 0;

$stmtCart = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(quantity), 0)
    FROM cart
    WHERE user_id = ?
");
mysqli_stmt_bind_param($stmtCart, "i", $user_id);
mysqli_stmt_execute($stmtCart);
mysqli_stmt_bind_result($stmtCart, $cartCount);
mysqli_stmt_fetch($stmtCart);
mysqli_stmt_close($stmtCart);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Mahasiswa</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">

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
  background: linear-gradient(135deg, #0d6efd, #42a5ff);
  color: #fff;
  padding: 25px 20px;
  display: flex;
  flex-direction: column;
  position: fixed;
  height: 100%;
}
.sidebar a {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px 16px;
  color: #f1f5f9;
  text-decoration: none;
  border-radius: 12px;
  margin-bottom: 10px;
  font-weight: 500;
  transition: all 0.25s;
}
.sidebar a:hover, .sidebar a.active {
  background: rgba(255, 255, 255, 0.2);
  transform: translateX(4px);
}

/* User info */
.user-info {
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 6px 12px;
}
.user-info .user-name {
  font-size: 0.95rem;
  font-weight: 600;
  color: #f9e79f;
  line-height: 1.2;
}
.user-info small {
  font-size: 0.75rem;
  color: #fff;
  line-height: 1.2;
}
/* Separator */
.user-info-separator {
  width: 100%;
  height: 1px;
  background: rgba(255,255,255,0.4);
  margin: 15px 0;
  border-radius: 2px;
}

/* MAIN CONTENT */
.main-content {
  margin-left: 250px;
  padding: 35px 45px;
  width: 100%;
  display: flex;
  flex-direction: column;
}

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
.welcome-name {
  color: #f9e79f;
  font-weight: 700;
}
.welcome-icon {
  font-size: 1.8rem;
}
.welcome-box p {
  margin: 0;
  font-size: 1rem;
  line-height: 1.5;
  color: rgba(255, 255, 255, 0.95);
}

/* H4 daftar alat */
.alat-title {
  text-align: center;
  font-weight: 700;
  font-size: 1.4rem;
  color: #0d6efd;
  margin-bottom: 18px;
  margin-top: 35px;
  position: relative;
  padding-bottom: 10px;
}
.alat-title::after {
  content: "";
  position: absolute;
  bottom: 0;
  left: 50%;
  transform: translateX(-50%);
  width: 90%;
  height: 3px;
  border-radius: 4px;
  background: linear-gradient(135deg, #0d6efd, #42a5ff);
}

/* Search bar */
.search-container {
  background: #fff;
  padding: 15px 20px;
  border-radius: 15px;
  box-shadow: 0 4px 14px rgba(0,0,0,0.05);
  display: flex;
  gap: 10px;
  position: sticky;
  top: 0;
  z-index: 10;
}
.search-box {
  flex: 1;
  display: flex;
  align-items: center;
  border: 2px solid #dfe6ee;
  border-radius: 10px;
  padding-left: 10px;
}
.search-box input {
  border: none;
  outline: none;
  width: 100%;
  padding: 10px;
}
.select-kategori {
  width: 180px;
  border-radius: 10px;
  border: 2px solid #dfe6ee;
  padding: 10px;
}

/* Card container */
.card-container-scroll {
  max-height: 70vh;
  overflow-y: auto;
  overflow-x: hidden;
  padding-right: 10px;
}
.card-container-scroll::-webkit-scrollbar {
  width: 8px;
}
.card-container-scroll::-webkit-scrollbar-thumb {
  background-color: rgba(0,0,0,0.2);
  border-radius: 4px;
}
.card-container-scroll::-webkit-scrollbar-track {
  background: transparent;
}
.equipment-card {
  border: none;
  border-radius: 14px;
  overflow: hidden;
  transition: 0.25s ease;
  background-color: #ffffff; /* Warna card lebih terang dari background */
  box-shadow: 0 4px 12px rgba(0,0,0,0.08); /* shadow lembut */
}
.equipment-card:hover {
  transform: translateY(-6px);
  box-shadow: 0 10px 25px rgba(0,0,0,0.12); /* shadow lebih tegas saat hover */
}
.img-container {
  height: 170px;
  overflow: hidden;
  border-bottom: 1px solid #f1f1f1;
}
.img-container img {
  width: 100%;
  height: auto;
  max-height: 170px;
  object-fit: contain;
}

.card-title {
  font-weight: 700;
  font-size: 1.1rem;
}
/* ============================================
  🔵 TOMBOL PINJAM (FINAL MERGE)
============================================ */
.btn-pinjam {
  position: relative;
  border: none;
  background: linear-gradient(135deg, #0d6efd, #42a5ff);
  color: white;
  padding: 10px 0;
  border-radius: 10px;
  font-weight: 600;
  overflow: hidden;
  z-index: 1;
}

/* Layer dasar */
.btn-pinjam::before {
  content: "";
  position: absolute;
  inset: 0;
  background: #0d6efd;
  z-index: -2;
}

/* Layer animasi hover */
.btn-pinjam::after {
  content: "";
  position: absolute;
  inset: 0;
  background: linear-gradient(135deg, #0d6efd, #42a5ff);
  opacity: 0;
  z-index: -1;
  transition: opacity 0.45s ease;
}

.btn-pinjam:hover:not(.disabled) {
  transform: scale(1.03);
  color: white;
}

.btn-pinjam:hover::after {
  opacity: 1;
}

/* DISABLED (warna harus sama seperti cart) */
.btn-pinjam.disabled {
  background: #999 !important;
  opacity: 0.7 !important;
  color: white !important;
  pointer-events: none;
}

/* ❗ WAJIB: matikan pseudo-element dan hover */
.btn-pinjam.disabled::before,
.btn-pinjam.disabled::after {
  display: none !important;
}

.btn-pinjam.disabled:hover {
  transform: none !important;
}

/* ============================================
  🟠 TOMBOL CART (FINAL MERGE)
============================================ */
.btn-cart {
  width: 48px;
  height: 48px;
  border-radius: 10px;
  border: none;
  background: #FFA500;
  color: white;
  font-size: 1.2rem;
  font-weight: bold;
  transition: 0.25s ease;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* Hover */
.btn-cart:hover {
  background: #ff8c00;
  transform: scale(1.05);
}

/* Disabled */
.btn-cart.disabled {
  background: #999 !important;
  opacity: 0.7 !important;
  cursor: not-allowed;
  pointer-events: none;   /* WAJIB */
}

.blocked-cart {
    background: #999 !important;
    opacity: 0.7 !important;
    cursor: not-allowed !important;
}
/* Skeleton Loader */
.skeleton {
    background: linear-gradient(90deg, #f0f0f0 25%, #e3e3e3 50%, #f0f0f0 75%);
    animation: skeleton-loading 1.4s infinite;
    background-size: 200% 100%;
    border-radius: 12px;
}

@keyframes skeleton-loading {
    0% { background-position: 200% 0; }
    100% { background-position: -200% 0; }
}
</style>
</head>
<body>
<!-- =============================== -->
<!-- SIDEBAR TIDAK DIUBAH           -->
<!-- =============================== -->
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

<!-- =============================== -->
<!-- MAIN CONTENT                    -->
<!-- =============================== -->
<div class="main-content">

    <div class="welcome-box">
        <div class="welcome-header">
            <h3>Selamat Datang, 
                <span class="welcome-name"><?= $_SESSION['user']['nama']; ?></span>!
            </h3>
            <div class="welcome-icon">🎓</div>
        </div>
        <p>
          Anda berada di dashboard <strong>Sistem Peminjaman Alat Laboratorium Teknik Informatika</strong>.<br>
          Kelola peminjaman alat laboratorium dengan mudah, cepat, dan aman.
        </p>
    </div>

    <h4 class="alat-title">📚 Daftar Alat Laboratorium</h4>

    <!-- =============================== -->
    <!-- SEARCH BAR (TIDAK DIUBAH UI)   -->
    <!-- =============================== -->
    <div class="search-container mb-4">
        <div class="search-box">
            <input type="text" id="searchInput" placeholder="Cari alat...">
        </div>

        <select class="select-kategori" id="kategoriFilter">
            <option value="">Semua Kategori</option>
            <option value="Elektronika Dasar">Elektronika Dasar</option>
            <option value="Komputer Mini">Komputer Mini</option>
            <option value="Alat Ukur">Alat Ukur</option>
            <option value="Perangkat Eksperimen">Perangkat Eksperimen</option>
            <option value="Aksesoris">Aksesoris</option>
            <option value="Networking">Networking</option>
            <option value="Elektronika">Elektronika</option>
            <option value="Eksperimen">Eksperimen</option>
        </select>

        <!-- CART TETAP SAMA -->
        <a href="cart.php" class="d-flex align-items-center px-3 position-relative"
           style="height:45px; border-radius:12px; background:linear-gradient(135deg,#0d6efd,#42a5ff); color:white;">
            <svg width="22" height="22" fill="none" stroke="white" stroke-width="2">
                <circle cx="9" cy="21" r="1"/>
                <circle cx="20" cy="21" r="1"/>
                <path d="M1 1h4l2.7 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/>
            </svg>

            <?php if ($cartCount > 0): ?>
<span style="
    position:absolute;
    top:-10px;
    right:-10px;
    background:#ff3b30;
    color:white;
    width:22px;
    height:22px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:0.75rem;
    font-weight:700;
    border-radius:50%;
    box-shadow:0 2px 6px rgba(0,0,0,0.25);
">
    <?= $cartCount ?>
</span>

            <?php endif; ?>
        </a>
    </div>


    <!-- =============================== -->
    <!--  🔥 AJAX LOADER CONTAINER     -->
    <!-- =============================== -->
    <div class="card-container-scroll">
        <div id="alat-container" class="row g-4">
            <!-- AJAX akan isi dengan card alat -->
        </div>
    </div>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<!-- FILE AJAX -->
<script src="../../assets/js/dashboard.js"></script>

</body>
</html>