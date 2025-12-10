<?php
session_start();
include '../config/database.php';
include '../config/helper.php'; // UNTUK LOG ACTIVITY

if (isset($_POST['register'])) {

    $nama       = trim($_POST['nama']);
    $nim        = trim($_POST['nim']);
    $jurusan    = trim($_POST['jurusan']);
    $no_hp      = trim($_POST['no_hp']);
    $email      = trim($_POST['email']);
    $password_raw = $_POST['password'];
    $role       = 'mahasiswa';

    // ========================================================
    // 1. VALIDASI NIM (hanya angka)
    // ========================================================
    if (!preg_match('/^[0-9]+$/', $nim)) {
        echo "<script>alert('❌ NIM hanya boleh berisi angka!'); window.location='register.php';</script>";
        exit;
    }

    // Cek NIM duplikat (Prepared)
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM users WHERE nim = ?");
    mysqli_stmt_bind_param($stmt, "s", $nim);
    mysqli_stmt_execute($stmt);
    $cekNIM = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($cekNIM) > 0) {
        echo "<script>alert('❌ NIM sudah terdaftar!'); window.location='register.php';</script>";
        exit;
    }

    // ========================================================
    // 2. VALIDASI NO HP (angka & panjang)
    // ========================================================
    if (!preg_match('/^[0-9]+$/', $no_hp)) {
        echo "<script>alert('❌ Nomor HP hanya boleh angka!'); window.location='register.php';</script>";
        exit;
    }

    if (strlen($no_hp) < 10 || strlen($no_hp) > 13) {
        echo "<script>alert('❌ Nomor HP harus 10–13 digit!'); window.location='register.php';</script>";
        exit;
    }

    // Cek HP duplikat (Prepared)
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM users WHERE no_hp = ?");
    mysqli_stmt_bind_param($stmt, "s", $no_hp);
    mysqli_stmt_execute($stmt);
    $cekHP = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($cekHP) > 0) {
        echo "<script>alert('❌ Nomor HP sudah terdaftar!'); window.location='register.php';</script>";
        exit;
    }

    // ========================================================
    // 3. VALIDASI EMAIL FORMAT
    // ========================================================
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo "<script>alert('❌ Format email tidak valid!'); window.location='register.php';</script>";
        exit;
    }

    // Cek email duplikat (Prepared)
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM users WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $cekEmail = mysqli_stmt_get_result($stmt);

    if (mysqli_num_rows($cekEmail) > 0) {
        echo "<script>alert('❌ Email sudah terdaftar!'); window.location='register.php';</script>";
        exit;
    }

    // ========================================================
    // 4. VALIDASI PASSWORD MINIMAL
    // ========================================================
    if (strlen($password_raw) < 6) {
        echo "<script>alert('❌ Password minimal 6 karakter!'); window.location='register.php';</script>";
        exit;
    }

    // HASH PASSWORD
    $password = password_hash($password_raw, PASSWORD_DEFAULT);

    // ========================================================
    // 5. INSERT DATA MENGGUNAKAN PREPARED STATEMENT
    // ========================================================
    $query = "INSERT INTO users (nama, nim, jurusan, no_hp, email, password, role)
                VALUES (?, ?, ?, ?, ?, ?, ?)";

    $stmt = mysqli_prepare($conn, $query);
    mysqli_stmt_bind_param($stmt, "sssssss",
        $nama, $nim, $jurusan, $no_hp, $email, $password, $role
    );

    if (mysqli_stmt_execute($stmt)) {

        $new_user_id = mysqli_insert_id($conn);

        // AUTO LOGIN
        $_SESSION['user'] = [
            'user_id' => $new_user_id,
            'nama'    => $nama,
            'email'   => $email,
            'nim'     => $nim,
            'jurusan' => $jurusan,
            'role'    => 'mahasiswa'
        ];

        // 🔥 Log aktivitas register
        log_activity($conn, $new_user_id, "Registrasi akun mahasiswa baru");

        header("Location: ../pages/mahasiswa/dashboard_mahasiswa.php");
        exit;

    } else {
        echo "<script>alert('❌ Terjadi error saat registrasi.');</script>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi Akun Mahasiswa</title>
    <style>
        * {
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        body {
            background: #f3f4f6;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
        }

        .register-container {
            background: #fff;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 420px;
        }

        h2 {
            text-align: center;
            color: #0D6EFD;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-bottom: 6px;
            color: #374151;
            font-weight: 500;
        }

        input,
        select {
            width: 100%;
            padding: 10px;
            margin-bottom: 18px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            outline: none;
            transition: 0.2s;
            font-size: 14px;
            background-color: white;
            color: #374151;
        }

        input:focus,
        select:focus {
            border-color: #0D6EFD;
            box-shadow: 0 0 5px rgba(13, 110, 253, 0.2);
        }

        button {
            width: 100%;
            padding: 12px;
            background: #0D6EFD;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: 0.2s;
        }

        button:hover {
            background: #0b5ed7;
        }

        .footer-text {
            text-align: center;
            margin-top: 15px;
            color: #6b7280;
        }

        .footer-text a {
            color: #0D6EFD;
            text-decoration: none;
            font-weight: 500;
        }

        .footer-text a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <h2>🧾 Daftar Akun Mahasiswa</h2>
        <form method="POST" action="">
            <label>Nama Lengkap</label>
            <input type="text" name="nama" placeholder="Masukkan nama lengkap" required>

            <label>NIM</label>
            <input type="text" name="nim" placeholder="Masukkan NIM" required pattern="[0-9]+">

            <label>Jurusan</label>
            <select name="jurusan" required>
                <option value="" disabled selected>Pilih jurusan</option>
                <option value="Teknik Komputer">Teknik Komputer</option>
                <option value="Teknik Informatika">Teknik Informatika</option>
            </select>

            <label>No. HP</label>
            <input type="text" name="no_hp" placeholder="Masukkan nomor HP aktif" required pattern="[0-9]{10,13}">

            <label>Email</label>
            <input type="email" name="email"
                placeholder="Contoh: nama@gmail.com"
                required autocomplete="email">

            <label>Password</label>
            <input type="password" name="password"
                placeholder="Masukkan password (min 6 karakter)"
                minlength="6" required autocomplete="off">

            <button type="submit" name="register">Daftar Sekarang</button>
        </form>

        <div class="footer-text">
            Sudah punya akun? <a href="../auth/login.php">Masuk di sini</a>
        </div>
    </div>
</body>

</html>
