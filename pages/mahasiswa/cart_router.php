<?php
session_start();
include '../../config/database.php';
include '../../config/helper.php';

// ==========================================
// 1. Validasi request method
// ==========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: cart.php?error=invalid_request");
    exit;
}

// ==========================================
// 2. Validasi login mahasiswa
// ==========================================
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    header("Location: ../../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION['user']['user_id'];

// ==========================================
// 3. Ambil semua cart user (Prepared)
// ==========================================
$stmt = mysqli_prepare($conn, "
    SELECT c.equipment_id, c.quantity,
           e.stok_tersedia, e.max_pinjam
    FROM cart c
    JOIN equipment e ON c.equipment_id = e.equipment_id
    WHERE c.user_id = ?
");
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$items = mysqli_fetch_all($result, MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

$count_items = count($items);

if ($count_items == 0) {
    header("Location: cart.php?error=empty");
    exit;
}

// ==========================================
// 4. Validasi safety setiap item di cart
// ==========================================
foreach ($items as $it) {

    // Hitung yang sedang dipinjam
    $stmt2 = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(ld.quantity), 0)
        FROM loan_detail ld
        JOIN loan l ON ld.loan_id = l.loan_id
        WHERE ld.equipment_id = ? AND l.status='Borrowed'
    ");
    mysqli_stmt_bind_param($stmt2, "i", $it['equipment_id']);
    mysqli_stmt_execute($stmt2);
    $resDip = mysqli_stmt_get_result($stmt2);
    $dip = (int) mysqli_fetch_row($resDip)[0];
    mysqli_stmt_close($stmt2);

    $tersedia = (int) $it['stok_tersedia'] - $dip;

    if ($tersedia <= 0) {
        header("Location: cart.php?error=stok_habis&id=".$it['equipment_id']);
        exit;
    }

    if ($it['quantity'] > min($tersedia, $it['max_pinjam'])) {
        header("Location: cart.php?error=qty_invalid&id=".$it['equipment_id']);
        exit;
    }
}

// ==========================================
// 5. Routing single atau multi item
// ==========================================
if ($count_items == 1) {
    $item = $items[0];
    header("Location: ajukan_single.php?id={$item['equipment_id']}&jumlah={$item['quantity']}");
    exit;
}

header("Location: ajukan_multi.php");
exit;
?>
