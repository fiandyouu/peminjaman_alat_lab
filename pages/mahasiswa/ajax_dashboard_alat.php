<?php
session_start();
include '../../config/database.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'mahasiswa') {
    http_response_code(403);
    exit("Akses ditolak");
}

$user_id = (int)$_SESSION['user']['user_id'];

$search  = trim($_POST['search'] ?? '');
$kategori = trim($_POST['kategori'] ?? '');

/* ================================
    QUERY ALAT (AMAN + FILTER)
================================ */
$query = "
    SELECT 
        e.equipment_id,
        e.nama_alat,
        e.kategori,
        e.kondisi,
        e.stok_tersedia,
        e.max_pinjam,
        e.gambar,
        (
            e.stok_tersedia - COALESCE((
                SELECT SUM(ld.quantity)
                FROM loan_detail ld
                JOIN loan l ON ld.loan_id = l.loan_id
                WHERE ld.equipment_id = e.equipment_id
                AND l.status = 'Borrowed'
            ), 0)
        ) AS tersedia
    FROM equipment e
    WHERE 1
";

$params = [];
$types = "";

/* SEARCH */
if ($search !== "") {
    $query .= " AND e.nama_alat LIKE ? ";
    $params[] = "%$search%";
    $types .= "s";
}

/* FILTER KATEGORI */
if ($kategori !== "") {
    $query .= " AND e.kategori = ? ";
    $params[] = $kategori;
    $types .= "s";
}

$query .= " ORDER BY e.nama_alat ASC";

$stmt = mysqli_prepare($conn, $query);

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

/* ================================
    AMBIL CART USER
================================ */
$userCart = [];
$qCart = mysqli_query($conn, "SELECT equipment_id, quantity FROM cart WHERE user_id=$user_id");
while ($c = mysqli_fetch_assoc($qCart)) {
    $userCart[$c['equipment_id']] = (int)$c['quantity'];
}

/* ================================
    OUTPUT HTML CARD
================================ */
if (mysqli_num_rows($res) == 0) {
    echo "<div class='text-center text-muted p-4'>Tidak ada alat ditemukan.</div>";
    exit;
}

while ($row = mysqli_fetch_assoc($res)):
    $id = (int)$row['equipment_id'];
    $inCart = $userCart[$id] ?? 0;

    $maxPinjam = max(1, (int)$row['max_pinjam']);
    $tersedia = (int)$row['tersedia'];

    $sudahMaks = ($inCart >= min($tersedia, $maxPinjam));
    $blokirPinjam = ($inCart >= $maxPinjam);

    $imgPath = "../../assets/img/" . $row['gambar'];
    $img = (!empty($row['gambar']) && file_exists($imgPath)) ? $imgPath : "../../assets/img/default.jpg";
?>

<div class="col-md-4 col-lg-3">
    <div class="card equipment-card h-100 shadow-sm">

        <div class="img-container">
            <img src="<?= $img ?>" class="card-img-top">
        </div>

        <div class="card-body d-flex flex-column">
            <h5 class="card-title"><?= htmlspecialchars($row['nama_alat']) ?></h5>
            <p class="text-muted mb-2"><?= htmlspecialchars($row['kategori']) ?></p>

            <div class="mb-3">
                <?php if ($tersedia > 0): ?>
                    <span class="badge bg-success px-3 py-2">Tersedia: <?= $tersedia ?></span>
                <?php else: ?>
                    <span class="badge bg-danger px-3 py-2">Habis</span>
                <?php endif; ?>
            </div>

            <small class="text-muted mb-3">Kondisi: <?= htmlspecialchars($row['kondisi']) ?></small>

            <div class="mt-auto d-flex gap-2">

                <!-- PINJAM -->
                <?php if ($row['max_pinjam'] == 1): ?>
                    <a href="ajukan_single.php?id=<?= $id ?>&jumlah=1"
                       class="btn btn-pinjam flex-grow-1 <?= ($tersedia==0) ? 'disabled' : '' ?>">
                        Pinjam
                    </a>
                <?php else: ?>
                    <form action="tambah_ke_cart.php" method="POST" class="flex-grow-1">
                        <input type="hidden" name="equipment_id" value="<?= $id ?>">
                        <input type="hidden" name="from_pinjam" value="1">
                        <button type="submit"
                            class="btn btn-pinjam w-100 <?= ($tersedia==0 || $blokirPinjam) ? 'disabled' : '' ?>">
                            Pinjam
                        </button>
                    </form>
                <?php endif; ?>

                <!-- CART -->
                <form action="tambah_ke_cart.php" method="POST">
                    <input type="hidden" name="equipment_id" value="<?= $id ?>">

                    <button type="submit"
                        class="btn btn-cart <?= ($sudahMaks || $tersedia==0) ? 'disabled' : '' ?>">
                        +
                    </button>
                </form>

            </div>
        </div>
    </div>
</div>

<?php endwhile; ?>
