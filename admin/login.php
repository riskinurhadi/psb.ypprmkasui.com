<?php
session_start();
require_once '../config.php';

// Jika sudah login, tendang ke index
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header("Location: index.php");
    exit;
}

$error = '';
$conn->set_charset("utf8mb4");

// ------------------------------------------------------------
// PROSES LOGIN MANUAL (USERNAME & PASSWORD)
// ------------------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['username'])) {
    $username = mysqli_real_escape_string($conn, trim($_POST['username']));
    $password = trim($_POST['password']);

    $query = "SELECT * FROM users WHERE username = '$username'";
    $result = $conn->query($query);

    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        $is_password_correct = false;
        
        if (strlen($user['password']) == 32) {
            if (md5($password) === $user['password']) {
                $is_password_correct = true;
            }
        } else {
            if (password_verify($password, $user['password'])) {
                $is_password_correct = true;
            }
        }

        if ($is_password_correct) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['nama_lengkap'] = $user['nama_lengkap'];

            header("Location: index.php");
            exit;
        } else {
            $error = 'Password salah!';
        }
    } else {
        $error = 'Username tidak ditemukan!';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Administrator - PSB RM</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    
    <style>
        :root {
            --primary-green: #0da15b;
            --primary-hover: #087d46;
            --text-dark: #1f2937;
            --text-muted: #6b7280;
            --border-color: #d1d5db;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #e0f2fe 0%, #dcfce7 50%, #f0fdf4 100%);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        /* Container Login Utama */
        .login-card {
            background-color: #ffffff;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.06);
            width: 100%;
            max-width: 420px;
            padding: 45px 40px;
        }

        .login-title {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--text-dark);
            text-align: center;
            margin-bottom: 8px;
        }
        
        .login-subtitle {
            font-size: 0.9rem;
            color: var(--text-muted);
            text-align: center;
            margin-bottom: 35px;
        }

        .form-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 6px;
        }

        .input-group-custom {
            position: relative;
            margin-bottom: 20px;
        }

        .form-control {
            border-radius: 10px;
            padding: 12px 16px;
            font-size: 0.95rem;
            border: 1px solid var(--border-color);
            background-color: #f9fafb;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: var(--primary-green);
            box-shadow: 0 0 0 4px rgba(13, 161, 91, 0.1);
            background-color: #ffffff;
            outline: none;
        }

        .pwd-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            cursor: pointer;
            z-index: 10;
        }

        .btn-login {
            background-color: var(--primary-green);
            color: white;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            font-size: 1rem;
            border: none;
            width: 100%;
            transition: 0.3s;
            margin-top: 10px;
        }

        .btn-login:hover {
            background-color: var(--primary-hover);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(13, 161, 91, 0.2);
        }

        .footer-text {
            text-align: center;
            margin-top: 25px;
            font-size: 0.85rem;
            color: var(--text-muted);
        }
        
        .alert-custom {
            font-size: 0.85rem;
            border-radius: 10px;
            padding: 10px 15px;
            margin-bottom: 25px;
        }

        @media (max-width: 576px) {
            .login-card { padding: 35px 25px; border-radius: 15px; }
            body { padding: 20px; }
        }
    </style>
</head>
<body>

    <!-- Main Card -->
    <div class="login-card">
        <h1 class="login-title">Selamat Datang!</h1>
        <p class="login-subtitle">Silakan masukkan detail akun Anda.</p>

        <?php if(!empty($error)): ?>
            <div class="alert alert-danger alert-custom d-flex align-items-center gap-2" role="alert">
                <i class="fas fa-exclamation-circle"></i>
                <div><?= $error ?></div>
            </div>
        <?php endif; ?>

        <form action="" method="POST">
            <!-- Username Input -->
            <label class="form-label">Username</label>
            <div class="input-group-custom">
                <input type="text" class="form-control" name="username" placeholder="Masukkan username Anda" required autocomplete="off">
            </div>

            <!-- Password Input -->
            <label class="form-label">Password</label>
            <div class="input-group-custom">
                <input type="password" class="form-control" id="password" name="password" placeholder="Masukkan password" required>
                <i class="fas fa-eye-slash pwd-toggle" id="toggleIcon" onclick="togglePassword()"></i>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="rememberMe">
                    <label class="form-check-label text-muted" for="rememberMe" style="font-size: 0.85rem;">Ingat Saya</label>
                </div>
            </div>

            <!-- Submit Button -->
            <button type="submit" class="btn btn-login">
                Masuk <i class="fas fa-sign-in-alt ms-1"></i>
            </button>
        </form>

    </div>
    
    <div class="footer-text">
        &copy; <?= date('Y') ?> Raudlatul Muta'allimin | Sistem Penerimaan Santri Baru Versi 1.0.2
    </div>

    <script>
        function togglePassword() {
            var pwd = document.getElementById("password");
            var icon = document.getElementById("toggleIcon");
            if (pwd.type === "password") {
                pwd.type = "text";
                icon.classList.remove("fa-eye-slash");
                icon.classList.add("fa-eye");
            } else {
                pwd.type = "password";
                icon.classList.remove("fa-eye");
                icon.classList.add("fa-eye-slash");
            }
        }
    </script>
</body>
</html>