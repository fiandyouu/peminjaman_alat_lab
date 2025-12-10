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

// ====================== AMBIL DATA ALAT ======================
$equipment_info = null;
$id = 0;

if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];

    // Prepared: ambil equipment dasar
    $stmtEq = mysqli_prepare($conn, "
        SELECT equipment_id, nama_alat, stok_tersedia, max_pinjam, kategori, kondisi
        FROM equipment
        WHERE equipment_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmtEq, "i", $id);
    mysqli_stmt_execute($stmtEq);
    $resEq = mysqli_stmt_get_result($stmtEq);
    $equipment_info = mysqli_fetch_assoc($resEq);
    mysqli_stmt_close($stmtEq);
}

if (!$equipment_info) {
    echo "<script>alert('Alat tidak ditemukan!'); window.location='dashboard_mahasiswa.php';</script>";
    exit;
}

// Ambil jumlah terbaru dari cart (pastikan cart milik user)
$qCart = mysqli_prepare($conn, "
    SELECT quantity 
    FROM cart 
    WHERE user_id = ? AND equipment_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($qCart, "ii", $user_id, $id);
mysqli_stmt_execute($qCart);
$resCart = mysqli_stmt_get_result($qCart);
$cartData = mysqli_fetch_assoc($resCart);
mysqli_stmt_close($qCart);

$jumlah = (int)($cartData['quantity'] ?? 1);

// ====================== WAKTU REALTIME ======================
date_default_timezone_set('Asia/Jakarta');
$now = date('Y-m-d\TH:i');

// ====================== CEK STOK REALTIME (SEBELUM SUBMIT) ======================
$eid = (int)$equipment_info['equipment_id'];

$stmt_check = mysqli_prepare($conn, "
    SELECT 
        e.stok_tersedia,
        COALESCE((
            SELECT SUM(ld.quantity)
            FROM loan_detail ld
            JOIN loan l ON ld.loan_id = l.loan_id
            WHERE ld.equipment_id = e.equipment_id
            AND l.status = 'Borrowed'
        ), 0) AS dipinjam
    FROM equipment e
    WHERE e.equipment_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt_check, "i", $eid);
mysqli_stmt_execute($stmt_check);
$res_check = mysqli_stmt_get_result($stmt_check);
$cekData = mysqli_fetch_assoc($res_check);
mysqli_stmt_close($stmt_check);

$tersedia_now = ((int)$cekData['stok_tersedia'] - (int)$cekData['dipinjam']);

if ($tersedia_now < $jumlah) {
    echo "<script>
            alert('Stok alat tidak mencukupi! Stok berubah realtime.');
            history.back();
        </script>";
    exit;
}

// ====================== SUBMIT ======================
if (isset($_POST['submit'])) {

    // ambil POST dengan sanitasi
    $eid_post    = (int)($_POST['equipment_id'] ?? 0);
    $jumlah_post = (int)($_POST['jumlah'] ?? 0);
    $keterangan  = trim($_POST['keterangan'] ?? '');
    $kembali_dt  = $_POST['kembali_datetime'] ?? '';

    // basic validation
    if ($eid_post !== $eid) {
        echo "<script>alert('Mismatch equipment id.'); history.back();</script>";
        exit;
    }

    if ($jumlah_post <= 0) {
        echo "<script>alert('Jumlah peminjaman tidak valid.'); history.back();</script>";
        exit;
    }

    // waktu pinjam dan kembali
    $waktu_pinjam  = date('Y-m-d H:i');
    $waktu_kembali = date('Y-m-d H:i', strtotime($kembali_dt));

    if (strtotime($waktu_kembali) <= strtotime($waktu_pinjam)) {
        echo "<script>alert('Tanggal kembali harus lebih besar dari tanggal pinjam!');history.back();</script>";
        exit;
    }

    // -------------------------
    // TRANSAKSI: re-check stok & insert
    // -------------------------
    mysqli_begin_transaction($conn);

    try {
        // 1) Lock equipment row (SELECT ... FOR UPDATE) untuk mencegah race
        // Note: mysqli doesn't support get_result with FOR UPDATE well; use query with escaping of int
        $lock_sql = "SELECT stok_tersedia FROM equipment WHERE equipment_id = " . intval($eid_post) . " FOR UPDATE";
        $lock_res = mysqli_query($conn, $lock_sql);
        if (!$lock_res) throw new Exception("Gagal lock equipment: " . mysqli_error($conn));
        $lock_row = mysqli_fetch_assoc($lock_res);
        $stok_base = (int)($lock_row['stok_tersedia'] ?? 0);

        // 2) Hitung berapa yang sedang dipinjam (realtime)
        $stmt_borrowed = mysqli_prepare($conn, "
            SELECT COALESCE(SUM(ld.quantity), 0) AS dipinjam
            FROM loan_detail ld
            JOIN loan l ON ld.loan_id = l.loan_id
            WHERE ld.equipment_id = ? AND l.status = 'Borrowed'
        ");
        mysqli_stmt_bind_param($stmt_borrowed, "i", $eid_post);
        mysqli_stmt_execute($stmt_borrowed);
        $res_borrowed = mysqli_stmt_get_result($stmt_borrowed);
        $row_borrowed = mysqli_fetch_assoc($res_borrowed);
        mysqli_stmt_close($stmt_borrowed);
        $dipinjam_now = (int)($row_borrowed['dipinjam'] ?? 0);

        $available_after = $stok_base - $dipinjam_now;

        if ($available_after < $jumlah_post) {
            // stok tidak mencukupi sekarang
            mysqli_rollback($conn);
            echo "<script>alert('Stok tidak mencukupi saat ini. Silakan coba lagi.'); history.back();</script>";
            exit;
        }

        // 3) Validasi jumlah terhadap max_pinjam (ambil max_pinjam)
        $stmt_max = mysqli_prepare($conn, "
            SELECT max_pinjam FROM equipment WHERE equipment_id = ? LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt_max, "i", $eid_post);
        mysqli_stmt_execute($stmt_max);
        $res_max = mysqli_stmt_get_result($stmt_max);
        $row_max = mysqli_fetch_assoc($res_max);
        mysqli_stmt_close($stmt_max);
        $max_pinjam = (int)($row_max['max_pinjam'] ?? 0);

        if ($jumlah_post > $max_pinjam) {
            mysqli_rollback($conn);
            echo "<script>alert('Jumlah melebihi batas maksimal peminjaman per mahasiswa.'); history.back();</script>";
            exit;
        }

        // 4) Pastikan jumlah di cart milik user mencukupi (optional safety)
        $stmt_cart_check = mysqli_prepare($conn, "
            SELECT quantity FROM cart WHERE user_id = ? AND equipment_id = ? LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt_cart_check, "ii", $user_id, $eid_post);
        mysqli_stmt_execute($stmt_cart_check);
        $res_cart_check = mysqli_stmt_get_result($stmt_cart_check);
        $row_cart_check = mysqli_fetch_assoc($res_cart_check);
        mysqli_stmt_close($stmt_cart_check);
        $cart_qty = (int)($row_cart_check['quantity'] ?? 0);
        if ($cart_qty > 0 && $cart_qty < $jumlah_post) {
            // user had less in cart than submitted
            mysqli_rollback($conn);
            echo "<script>alert('Jumlah di cart berubah. Silakan periksa kembali cart Anda.'); history.back();</script>";
            exit;
        }

        // 5) INSERT ke loan_requests
        $sql = "INSERT INTO loan_requests (user_id, keterangan, waktu_pinjam, waktu_kembali, status, created_at)
                VALUES (?, ?, ?, ?, 'Pending', NOW())";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "isss",
            $user_id, $keterangan, $waktu_pinjam, $waktu_kembali
        );
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception("Gagal insert loan_requests: " . mysqli_error($conn));
        }
        $request_id = mysqli_insert_id($conn);
        mysqli_stmt_close($stmt);

        // 6) INSERT loan_request_items
        $sql_item = "INSERT INTO loan_request_items (request_id, equipment_id, quantity)
                        VALUES (?, ?, ?)";
        $stmt_item = mysqli_prepare($conn, $sql_item);
        mysqli_stmt_bind_param($stmt_item, "iii", $request_id, $eid_post, $jumlah_post);
        if (!mysqli_stmt_execute($stmt_item)) {
            throw new Exception("Gagal insert loan_request_items: " . mysqli_error($conn));
        }
        mysqli_stmt_close($stmt_item);

        // (Optional) 7) Kita bisa hapus item dari cart atau kurangi qty. Aku tidak otomatis hapus supaya UI tetap sama.
        // Jika kamu mau, uncomment logika berikut untuk menghapus item dari cart setelah submit:
        $stmt_del_cart = mysqli_prepare($conn, "DELETE FROM cart WHERE user_id = ? AND equipment_id = ?");
        mysqli_stmt_bind_param($stmt_del_cart, "ii", $user_id, $eid_post);
        mysqli_stmt_execute($stmt_del_cart);
        mysqli_stmt_close($stmt_del_cart);
    
        // 8) Commit transaksi
        mysqli_commit($conn);

        // 9) Log aktivitas
        log_activity($conn, $user_id, "Mengajukan peminjaman request_id={$request_id} equipment_id={$eid_post} qty={$jumlah_post}");

        // redirect sukses
        echo "<script>
                alert('Pengajuan peminjaman berhasil dikirim!');
                window.location='riwayat_peminjaman.php';
              </script>";
        exit;

    } catch (Exception $ex) {
        mysqli_rollback($conn);
        // jangan tampilkan pesan error DB ke user di production; tampilkan generik
        error_log("Error ajukan_single: " . $ex->getMessage());
        echo "<script>alert('Terjadi kesalahan saat proses pengajuan. Silakan coba lagi.'); history.back();</script>";
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Ajukan Peminjaman</title>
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
        window.location.href = 'dashboard_mahasiswa.php';
    }
}
</script>

