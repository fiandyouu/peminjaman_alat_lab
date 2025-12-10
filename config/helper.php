<?php

/**
 * Fungsi logging utama untuk versi tabel baru:
 * id | user_id | action | details | created_at
 */
function add_log($conn, $user_id, $action, $details = null)
{
    if ($details === null) {
        $details = $action;
        $action = "general";
    }

    $stmt = mysqli_prepare($conn, "
        INSERT INTO user_activity_log (user_id, action, details, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    mysqli_stmt_bind_param($stmt, "iss", $user_id, $action, $details);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

/**
 * Kompatibilitas lama
 */
function log_activity($conn, $user_id, $activity)
{
    add_log($conn, $user_id, $activity);
}

/**
 * Helper alert redirect
 */
function alert_and_back($msg, $loc = 'konfirmasi_peminjaman.php')
{
    echo "<script>
        alert(" . json_encode($msg) . ");
        window.location = " . json_encode($loc) . ";
    </script>";
    exit;
}
