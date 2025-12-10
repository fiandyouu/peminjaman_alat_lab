<?php 
session_start();
include '../../config/database.php';
include '../../config/helper.php';

// ====================== CEK LOGIN ======================
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    header("Location: ../../auth/login.php");
    exit;
}

$user = $_SESSION['user'];
$user_id = (int)$user['user_id'];

// ====================== AMBIL SEMUA CART USER ======================
$stmtCart = mysqli_prepare($conn, "
    SELECT 
        c.cart_id,
        c.equipment_id,
        c.quantity,
        e.nama_alat,
        e.kategori,
        e.kondisi,
        e.stok_tersedia,
        e.max_pinjam
    FROM cart c
    JOIN equipment e ON e.equipment_id = c.equipment_id
    WHERE c.user_id = ?
    ORDER BY c.cart_id ASC
");
mysqli_stmt_bind_param($stmtCart, "i", $user_id);
mysqli_stmt_execute($stmtCart);
$resCart = mysqli_stmt_get_result($stmtCart);
$cartItems = mysqli_fetch_all($resCart, MYSQLI_ASSOC);
mysqli_stmt_close($stmtCart);

// Jika cart kosong → kembali
if (empty($cartItems)) {
    header("Location: cart.php?error=empty");
    exit;
}

// ====================== HITUNG STOK REALTIME UNTUK SETIAP ITEM ======================
foreach ($cartItems as $k => $item) {

    $eid = (int)$item['equipment_id'];

    // Hitung stok dipinjam realtime
    $stmtDip = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(ld.quantity), 0)
        FROM loan_detail ld
        JOIN loan l ON ld.loan_id = l.loan_id
        WHERE ld.equipment_id = ? AND l.status = 'Borrowed'
    ");
    mysqli_stmt_bind_param($stmtDip, "i", $eid);
    mysqli_stmt_execute($stmtDip);
    $resDip = mysqli_stmt_get_result($stmtDip);
    $dip = (int)mysqli_fetch_row($resDip)[0];
    mysqli_stmt_close($stmtDip);

    $tersedia = (int)$item['stok_tersedia'] - $dip;

    // Simpan untuk tampilan
    $cartItems[$k]['tersedia'] = $tersedia;

    // Validasi awal
    if ($tersedia < $item['quantity']) {
        echo "<script>
                alert('Stok alat {$item['nama_alat']} tidak mencukupi! Stok berubah realtime.');
                window.location='cart.php';
            </script>";
        exit;
    }
}

date_default_timezone_set('Asia/Jakarta');
$now = date('Y-m-d\TH:i');

