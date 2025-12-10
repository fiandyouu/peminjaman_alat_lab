<?php
session_start();
include '../../config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    http_response_code(403);
    exit("Akses ditolak");
}

$user_id = (int) $_SESSION['user']['user_id'];

// ===============================
// AMBIL PARAMETER DARI AJAX
// ===============================
$search       = trim($_POST['search'] ?? '');
$statusFilter = trim($_POST['status'] ?? '');
$startDate    = trim($_POST['start_date'] ?? '');
$endDate      = trim($_POST['end_date'] ?? '');
$page         = (isset($_POST['page']) && is_numeric($_POST['page'])) ? intval($_POST['page']) : 1;

// Pagination
$limit  = 10;
$offset = ($page - 1) * $limit;


// ===============================
// BASE QUERY SHARED
// ===============================
$baseQuery = "
    FROM loan_requests lr
    JOIN loan_request_items lri ON lr.request_id = lri.request_id
    JOIN equipment e ON lri.equipment_id = e.equipment_id
    LEFT JOIN loan l ON lr.request_id = l.request_id
    LEFT JOIN users u1 ON lr.approved_by = u1.user_id
    LEFT JOIN users u2 ON l.borrowed_by = u2.user_id
    LEFT JOIN users u3 ON l.returned_by = u3.user_id
    LEFT JOIN users u4 ON lr.rejected_by = u4.user_id
    WHERE lr.user_id = ?
";

$params = [$user_id];
$types  = "i";


// ===============================
// FILTER: SEARCH
// ===============================
if ($search !== "") {
    $baseQuery .= " AND e.nama_alat LIKE ? ";
    $params[] = "%$search%";
    $types   .= "s";
}


// ===============================
// FILTER: STATUS
// ===============================
if ($statusFilter !== "") {
    $baseQuery .= " AND lr.status = ? ";
    $params[] = $statusFilter;
    $types   .= "s";
}


// ===============================
// FILTER: TANGGAL
// ===============================
if ($startDate !== "") {
    $baseQuery .= " AND DATE(lr.waktu_pinjam) >= ? ";
    $params[] = $startDate;
    $types   .= "s";
}

if ($endDate !== "") {
    $baseQuery .= " AND DATE(lr.waktu_pinjam) <= ? ";
    $params[] = $endDate;
    $types   .= "s";
}


// ===============================
// HITUNG TOTAL ROWS
// ===============================
$countQuery = "SELECT COUNT(DISTINCT lr.request_id) $baseQuery";
$stmtCount = mysqli_prepare($conn, $countQuery);
mysqli_stmt_bind_param($stmtCount, $types, ...$params);
mysqli_stmt_execute($stmtCount);
mysqli_stmt_bind_result($stmtCount, $totalRows);
mysqli_stmt_fetch($stmtCount);
mysqli_stmt_close($stmtCount);


// ===============================
// QUERY UTAMA
// ===============================
$mainQuery = "
    SELECT 
        lr.request_id,
        lr.keterangan,
        lr.waktu_pinjam,
        lr.waktu_kembali,
        lr.status,
        GROUP_CONCAT(CONCAT(e.nama_alat, ' (', lri.quantity, ')') SEPARATOR ', ') AS items,
        SUM(lri.quantity) AS total_barang,
        u1.nama AS petugas_approve,
        u2.nama AS petugas_borrow,
        u3.nama AS petugas_return,
        u4.nama AS petugas_reject
    $baseQuery
    GROUP BY lr.request_id
    ORDER BY lr.request_id DESC
    LIMIT ?, ?
";

$params2 = $params;
$params2[] = $offset;
$params2[] = $limit;
$types2 = $types . "ii";

$stmt = mysqli_prepare($conn, $mainQuery);
mysqli_stmt_bind_param($stmt, $types2, ...$params2);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);


// ===============================
// STATUS COLORS
// ===============================
$statusColors = [
    'Pending'  => 'f1c40f',
    'Borrowed' => '6C63FF',
    'Approved' => '3FA7FF',
    'Rejected' => 'E74C3C',
    'Returned' => '2ECC71',
    'Late' => 'C0392B'
];


