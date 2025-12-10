<?php
session_start();
include '../config/database.php';
include '../config/helper.php'; // TAMBAHAN UNTUK LOG ACTIVITY

$error = '';

if (isset($_POST['login'])) {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = "Email dan Password wajib diisi!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid!";
    } else {
        $query = mysqli_prepare($conn, "SELECT * FROM users WHERE email = ?");
        mysqli_stmt_bind_param($query, "s", $email);
        mysqli_stmt_execute($query);
        $result = mysqli_stmt_get_result($query);
        $user = mysqli_fetch_assoc($result);

        if ($user && password_verify($password, $user['password'])) {

            // Simpan session
            $_SESSION['user'] = [
                'user_id' => $user['user_id'],
                'nama' => $user['nama'],
                'email' => $user['email'],
                'nim' => $user['nim'],
                'jurusan' => $user['jurusan'],
                'role' => $user['role']
            ];

            // 🔥 MASUKKAN LOG AKTIVITAS
            log_activity($conn, $user['user_id'], "Login sebagai {$user['role']}");

            // Redirect sesuai role
            switch ($user['role']) {
                case 'admin':
                    header("Location: ../pages/admin/dashboard_admin.php");
                    exit;
                case 'petugas_lab':
                    header("Location: ../pages/petugas/dashboard_petugas.php");
                    exit;
                case 'mahasiswa':
                    header("Location: ../pages/mahasiswa/dashboard_mahasiswa.php");
                    exit;
            }

        } else {
            $error = "Email atau password salah!";
        }

        mysqli_stmt_close($query);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - Sistem Peminjaman Lab Teknik</title>
<style>
*{
    box-sizing:border-box;
    font-family:'Poppins',sans-serif
}
body{
    background:#f3f4f6;
    display:flex;
    align-items:center;
    justify-content:center;
    height:100vh;
    margin:0
}
.login-box{
    background:#fff;
    padding:40px;
    border-radius:15px;
    box-shadow:0 5px 15px rgba(0,0,0,0.1);
    width:100%;
    max-width:400px
}
h2{
    text-align:center;
    color:#0D6EFD;
    margin-bottom:25px
}
input{
    width:100%;
    padding:10px;
    margin:10px 0;
    border:1px solid #d1d5db;
    border-radius:8px;
    outline:none;
    transition:0.2s
}
input:focus{
    border-color:#0D6EFD;
    box-shadow:0 0 5px rgba(13,110,253,0.2)
}
button{
    width:100%;
    padding:12px;
    background:#0D6EFD;
    color:#fff;
    border:none;
    border-radius:8px;
    font-size:16px;
    cursor:pointer;
    transition:0.2s
}
button:hover{
    background:#0b5ed7
}
.error{
    background:#fee2e2;
    color:#b91c1c;
    padding:10px;
    border-radius:6px;
    text-align:center;
    margin-bottom:10px
}
.link{
    text-align:center;
    margin-top:10px;
    color:#6b7280
}
.link a{
    color:#0D6EFD;
    text-decoration:none;
    font-weight:500
}
</style>
</head>
<body>
<div class="login-box">
    <h2>🔐 Login Sistem</h2>

    <?php if(!empty($error)) echo "<div class='error'>$error</div>"; ?>

    <form method="post">
        <input type="email" name="email" placeholder="Masukkan Email" required autocomplete="email">
        <input type="password" name="password" placeholder="Masukkan Password" required autocomplete="off">
        <button type="submit" name="login">Masuk</button>
    </form>

    <div class="link">
        Belum punya akun? <a href="register.php">Daftar di sini</a>
    </div>
</div>
</body>
</html>