// ====================== SUBMIT MULTI-ITEM ======================
if (isset($_POST['submit'])) {

    $keterangan  = trim($_POST['keterangan'] ?? '');
    $kembali_dt  = $_POST['kembali_datetime'] ?? '';

    if ($keterangan === '') {
        echo "<script>alert('Keterangan wajib diisi!'); history.back();</script>";
        exit;
    }

    $waktu_pinjam  = date('Y-m-d H:i');
    $waktu_kembali = date('Y-m-d H:i', strtotime($kembali_dt));

    if (strtotime($waktu_kembali) <= strtotime($waktu_pinjam)) {
        echo "<script>alert('Tanggal kembali harus lebih besar dari tanggal pinjam!');history.back();</script>";
        exit;
    }

    // MULAI TRANSAKSI
    mysqli_begin_transaction($conn);

    try {

        // ====================== VALIDASI ULANG SEMUA ITEM ======================
        foreach ($cartItems as $item) {
            $eid = (int)$item['equipment_id'];
            $qty = (int)$item['quantity'];

            // Lock row
            $lockSQL = "SELECT stok_tersedia FROM equipment WHERE equipment_id = " . intval($eid) . " FOR UPDATE";
            $lockRes = mysqli_query($conn, $lockSQL);
            if (!$lockRes) throw new Exception("Gagal lock equipment");

            $stokBase = (int)mysqli_fetch_assoc($lockRes)['stok_tersedia'];

            // Hitung dipinjam sekarang
            $stmtDip = mysqli_prepare($conn, "
                SELECT COALESCE(SUM(ld.quantity), 0)
                FROM loan_detail ld
                JOIN loan l ON ld.loan_id = l.loan_id
                WHERE ld.equipment_id = ? AND l.status = 'Borrowed'
            ");
            mysqli_stmt_bind_param($stmtDip, "i", $eid);
            mysqli_stmt_execute($stmtDip);
            $resDip = mysqli_stmt_get_result($stmtDip);
            $dip = (int)mysqli_fetch_row($resDip)[0];
            mysqli_stmt_close($stmtDip);

            $tersediaFinal = $stokBase - $dip;

            if ($tersediaFinal < $qty) {
                mysqli_rollback($conn);
                echo "<script>
                        alert('Stok {$item['nama_alat']} tidak mencukupi saat ini.');
                        window.location='cart.php';
                      </script>";
                exit;
            }

            // Validasi max_pinjam
            if ($qty > $item['max_pinjam']) {
                mysqli_rollback($conn);
                echo "<script>
                        alert('Jumlah untuk {$item['nama_alat']} melebihi batas maksimal!');
                        history.back();
                      </script>";
                exit;
            }
        }

        // ====================== INSERT HEADER loan_requests ======================
        $sqlReq = "
            INSERT INTO loan_requests (user_id, keterangan, waktu_pinjam, waktu_kembali, status, created_at)
            VALUES (?, ?, ?, ?, 'Pending', NOW())
        ";

        $stmtReq = mysqli_prepare($conn, $sqlReq);
        mysqli_stmt_bind_param($stmtReq, "isss", $user_id, $keterangan, $waktu_pinjam, $waktu_kembali);

        if (!mysqli_stmt_execute($stmtReq)) {
            throw new Exception("Gagal insert loan_requests");
        }

        $request_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmtReq);

        // ====================== INSERT SEMUA ITEM ======================
        $stmtItem = mysqli_prepare($conn, "
            INSERT INTO loan_request_items (request_id, equipment_id, quantity)
            VALUES (?, ?, ?)
        ");

        foreach ($cartItems as $item) {
            $eid = (int)$item['equipment_id'];
            $qty = (int)$item['quantity'];

            mysqli_stmt_bind_param($stmtItem, "iii", $request_id, $eid, $qty);
            mysqli_stmt_execute($stmtItem);
        }
        mysqli_stmt_close($stmtItem);

        // ====================== HAPUS CART ======================
        $stmtDel = mysqli_prepare($conn, "DELETE FROM cart WHERE user_id = ?");
        mysqli_stmt_bind_param($stmtDel, "i", $user_id);
        mysqli_stmt_execute($stmtDel);
        mysqli_stmt_close($stmtDel);

        // ====================== LOG AKTIVITAS ======================
        log_activity($conn, $user_id, "Mengajukan multi-item request_id={$request_id}");

        // ====================== COMMIT ======================
        mysqli_commit($conn);

        echo "<script>
                alert('Pengajuan peminjaman berhasil dikirim!');
                window.location='riwayat_peminjaman.php';
              </script>";
        exit;

    } catch (Exception $e) {
        mysqli_rollback($conn);
        error_log("Error ajukan_multi: " . $e->getMessage());

        echo "<script>
                alert('Terjadi kesalahan saat pengajuan. Silakan coba lagi.');
                history.back();
              </script>";
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Checkout Keranjang</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">

<style>
body {
    background:#f9fafb;
    font-family:'Poppins',sans-serif;
}
.container {
    max-width:700px;
    margin-top:40px;
}

.form-section {
    background:#fff;
    padding:25px 30px;
    border-radius:12px;
    border:1px solid #e5e7eb;
    box-shadow:0 4px 10px rgba(0,0,0,0.05);
}
.section-title {
    font-weight:600;
    margin-top:15px;
    color:#0d6efd;
}
.alert-item {
    padding:10px 12px;
    border-radius:8px;
    background:rgba(13,110,253,0.03);
    margin-bottom:8px;
}
.alert-item h6 {
    margin:0 0 6px 0;
    font-size:1rem;
    font-weight:700;
}
.alert-item .meta {
    font-size:0.95rem;
    color:#0b5ed7;
}
.small-muted {
    color:#6b7280;
    font-size:0.9rem;
}

/* 🔙 Tombol kembali floating */
.btn-back {
    position: fixed;
    top: 25px;
    left: 25px;
    background:linear-gradient(135deg,#0d6efd,#42a5ff);
    color:white;
    padding:10px 16px;
    border-radius:12px;
    font-weight:600;
    text-decoration:none;
    box-shadow:0 4px 12px rgba(0,0,0,0.12);
    transition:0.25s;
    z-index:999;
}
.btn-back:hover { transform:scale(1.03); }

</style>

<script>
function goBack() {
    if (document.referrer) {
        history.back();
    } else {
        window.location.href = 'cart.php';
    }
}
</script>

</head>

<body>

<a href="cart.php" class="btn-back d-inline-flex align-items-center">
    <svg width="20" height="20" stroke="white" fill="none" stroke-width="2"
         style="margin-right:8px;">
      <polyline points="15 18 9 12 15 6"></polyline>
    </svg>
    Kembali ke Keranjang
</a>

<div class="container">

<!-- ====================== ALERT INFO ====================== -->
<?php if (!empty($cartItems)): ?>
    <div class="alert alert-info py-3 px-3 text">
        <strong class="w-100 d-block text-center">📦 Alat Yang Akan Dipinjam:</strong>

<?php foreach ($cartItems as $index => $item): ?>
    <div class="alert-item">

        <h6><?= ($index + 1) . '. ' . htmlspecialchars($item['nama_alat']); ?></h6>

        <div class="meta d-flex flex-wrap gap-2">
            <span>Tersedia: <strong><?= $item['tersedia']; ?></strong></span>
            <span>| Maks: <strong><?= $item['max_pinjam']; ?> pcs</strong></span>
            <span>| Dipinjam: <strong><?= $item['quantity']; ?> pcs</strong></span>
        </div>

        <div class="small-muted mt-1">
            <?= htmlspecialchars($item['kategori']); ?> |
            <?= htmlspecialchars($item['kondisi']); ?>
        </div>

    </div>
<?php endforeach; ?>


    </div>
<?php endif; ?>

<!-- ====================== FORM ====================== -->
<div class="form-section">
    <h2 class="text-center">Form <b>Multi-Item</b></h2>

    <form method="POST">

        <!-- A. Data Mahasiswa -->
        <p class="section-title">A. Data Peminjam (Mahasiswa)</p>

        <div class="mb-3">
            <label>Nama Lengkap</label>
            <input type="text" class="form-control" value="<?= $user['nama']; ?>" readonly>
        </div>

        <div class="mb-3">
            <label>NIM</label>
            <input type="text" class="form-control" value="<?= $user['nim']; ?>" readonly>
        </div>

        <div class="mb-3">
            <label>Jurusan</label>
            <input type="text" class="form-control" value="<?= $user['jurusan']; ?>" readonly>
        </div>

        <!-- B. Keperluan -->
        <p class="section-title">B. Keperluan Peminjaman</p>

        <div class="mb-3">
            <label>Keperluan / Alasan Peminjaman</label>
            <textarea name="keterangan" class="form-control" rows="3" required></textarea>
        </div>

        <!-- C. Data Waktu -->
        <p class="section-title">C. Data Waktu Peminjaman</p>

        <div class="mb-3">
            <label>Tanggal & Jam Peminjaman</label>
            <input type="datetime-local" name="pinjam_datetime" class="form-control" value="<?= $now; ?>" readonly>
        </div>

        <div class="mb-3">
            <label>Tanggal & Jam Pengembalian</label>
            <input type="datetime-local" name="kembali_datetime" class="form-control" required>
        </div>

        <button type="submit" name="submit" class="btn btn-primary w-100">
            Kirim Pengajuan
        </button>

    </form>
</div>

</div>

</body>
</html>
