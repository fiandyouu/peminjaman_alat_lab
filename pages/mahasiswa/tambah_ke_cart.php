<?php
session_start();
include '../../config/database.php';
include '../../config/helper.php'; // opsional kalau mau log aktivitas

// ============================================
// 1. Validasi Login Mahasiswa
// ============================================
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    header("Location: ../../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION['user']['user_id'];

// ============================================
// 2. Ambil equipment_id dari POST/GET
// ============================================
$equipment_id = 0;

if (!empty($_POST['equipment_id'])) {
    $equipment_id = (int) $_POST['equipment_id'];
} elseif (!empty($_GET['id'])) {
    $equipment_id = (int) $_GET['id'];
}

if ($equipment_id <= 0) {
    header("Location: dashboard_mahasiswa.php?error=invalid_id");
    exit;
}

// ============================================
// 3. Ambil data alat dengan prepared statement
// ============================================
$stmt = mysqli_prepare($conn, "
    SELECT 
        equipment_id,
        nama_alat,
        stok_tersedia,
        max_pinjam
    FROM equipment
    WHERE equipment_id = ?
");
mysqli_stmt_bind_param($stmt, "i", $equipment_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$alat = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$alat) {
    header("Location: dashboard_mahasiswa.php?error=not_found");
    exit;
}

// ============================================
// 4. Hitung stok yang sedang dipinjam
// ============================================
$stmt2 = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(ld.quantity), 0) AS sedang_dipinjam
    FROM loan_detail ld
    JOIN loan l ON ld.loan_id = l.loan_id
    WHERE ld.equipment_id = ?
      AND l.status = 'Borrowed'
");
mysqli_stmt_bind_param($stmt2, "i", $equipment_id);
mysqli_stmt_execute($stmt2);
$resDipinjam = mysqli_stmt_get_result($stmt2);
$rowDipinjam = mysqli_fetch_assoc($resDipinjam);
mysqli_stmt_close($stmt2);

$sedang_dipinjam = (int) $rowDipinjam['sedang_dipinjam'];
$stok_tersedia   = (int) $alat['stok_tersedia'];
$max_pinjam      = (int) $alat['max_pinjam'];

$tersedia = $stok_tersedia - $sedang_dipinjam;

if ($tersedia <= 0) {
    header("Location: dashboard_mahasiswa.php?error=stok_habis");
    exit;
}

$batasMaksimal = min($tersedia, $max_pinjam);

// ============================================
// 5. Cek apakah barang sudah ada di cart
// ============================================
$stmt3 = mysqli_prepare($conn, "
    SELECT quantity 
    FROM cart 
    WHERE user_id = ? AND equipment_id = ?
");
mysqli_stmt_bind_param($stmt3, "ii", $user_id, $equipment_id);
mysqli_stmt_execute($stmt3);
$resCart = mysqli_stmt_get_result($stmt3);
$existing = mysqli_fetch_assoc($resCart);
mysqli_stmt_close($stmt3);

// ============================================
// 6. Jika sudah ada → update quantity
// ============================================
if ($existing) {

    $qtyNow = (int) $existing['quantity'];

    if ($qtyNow >= $batasMaksimal) {
        header("Location: dashboard_mahasiswa.php?error=max_limit");
        exit;
    }

    $qtyNew = $qtyNow + 1;

    $stmt4 = mysqli_prepare($conn, "
        UPDATE cart
        SET quantity = ?
        WHERE user_id = ? AND equipment_id = ?
    ");
    mysqli_stmt_bind_param($stmt4, "iii", $qtyNew, $user_id, $equipment_id);
    mysqli_stmt_execute($stmt4);
    mysqli_stmt_close($stmt4);

} else {

    // ============================================
    // 7. Jika belum ada → insert baru
    // ============================================
    $qtyNew = 1;

    $stmt5 = mysqli_prepare($conn, "
        INSERT INTO cart (user_id, equipment_id, quantity)
        VALUES (?, ?, ?)
    ");
    mysqli_stmt_bind_param($stmt5, "iii", $user_id, $equipment_id, $qtyNew);
    mysqli_stmt_execute($stmt5);
    mysqli_stmt_close($stmt5);
}

// ============================================
// 8. Redirect sesuai tombol
// ============================================
if (isset($_POST['from_pinjam'])) {
    header("Location: cart.php");
    exit;
}

header("Location: dashboard_mahasiswa.php?success=added");
exit;
?>
