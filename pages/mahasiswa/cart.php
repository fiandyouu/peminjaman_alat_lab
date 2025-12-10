<?php
session_start();
include '../../config/database.php';
include '../../config/helper.php';

// ===========================================
// 🔒 Cek Role
// ===========================================
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    header("Location: ../../auth/login.php");
    exit;
}

$user_id = (int)$_SESSION['user']['user_id'];


// ===========================================
// 🔧 UPDATE QTY (AMAN)
// ===========================================
if (isset($_POST['update_qty'])) {

    $cart_id = (int)$_POST['cart_id'];
    $mode = $_POST['mode'];

    // 1. Pastikan cart milik user
    $stmt = mysqli_prepare($conn, "
        SELECT 
            c.quantity,
            c.equipment_id,
            e.stok_tersedia,
            e.max_pinjam
        FROM cart c
        JOIN equipment e ON e.equipment_id = c.equipment_id
        WHERE c.cart_id = ? AND c.user_id = ?
    ");
    mysqli_stmt_bind_param($stmt, "ii", $cart_id, $user_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $item = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$item) {
        header("Location: cart.php?error=item_not_found");
        exit;
    }

    // 2. Hitung stok yang sedang dipinjam user lain
    $stmt2 = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(ld.quantity), 0)
        FROM loan_detail ld
        JOIN loan l ON ld.loan_id = l.loan_id
        WHERE ld.equipment_id = ? AND l.status = 'Borrowed'
    ");
    mysqli_stmt_bind_param($stmt2, "i", $item['equipment_id']);
    mysqli_stmt_execute($stmt2);
    $resDip = mysqli_stmt_get_result($stmt2);
    $dipinjam = (int)mysqli_fetch_row($resDip)[0];
    mysqli_stmt_close($stmt2);

    $tersedia = (int)$item['stok_tersedia'] - $dipinjam;
    $max_pinjam = (int)$item['max_pinjam'];
    $qty_now = (int)$item['quantity'];

    $batas_akhir = min($tersedia, $max_pinjam);

    // 3. Update qty sesuai tombol
    if ($mode === 'add' && $qty_now < $batas_akhir) {
        $qty_now++;
    } elseif ($mode === 'minus' && $qty_now > 1) {
        $qty_now--;
    }

    // 4. Simpan perubahan
    $stmt3 = mysqli_prepare($conn, "
        UPDATE cart SET quantity = ? 
        WHERE cart_id = ? AND user_id = ?
    ");
    mysqli_stmt_bind_param($stmt3, "iii", $qty_now, $cart_id, $user_id);
    mysqli_stmt_execute($stmt3);
    mysqli_stmt_close($stmt3);

    log_activity($conn, $user_id, "Update quantity cart_id=$cart_id menjadi $qty_now");

    header("Location: cart.php");
    exit;
}



// ===========================================
// 🗑 Hapus Item (AMAN)
// ===========================================
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];

    $stmt = mysqli_prepare($conn, "
        DELETE FROM cart 
        WHERE cart_id = ? AND user_id = ?
    ");
    mysqli_stmt_bind_param($stmt, "ii", $id, $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    log_activity($conn, $user_id, "Menghapus 1 item dari cart (cart_id=$id)");

    header("Location: cart.php");
    exit;
}



// ===========================================
// 🗑 Hapus Semua (AMAN)
// ===========================================
if (isset($_GET['hapus_semua'])) {

    $stmt = mysqli_prepare($conn, "
        DELETE FROM cart 
        WHERE user_id = ?
    ");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    log_activity($conn, $user_id, "Menghapus seluruh cart");

    header("Location: cart.php");
    exit;
}



// ===========================================
// 📦 Ambil Semua Cart (AMAN)
// ===========================================
$stmt = mysqli_prepare($conn, "
    SELECT 
        c.cart_id,
        c.quantity,
        e.equipment_id,
        e.nama_alat,
        e.kategori,
        e.max_pinjam,
        e.stok_tersedia
    FROM cart c
    JOIN equipment e ON c.equipment_id = e.equipment_id
    WHERE c.user_id = ?
    ORDER BY c.cart_id ASC
");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$resCart = mysqli_stmt_get_result($stmt);
$items = mysqli_fetch_all($resCart, MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Hitung stok aktual yang sedang dipinjam → aman
foreach ($items as $key => $row) {

    $stmt2 = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(ld.quantity), 0)
        FROM loan_detail ld
        JOIN loan l ON ld.loan_id = l.loan_id
        WHERE ld.equipment_id = ? AND l.status='Borrowed'
    ");
    mysqli_stmt_bind_param($stmt2, "i", $row['equipment_id']);
    mysqli_stmt_execute($stmt2);
    $resDip = mysqli_stmt_get_result($stmt2);
    $dip = (int)mysqli_fetch_row($resDip)[0];
    mysqli_stmt_close($stmt2);

    $items[$key]['tersedia'] = (int)$row['stok_tersedia'] - $dip;
}

$totalItem = array_sum(array_column($items, 'quantity'));
$jumlahJenis = count($items);

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Keranjang</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body {
    background:#f3f6fb;
    font-family:'Poppins',sans-serif;
}

/* Floating Back Button */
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

/* Card Item */
.cart-card {
    background:white;
    padding:20px;
    border-radius:15px;
    border:1px solid #e6e9ef;
    box-shadow:0 4px 12px rgba(0,0,0,0.05);
}

.qty-btn-clean {
    width: 32px;
    height: 32px;
    border: 1px solid #c9cdd4;
    background: none;
    border-radius: 6px;
    font-weight: 600;
    color: #0d6efd;
    font-size: 18px;
    display:flex;
    align-items:center;
    justify-content:center;
    transition:0.2s;
}

.qty-btn-clean:hover {
    border-color:#0d6efd;
    background:rgba(13,110,253,0.07);
}

.qty-btn-clean:disabled {
    border-color:#dddddd;
    color:#aaaaaa;
    background:none;
    cursor:not-allowed;
    pointer-events: none;
}

.qty-number {
    font-weight:600;
    min-width:26px;
    text-align:center;
    font-size:16px;
}
.qty-unit {
    font-size: 13px;
    opacity: 0.8;
    margin-left: 1px;
}


/* DELETE (ICON ONLY) */
.btn-delete {
    background:#ff4d4f;
    border:none;
    padding:6px;
    border-radius:10px;
    display:flex;
    align-items:center;
    justify-content:center;
}
.btn-delete:hover { background:#d9363e; }

/* Submit */
.btn-submit {
    background:linear-gradient(135deg,#0d6efd,#42a5ff);
    color:white;
    padding:14px;
    border-radius:14px;
    font-size:1.1rem;
    border:none;
    font-weight:600;
    width:100%;
    transition:0.25s;
}
.btn-submit:hover { transform:scale(1.04); }

/* Container width */
.container-box {
    max-width:700px;
    margin:auto;
    margin-top:80px;
}
</style>

</head>
<body>

<!-- Floating Back -->
<a href="dashboard_mahasiswa.php" class="btn-back d-inline-flex align-items-center">
    <svg width="20" height="20" stroke="white" fill="none" stroke-width="2"
         style="margin-right:8px;">
      <polyline points="15 18 9 12 15 6"></polyline>
    </svg>
    Kembali ke Daftar Alat
</a>
<div class="container-box">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="fw-bold text-primary m-0">🛒 Keranjang Alat</h3>
    </div>
<?php if (empty($items)): ?>
    <div class="alert alert-warning text-center">
        Keranjang masih kosong.
    </div>
<?php else: ?>
<?php foreach ($items as $index => $item): ?>
<?php $batasAkhir = min($item['tersedia'], $item['max_pinjam']); ?>
<div class="cart-card mb-3">
    <div class="d-flex justify-content-between align-items-center">
        <!-- Info -->
<div>
    <h5 class="fw-bold">
        <?= ($index + 1) . '. ' . $item['nama_alat'] ?>
    </h5>
    <p class="text-muted mb-1"><?= $item['kategori'] ?></p>
    <small class="text-muted">
        Max Pinjam: <?= $item['max_pinjam'] ?> |
        Tersedia: <?= $item['tersedia'] ?>
    </small>
</div>


<!-- Qty + Delete -->
<div class="d-flex align-items-center gap-2">

    <?php if ($item['max_pinjam'] == 1): ?>
<span class="qty-number">
    1<span class="qty-unit">pcs</span>
</span>
    <?php else: ?>

        <!-- MINUS -->
        <form method="POST" class="m-0">
            <input type="hidden" name="cart_id" value="<?= $item['cart_id'] ?>">
            <input type="hidden" name="mode" value="minus">
            <input type="hidden" name="update_qty">
            <button 
                class="qty-btn-clean"
                <?= $item['quantity'] <= 1 ? 'disabled':'' ?>>
                −
            </button>
        </form>

        <!-- QTY -->
        <span class="qty-number">
            <?= $item['quantity'] ?>
        </span>

        <!-- PLUS -->
        <form method="POST" class="m-0">
            <input type="hidden" name="cart_id" value="<?= $item['cart_id'] ?>">
            <input type="hidden" name="mode" value="add">
            <input type="hidden" name="update_qty">
            <button 
                class="qty-btn-clean"
                <?= ($item['quantity'] >= $batasAkhir) ? 'disabled':'' ?>>
                +
            </button>
        </form>

    <?php endif; ?>

    <!-- DELETE ICON PUTIH -->
    <a href="cart.php?hapus=<?= $item['cart_id'] ?>" 
       class="btn-delete ms-2" 
       title="Hapus"
       style="padding:6px; background:#ff4d4f; border-radius:10px;">
        <svg width="20" height="20" viewBox="0 0 24 24" 
            fill="none" stroke="white" stroke-width="2" 
            stroke-linecap="round" stroke-linejoin="round">
            <polyline points="3 6 5 6 21 6"/>
            <path d="M19 6l-1 14H6L5 6"/>
            <path d="M10 11v6M14 11v6"/>
            <path d="M9 6V4h6v2"/>
        </svg>
    </a>

</div>

    </div>
</div>

<?php endforeach; ?>

<form action="cart_router.php" method="POST">
<button type="submit" name="go_checkout" class="btn-submit mt-3">
    Ajukan Peminjaman
</button>

</form>

<?php endif; ?>

</div>
<script>
// NON-AUTO-FOCUS: hilangkan fokus setelah reload
window.addEventListener("load", () => {
    if (document.activeElement && document.activeElement !== document.body) {
        document.activeElement.blur();
    }
});

// Simpan posisi scroll sebelum submit
document.addEventListener("mousedown", e => {
    if (e.target.tagName === "BUTTON" || e.target.closest("button")) {
        localStorage.setItem("scrollPos_CART_FINAL", window.scrollY);
    }
});

// Pulihkan scroll setelah load
window.addEventListener("DOMContentLoaded", () => {
    const pos = localStorage.getItem("scrollPos_CART_FINAL");
    if (pos !== null) {
        window.scrollTo(0, parseInt(pos));
        localStorage.removeItem("scrollPos_CART_FINAL");
    }
});
</script>

</body>
</html>