</head>

<body>

<!-- 🔙 TOMBOL KEMBALI -->
<a href="dashboard_mahasiswa.php" class="btn-back d-inline-flex align-items-center">
    <svg width="20" height="20" stroke="white" fill="none" stroke-width="2"
        style="margin-right:8px;">
    <polyline points="15 18 9 12 15 6"></polyline>
    </svg>
    Kembali ke Daftar Alat
</a>

<div class="container">

<?php if ($equipment_info): ?>
    <div class="alert alert-info py-3 px-3">
        <strong class="w-100 d-block text-center">📦 Alat Yang Akan Dipinjam:</strong>

        <div class="alert-item">

            <h6><?= htmlspecialchars($equipment_info['nama_alat']); ?></h6>

            <div class="meta d-flex flex-wrap gap-2">
                <span>Tersedia: <strong><?= $tersedia_now; ?></strong></span>
                <span>| Maks: <strong><?= $equipment_info['max_pinjam']; ?> pcs</strong></span>
                <span>| Dipinjam: <strong><?= $jumlah ?> pcs</strong></span>
            </div>

            <div class="small-muted mt-1">
                <?= $equipment_info['kategori']; ?> | <?= $equipment_info['kondisi']; ?>
            </div>

        </div>
    </div>
<?php endif; ?>