// ===============================
// OUTPUT AJAX
// ===============================
ob_start();

if (mysqli_num_rows($result) === 0) {
    echo "<div class='alert alert-info'>Tidak ada data ditemukan.</div>";
} else {

    // FIX UTAMA — selalu definisikan dulu
    $modalData = [];
?>
<div class="table-container">
<table class="table table-premium align-middle text-center">
<thead>
    <tr>
        <th>No</th>
        <th>Nama Alat</th>
        <th>Jumlah</th>
        <th>Pinjam</th>
        <th>Kembali</th>
        <th>Petugas</th>
        <th>Status</th>
    </tr>
</thead>

<tbody>
<?php
$no = $offset + 1;

while ($row = mysqli_fetch_assoc($result)):

    // kumpulkan data untuk modal detail
    $modalData[] = $row;
?>
<tr>
    <td><?= $no++ ?></td>

    <td class="text-start" style="font-size:0.85rem;">
        <?php
            $all = explode(', ', $row['items']);
            $show = array_slice($all, 0, 1);
            echo "<b>".implode(', ', $show)."</b>";

            if (count($all) > 1) {
                echo "
                    <button class='btn btn-link btn-sm p-0'
                        data-bs-toggle='modal'
                        data-bs-target='#itemDetail{$row['request_id']}'>
                        (+".(count($all)-1)." lainnya)
                    </button>
                ";
            }
        ?>
    </td>

    <td><span class="badge bg-primary"><?= $row['total_barang'] ?></span></td>

    <td>
        <div><?= date('d M Y', strtotime($row['waktu_pinjam'])) ?></div>
        <small class="text-muted"><?= date('H:i', strtotime($row['waktu_pinjam'])) ?></small>
    </td>

    <td>
        <div><?= date('d M Y', strtotime($row['waktu_kembali'])) ?></div>
        <small class="text-muted"><?= date('H:i', strtotime($row['waktu_kembali'])) ?></small>
    </td>

    <td class="p-1">
        <table class="table table-sm table-borderless petugas-mini-table mb-0" style="font-size:0.78rem;">
            <tr><td>✔ Approved by</td><td class="text-end"><b><?= $row['petugas_approve'] ?: '-' ?></b></td></tr>
            <tr><td>✖ Rejected by</td><td class="text-end"><b><?= $row['petugas_reject'] ?: '-' ?></b></td></tr>
            <tr><td>📦 Issued by</td><td class="text-end"><b><?= $row['petugas_borrow'] ?: '-' ?></b></td></tr>
            <tr><td>🔄 Received by</td><td class="text-end"><b><?= $row['petugas_return'] ?: '-' ?></b></td></tr>
        </table>
    </td>

    <td>
        <span class="status-badge" style="background:#<?= $statusColors[$row['status']] ?>; color:white;">
            <?= $row['status'] ?>
        </span>
    </td>
</tr>
<?php endwhile; ?>
</tbody>
</table>
</div>
<?php
} // end rows > 0


// ===============================
// PAGINATION
// ===============================
$totalPages = ceil($totalRows / $limit);

if ($totalPages > 1):
?>
<nav>
    <ul class="pagination justify-content-center mt-3">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <li class="page-item <?= ($i == $page ? 'active' : '') ?>">
                <button class="page-link ajax-page" data-page="<?= $i ?>">
                    <?= $i ?>
                </button>
            </li>
        <?php endfor; ?>
    </ul>
</nav>
<?php endif; ?>

<?php
// ===============================
// MODAL DETAIL
// ===============================
if (!empty($modalData)):
foreach ($modalData as $row):
?>
<div class="modal fade" id="itemDetail<?= $row['request_id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Daftar Alat Dipinjam</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body" style="font-size:0.9rem;">
                <ul class="mb-0">
                    <?php 
                        foreach (explode(', ', $row['items']) as $alat) {
                            echo "<li>$alat</li>";
                        }
                    ?>
                </ul>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>

        </div>
    </div>
</div>
<?php
endforeach;
endif;


// KIRIM SEMUA HTML KE AJAX
echo ob_get_clean();
