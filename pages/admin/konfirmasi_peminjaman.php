<?php
session_start();
include '../../config/database.php';
include '../../config/helper.php';

/* =====================================================
   (OPSIONAL) AUTO UPDATE STATUS LATE
   ===================================================== */
/*
$now = date("Y-m-d H:i:s");
$qLate = mysqli_query($conn, "
    SELECT loan_id, request_id 
    FROM loan
    WHERE status = 'Borrowed'
      AND waktu_kembali < '$now'
");
while ($row = mysqli_fetch_assoc($qLate)) {
    $loan_id = (int)$row['loan_id'];

    mysqli_query($conn, "
        UPDATE loan SET
            status='Late',
            is_late=1,
            late_at='$now'
        WHERE loan_id=$loan_id
    ");
}
*/

// ==========================
// CEK ROLE PETUGAS
// ==========================
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../../auth/login.php");
    exit;
}

// ==========================
// HANDLE ACTION
// ==========================
if (isset($_GET['action']) && isset($_GET['id'])) {

    $action  = $_GET['action'];
    $id      = (int)$_GET['id'];
    $petugas = (int)$_SESSION['user']['user_id'];

    // ======================
    // Ambil request mahasiswa
    // ======================
    $stmtReq = mysqli_prepare($conn, "
        SELECT request_id, user_id, keterangan, waktu_pinjam, waktu_kembali, status,
               approved_by, created_at, rejected_by
        FROM loan_requests 
        WHERE request_id=? 
        LIMIT 1
    ");
    if (!$stmtReq) {
        die("SQL ERROR (stmtReq): " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmtReq, "i", $id);
    mysqli_stmt_execute($stmtReq);
    mysqli_stmt_bind_result(
        $stmtReq,
        $r_id,
        $r_user,
        $r_ket,
        $r_pinjam,
        $r_kembali,
        $r_status,
        $r_approved,
        $r_created,
        $r_rejected
    );

    if (!mysqli_stmt_fetch($stmtReq)) {
        mysqli_stmt_close($stmtReq);
        alert_and_back("Data request tidak ditemukan!");
    }
    mysqli_stmt_close($stmtReq);

    $reqData = [
        "request_id"     => $r_id,
        "user_id"        => $r_user,
        "keterangan"     => $r_ket,
        "waktu_pinjam"   => $r_pinjam,
        "waktu_kembali"  => $r_kembali,
        "status"         => $r_status
    ];

    $currentStatus    = $reqData["status"];
    $rencana_kembali  = $reqData["waktu_kembali"];

    // ======================
    // Ambil item request
    // ======================
    $stmtItems = mysqli_prepare($conn, "
        SELECT lri.quantity, lri.equipment_id, e.nama_alat, e.stok_tersedia
        FROM loan_request_items lri
        JOIN equipment e ON lri.equipment_id = e.equipment_id
        WHERE lri.request_id = ?
    ");
    if (!$stmtItems) {
        die("SQL ERROR (stmtItems): " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param($stmtItems, "i", $id);
    mysqli_stmt_execute($stmtItems);
    mysqli_stmt_bind_result(
        $stmtItems,
        $it_qty,
        $it_equip,
        $it_nama,
        $it_stok
    );

    $itemData = [];
    while (mysqli_stmt_fetch($stmtItems)) {
        $itemData[] = [
            "quantity"      => $it_qty,
            "equipment_id"  => $it_equip,
            "nama_alat"     => $it_nama,
            "stok_tersedia" => $it_stok
        ];
    }
    mysqli_stmt_close($stmtItems);

    if (empty($itemData)) {
        alert_and_back("Request ini tidak memiliki item.");
    }

    /* =====================================================
       APPROVE
       ===================================================== */
    if ($action === "Approved") {

        if ($currentStatus !== "Pending") {
            alert_and_back("Tidak bisa approve.");
        }

        $stmt = mysqli_prepare($conn, "
            UPDATE loan_requests 
            SET status='Approved', approved_by=? 
            WHERE request_id=?
        ");
        if (!$stmt) {
            die("SQL ERROR (Approve): " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "ii", $petugas, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        add_log($conn, $petugas, "Approved", "Menyetujui request #{$id}");
        alert_and_back("Pengajuan disetujui.");
    }

    /* =====================================================
       BORROWED — alat diserahkan
       ===================================================== */
    if ($action === "Borrowed") {

        if ($currentStatus !== "Approved") {
            alert_and_back("Tidak dapat menyerahkan.");
        }

        mysqli_begin_transaction($conn);

        try {
            // LOCK stok, cek cukup
            $stmtLock = mysqli_prepare($conn, "
                SELECT stok_tersedia 
                FROM equipment 
                WHERE equipment_id=? 
                FOR UPDATE
            ");
            if (!$stmtLock) {
                throw new Exception("SQL ERROR (Lock stok): " . mysqli_error($conn));
            }

            foreach ($itemData as $it) {
                $equip_id = (int)$it["equipment_id"];
                $qty_req  = (int)$it["quantity"];

                mysqli_stmt_bind_param($stmtLock, "i", $equip_id);
                mysqli_stmt_execute($stmtLock);
                mysqli_stmt_bind_result($stmtLock, $stok_now);

                if (!mysqli_stmt_fetch($stmtLock)) {
                    mysqli_stmt_free_result($stmtLock);
                    throw new Exception("Alat dengan ID {$equip_id} tidak ditemukan.");
                }

                if ($stok_now < $qty_req) {
                    mysqli_stmt_free_result($stmtLock);
                    throw new Exception("Stok tidak cukup untuk {$it['nama_alat']}");
                }

                mysqli_stmt_free_result($stmtLock);
            }
            mysqli_stmt_close($stmtLock);

            // Kurangi stok
            $stmtUpd = mysqli_prepare($conn, "
                UPDATE equipment 
                SET stok_tersedia = stok_tersedia - ? 
                WHERE equipment_id=?
            ");
            if (!$stmtUpd) {
                throw new Exception("SQL ERROR (Update stok kurang): " . mysqli_error($conn));
            }

            foreach ($itemData as $it) {
                $qty   = (int)$it["quantity"];
                $equip = (int)$it["equipment_id"];

                mysqli_stmt_bind_param($stmtUpd, "ii", $qty, $equip);
                mysqli_stmt_execute($stmtUpd);
            }
            mysqli_stmt_close($stmtUpd);

            // Insert loan
            $real_borrow = date("Y-m-d H:i:s");

            $stmtLoan = mysqli_prepare($conn, "
                INSERT INTO loan (request_id, waktu_pinjam, waktu_kembali, status, borrowed_by)
                VALUES (?, ?, ?, 'Borrowed', ?)
            ");
            if (!$stmtLoan) {
                throw new Exception("SQL ERROR (Insert loan): " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmtLoan, "issi", $id, $real_borrow, $rencana_kembali, $petugas);
            mysqli_stmt_execute($stmtLoan);
            $loan_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmtLoan);

            if (!$loan_id) {
                throw new Exception("Gagal mendapatkan loan_id.");
            }

            // Insert detail loan
            $stmtDetail = mysqli_prepare($conn, "
                INSERT INTO loan_detail (loan_id, equipment_id, quantity)
                VALUES (?, ?, ?)
            ");
            if (!$stmtDetail) {
                throw new Exception("SQL ERROR (Insert loan_detail): " . mysqli_error($conn));
            }

            foreach ($itemData as $it) {
                $equip_id = (int)$it["equipment_id"];
                $qty      = (int)$it["quantity"];

                mysqli_stmt_bind_param($stmtDetail, "iii", $loan_id, $equip_id, $qty);
                mysqli_stmt_execute($stmtDetail);
            }
            mysqli_stmt_close($stmtDetail);

            // double check loan_detail
            $cekDetail = mysqli_query($conn, "SELECT COUNT(*) AS total FROM loan_detail WHERE loan_id=$loan_id");
            $dt = mysqli_fetch_assoc($cekDetail);
            if ((int)$dt['total'] === 0) {
                throw new Exception("Loan detail gagal dibuat!");
            }

            // Update status request
            mysqli_query($conn, "UPDATE loan_requests SET status='Borrowed' WHERE request_id=$id");

            mysqli_commit($conn);

            add_log($conn, $petugas, "Borrowed", "Menyerahkan alat untuk request #$id (loan_id=$loan_id)");
            alert_and_back("Alat berhasil diserahkan.");

        } catch (Exception $e) {
            mysqli_rollback($conn);
            alert_and_back("Gagal menyerahkan: " . $e->getMessage());
        }
    }

    /* =====================================================
       RETURN — alat dikembalikan
       ===================================================== */
    if ($action === "Return") {

        mysqli_begin_transaction($conn);

        try {
            // Ambil loan aktif (Borrowed / Late)
            $stmtLoan = mysqli_prepare($conn, "
    SELECT loan_id, waktu_kembali 
    FROM loan
    WHERE request_id=? 
      AND status IN ('Borrowed','Late')
    ORDER BY loan_id DESC
    LIMIT 1
    FOR UPDATE
");

            if (!$stmtLoan) {
                throw new Exception("SQL ERROR (Select loan return): " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmtLoan, "i", $id);
            mysqli_stmt_execute($stmtLoan);
            mysqli_stmt_bind_result($stmtLoan, $loan_id, $deadline);

            if (!mysqli_stmt_fetch($stmtLoan)) {
                mysqli_stmt_close($stmtLoan);
                throw new Exception("Tidak ada loan aktif untuk request ini.");
            }
            mysqli_stmt_close($stmtLoan);

            // Ambil detail item
            $stmtDet = mysqli_prepare($conn, "
                SELECT equipment_id, quantity 
                FROM loan_detail 
                WHERE loan_id=?
            ");
            if (!$stmtDet) {
                throw new Exception("SQL ERROR (Select loan_detail): " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmtDet, "i", $loan_id);
            mysqli_stmt_execute($stmtDet);
            mysqli_stmt_bind_result($stmtDet, $det_equip, $det_qty);

            $details = [];
            while (mysqli_stmt_fetch($stmtDet)) {
                $details[] = [
                    "equipment_id" => $det_equip,
                    "quantity"     => $det_qty
                ];
            }
            mysqli_stmt_close($stmtDet);

            if (empty($details)) {
                throw new Exception("Detail peminjaman tidak ditemukan (loan_detail kosong).");
            }

            // Kembalikan stok
            $stmtUpd = mysqli_prepare($conn, "
                UPDATE equipment 
                SET stok_tersedia = stok_tersedia + ? 
                WHERE equipment_id=?
            ");
            if (!$stmtUpd) {
                throw new Exception("SQL ERROR (Update stok kembali): " . mysqli_error($conn));
            }

            foreach ($details as $d) {
                $qty   = (int)$d["quantity"];
                $equip = (int)$d["equipment_id"];

                mysqli_stmt_bind_param($stmtUpd, "ii", $qty, $equip);
                mysqli_stmt_execute($stmtUpd);
            }
            mysqli_stmt_close($stmtUpd);

            // ========================
            // LOGIKA KETERLAMBATAN
            // ========================
            $real_return = date("Y-m-d H:i:s");

            if (!$deadline || strtotime($deadline) === false) {
                throw new Exception("Deadline peminjaman tidak valid!");
            }

            $is_late = strtotime($real_return) > strtotime($deadline) ? 1 : 0;
            $late_at = $is_late ? $real_return : null;

            $loan_status = "Returned";
            $req_status  = "Returned";

            // Update loan
            $stmtUpdLoan = mysqli_prepare($conn, "
                UPDATE loan 
                SET status=?, waktu_kembali=?, returned_by=?, is_late=?, late_at=?
                WHERE loan_id=?
            ");
            if (!$stmtUpdLoan) {
                throw new Exception("SQL ERROR (Update loan return): " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmtUpdLoan,
                "ssissi",
                $loan_status,
                $real_return,
                $petugas,
                $is_late,
                $late_at,
                $loan_id
            );
            mysqli_stmt_execute($stmtUpdLoan);
            mysqli_stmt_close($stmtUpdLoan);

            // Update request
            $stmtReqUpd = mysqli_prepare($conn, "
                UPDATE loan_requests 
                SET status=? 
                WHERE request_id=?
            ");
            if (!$stmtReqUpd) {
                throw new Exception("SQL ERROR (Update request return): " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param($stmtReqUpd, "si", $req_status, $id);
            mysqli_stmt_execute($stmtReqUpd);
            mysqli_stmt_close($stmtReqUpd);

            mysqli_commit($conn);

            add_log(
                $conn,
                $petugas,
                $is_late ? "Returned Late" : "Returned",
                $is_late ? "Pengembalian terlambat (loan_id=$loan_id)" : "Pengembalian tepat waktu (loan_id=$loan_id)"
            );

            alert_and_back("Barang berhasil dikembalikan." . ($is_late ? " (TERLAMBAT)" : ""));

        } catch (Exception $e) {
            mysqli_rollback($conn);
            alert_and_back("Gagal mengembalikan: " . $e->getMessage());
        }
    }

    /* =====================================================
       REJECTED
       ===================================================== */
    if ($action === "Rejected") {

        if ($currentStatus !== "Pending") {
            alert_and_back("Tidak dapat menolak.");
        }

        $stmt = mysqli_prepare($conn, "
            UPDATE loan_requests 
            SET status='Rejected', rejected_by=? 
            WHERE request_id=?
        ");
        if (!$stmt) {
            die("SQL ERROR (Rejected): " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt, "ii", $petugas, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        add_log($conn, $petugas, "Rejected", "Menolak request #$id");
        alert_and_back("Pengajuan ditolak.");
    }
}

// =====================================================================
// LOAD LIST DATA
// =====================================================================
$result = mysqli_query($conn, "
    SELECT lr.*, 
           u.nama, u.nim, u.jurusan,
           l.status AS loan_status
    FROM loan_requests lr
    LEFT JOIN loan l ON l.request_id = lr.request_id
    JOIN users u ON lr.user_id = u.user_id
    ORDER BY lr.request_id DESC
");
if (!$result) {
    die("SQL ERROR (Load list): " . mysqli_error($conn));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Konfirmasi Peminjaman</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">

<style>
body {
    font-family: 'Poppins', sans-serif;
    background: #f4f7fb;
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
    align-items: center;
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
    justify-content: center;
    line-height: 1.1;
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

/* STATUS BADGE - DESAIN BARU */
.status-Pending {
    background: #f7c843;
    color: #fff;
}

.status-Approved {
    background: #4da3ff;
    color: #fff;
}

.status-Borrowed {
    background: #6c63ff;
    color: #fff;
}

.status-Rejected {
    background: #7f8c8d;
    color: #fff;
}

.status-Returned {
    background: #2ecc71;
    color: #fff;
}

/* ✨ STATUS LATE - HIGH VISIBILITY */
.status-Late {
    background: #ff4d4d;        /* MERAH TERANG */
    color: #ffffff;
    border: 1px solid #b90000;  /* garis tegas */
    box-shadow: 0 0 8px rgba(255,0,0,0.4); /* glowing merah */
}


.action-btn {
    display: inline-flex;        /* tombol lebih rapi dan rata */
    align-items: center;
    justify-content: center;

    border: none;
    padding: 6px 12px;
    border-radius: 6px;

    color: #fff;
    font-size: 0.85rem;
    font-weight: 500;

    text-decoration: none;
    cursor: pointer;
    transition: 0.15s ease;

    margin: 2px 0;              /* jarak antar tombol vertikal */
    min-width: 50px;           /* BIAR UKURAN TOMBOL SAMA */
}

/* Hover effect biar lebih hidup */
.action-btn:hover {
    opacity: 0.85;
    transform: translateY(-1px);
}


.btn-approve { background-color: #27ae60; }
.btn-borrow { background-color: #6C63FF; }
.btn-return { background-color: #2ECC71; }
.btn-reject { background-color: #e74c3c; }
.keterangan-text {
    display: inline-block;
    max-width: 180px;       /* sesuaikan lebar kolom */
    white-space: nowrap;    /* tetap satu baris */
    overflow: hidden;       /* sembunyikan sisa teks */
    text-overflow: ellipsis; /* tampilkan ... di akhir */
    vertical-align: middle;
}
</style>
</head>
<body>

<!-- SIDEBAR -->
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
<h2 class="mb-4">📦 Daftar Pengajuan & Status Peminjaman</h2>

<?php if (mysqli_num_rows($result) > 0): ?>
<div class="table-responsive">
<table class="table table-bordered align-middle">
<thead class="table-primary text-center">
<tr>
    <th style="width:50px;">No</th>
    <th>Nama Mahasiswa</th>
    <th>NIM</th>
    <th>Jurusan</th>
    <th>Total Item</th>
    <th>Keterangan</th>
    <th>Waktu Pinjam</th>
    <th>Waktu Kembali</th>
    <th>Status</th>
    <th>Aksi</th>
</tr>
</thead>

<tbody>

<?php 
$no = 1;
while ($row = mysqli_fetch_assoc($result)):

$items = mysqli_query($conn,"
    SELECT lri.quantity, e.nama_alat
    FROM loan_request_items lri
    JOIN equipment e ON lri.equipment_id = e.equipment_id
    WHERE lri.request_id = {$row['request_id']}
");

// Hitung total qty
$total_qty = 0; 
$item_list = ""; 
while ($i = mysqli_fetch_assoc($items)) {
    $item_list .= "<li>".htmlspecialchars($i['nama_alat'])." — ".$i['quantity']." pcs</li>";
    $total_qty += $i['quantity'];
}

// Format tanggal jam
$waktu_pinjam  = !empty($row['waktu_pinjam']) 
    ? date("d M Y • H:i", strtotime($row['waktu_pinjam']))
    : "-";

$waktu_kembali = !empty($row['waktu_kembali']) 
    ? date("d M Y • H:i", strtotime($row['waktu_kembali']))
    : "-";


// ID unik accordion
$acc_id = "acc".$row['request_id'];
?>

<tr class="text-center">
    <td><?= $no++ ?></td>
    <td><?= htmlspecialchars($row['nama']) ?></td>
    <td><?= htmlspecialchars($row['nim']) ?></td>
    <td><?= htmlspecialchars($row['jurusan']) ?></td>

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

    <td><?= $waktu_pinjam ?></td>
    <td><?= $waktu_kembali ?></td>

<?php
// Ambil status: loan_status jika ada, kalau tidak pakai status dari loan_requests
$status = $row['loan_status'] ? $row['loan_status'] : $row['status'];
?>

<td>
    <span class="status-badge status-<?= htmlspecialchars($status) ?>">
        <?= htmlspecialchars($status) ?>
    </span>
</td>


    <td>
        <?php if ($row['status'] === 'Pending'): ?>
            <a href="?action=Approved&id=<?= $row['request_id'] ?>" class="action-btn btn-approve">Setujui</a>
            <a href="?action=Rejected&id=<?= $row['request_id'] ?>" class="action-btn btn-reject">Tolak</a>

        <?php elseif ($row['status'] === 'Approved'): ?>
            <a href="?action=Borrowed&id=<?= $row['request_id'] ?>" class="action-btn btn-borrow">Sudah Diambil</a>

        <?php elseif ($row['status'] === 'Borrowed'): ?>
            <a href="?action=Return&id=<?= $row['request_id'] ?>" class="action-btn btn-return">Kembalikan</a>

        <?php else: ?>
            <span class="text-muted"><em>-</em></span>
        <?php endif; ?>
    </td>
</tr>

<!-- ACCORDION DETAIL -->
<tr class="collapse bg-light" id="<?= $acc_id ?>">
    <td colspan="10" class="p-3">
        <h6 class="fw-bold mb-2">Detail Alat:</h6>
        <ul class="mb-0">
            <?= $item_list ?>
        </ul>
    </td>
</tr>

<?php endwhile; ?>

</tbody>
</table>
</div>

<?php else: ?>
<div class="alert alert-info">Belum ada data peminjaman.</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll('[data-bs-toggle="collapse"]').forEach(btn => {

        let icon = btn.querySelector(".toggle-icon");
        let target = document.querySelector(btn.getAttribute("data-bs-target"));

        target.addEventListener("shown.bs.collapse", () => {
            icon.classList.replace("bi-chevron-down", "bi-chevron-up");
        });

        target.addEventListener("hidden.bs.collapse", () => {
            icon.classList.replace("bi-chevron-up", "bi-chevron-down");
        });

    });
});
</script>

</body>
</html>