<div class="form-section">
    <h2 class="text-center">Form <b>Single Item</b></h2>

    <form method="POST">

        <!-- A. DATA MAHASISWA -->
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

        <!-- B. KEPERLUAN -->
        <p class="section-title">B. Keperluan Peminjaman</p>

        <div class="mb-3">
            <label>Keperluan / Alasan Peminjaman</label>
            <textarea name="keterangan" class="form-control" rows="3" required></textarea>
        </div>

        <!-- C. DATA WAKTU -->
        <p class="section-title">C. Data Waktu Peminjaman</p>

        <div class="mb-3">
            <label>Tanggal & Jam Peminjaman</label>
            <input type="datetime-local" name="pinjam_datetime" class="form-control" value="<?= $now; ?>" readonly>
        </div>

        <div class="mb-3">
            <label>Tanggal & Jam Pengembalian</label>
            <input type="datetime-local" name="kembali_datetime" class="form-control" required>
        </div>

        <input type="hidden" name="equipment_id" value="<?= $equipment_info['equipment_id'] ?? 0; ?>">
        <input type="hidden" name="jumlah" value="<?= $jumlah ?>">
        <button type="submit" name="submit" class="btn btn-primary w-100">
            Kirim Pengajuan
        </button>

    </form>
</div>

</div>

</body>
</html>
