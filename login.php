<?php
require __DIR__ . '/includes/helpers.php';

// Jika sudah login, langsung masuk ke dashboard
if (user()) {
    redirect(home_for(user()['role']));
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Memeriksa keamanan formulir
    csrf_check();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {

        // Cari akun. Mahasiswa boleh masuk memakai username ATAU NIM.
        // Akun admin dan pengurus tetap memakai username.
        $data = q(
            "SELECT users.*, students.id AS student_id,
                    students.nama AS student_nama
             FROM users
             LEFT JOIN students ON students.user_id = users.id
             WHERE users.username = ?
                OR (users.role = 'mahasiswa' AND students.nim = ?)
             ORDER BY (users.username = ?) DESC
             LIMIT 1",
            [$username, $username, $username]
        );

        $akun = $data[0] ?? null;

        if (!$akun) {
            $error = 'Username atau password salah.';

        } elseif ($akun['status'] !== 'aktif') {
            $error = 'Akun kamu sedang tidak aktif.';

        } elseif (
            $akun['locked_until'] &&
            strtotime($akun['locked_until']) > time()
        ) {
            $error = 'Akun terkunci sementara. Silakan coba lagi nanti.';

        } elseif (!password_verify($password, $akun['password_hash'])) {

            // Menghitung percobaan login yang gagal
            q(
                "UPDATE users
                 SET failed_attempts = failed_attempts + 1,
                     locked_until = CASE
                         WHEN failed_attempts + 1 >= 5
                         THEN DATE_ADD(NOW(), INTERVAL 10 MINUTE)
                         ELSE NULL
                     END
                 WHERE id = ?",
                [$akun['id']]
            );

            $error = 'Username atau password salah.';

        } else {

            // Membuat ID session baru
            session_regenerate_id(true);

            // Menyimpan identitas pengguna
            $session = [
                'id' => (int) $akun['id'],
                'role' => $akun['role'],
                'username' => $akun['username'],
                'nama' => $akun['username'],
                'class_ids' => [],
                'student_id' => null
            ];

            // Mengambil data ustazah
            if ($akun['role'] === 'pengurus') {

                $staff = q(
                    'SELECT s.nama, sc.class_id
                     FROM staff s
                     LEFT JOIN staff_classes sc
                     ON sc.staff_id = s.id
                     WHERE s.user_id = ?',
                    [$akun['id']]
                );

                $session['nama'] = $staff[0]['nama'] ?? $akun['username'];

                $session['class_ids'] = array_map(
                    'intval',
                    array_filter(array_column($staff, 'class_id'))
                );

            }

            // Mengambil data mahasiswa dari hasil pencarian akun di atas.
            elseif ($akun['role'] === 'mahasiswa') {

                if (empty($akun['student_id'])) {
                    $error = 'Akun belum terhubung ke data mahasiswa. Hubungi admin.';
                } else {
                    $session['nama'] = $akun['student_nama'];
                    $session['student_id'] = (int) $akun['student_id'];

                    $kelas = q(
                        "SELECT class_id FROM class_members
                         WHERE student_id = ? AND status = 'aktif'",
                        [$akun['student_id']]
                    );

                    $session['class_ids'] = array_map(
                        'intval',
                        array_column($kelas, 'class_id')
                    );
                }

            } else {
                $session['nama'] = 'Administrator';
            }

            // Akun mahasiswa tanpa profil tidak boleh masuk dashboard.
            if ($akun['role'] === 'mahasiswa' && empty($session['student_id'])) {
                // Pesan error sudah disiapkan di atas.
            } else {
                // Menyimpan session pengguna
                $_SESSION['user'] = $session;

                // Mereset percobaan login
                q(
                'UPDATE users
                 SET failed_attempts = 0,
                     locked_until = NULL,
                     last_login = NOW()
                 WHERE id = ?',
                [$akun['id']]
            );

            // Mencatat aktivitas login
                log_activity('login');

                // Masuk sesuai hak akses
                redirect(home_for($akun['role']));
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - BAHASAQU</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            min-height: 100vh;
            background: #f1f5f9;
        }

        .login-container {
            min-height: 100vh;
            display: flex;
        }

        /* BAGIAN KIRI */

        .login-left {
            width: 50%;
            background: linear-gradient(135deg, #102b50, #1e4d83);
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 65px;
            position: relative;
            overflow: hidden;
        }

        .brand {
            font-size: 27px;
            font-weight: 800;
            margin-bottom: 65px;
            letter-spacing: 1px;
        }

        .brand i {
            color: #8dc5ff;
            margin-right: 8px;
        }

        .login-left h1 {
            font-size: 38px;
            font-weight: 700;
            line-height: 1.4;
            margin-bottom: 18px;
        }

        .login-left p {
            color: #d6e5f5;
            font-size: 14px;
            line-height: 1.9;
            max-width: 480px;
        }

        .illustration {
            margin-top: 45px;
            display: flex;
            gap: 20px;
        }

        .language-box {
            width: 115px;
            height: 105px;
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 43px;
            font-weight: 700;
        }

        .left-footer {
            margin-top: 65px;
            font-size: 12px;
            color: #b8cde3;
        }

        /* BAGIAN KANAN */

        .login-right {
            width: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px;
        }

        .login-box {
            width: 100%;
            max-width: 420px;
        }

        .login-box h2 {
            font-size: 30px;
            font-weight: 700;
            color: #172b4d;
            margin-bottom: 8px;
        }

        .subtitle {
            color: #8994a5;
            font-size: 13px;
            margin-bottom: 35px;
        }

        .form-label {
            color: #334155;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .form-control {
            height: 49px;
            border: 1px solid #dce3ec;
            border-radius: 9px;
            font-size: 13px;
            padding: 12px 15px;
        }

        .form-control:focus {
            border-color: #2866a5;
            box-shadow: 0 0 0 3px rgba(40,102,165,0.1);
        }

        .password-group .form-control {
            border-radius: 9px 0 0 9px;
        }

        .password-group .btn {
            border: 1px solid #dce3ec;
            border-left: none;
            background: white;
            color: #64748b;
            border-radius: 0 9px 9px 0;
        }

        .btn-login {
            width: 100%;
            height: 49px;
            background: #1e4d83;
            border: none;
            border-radius: 9px;
            color: white;
            font-size: 14px;
            font-weight: 600;
            transition: 0.3s;
        }

        .btn-login:hover {
            background: #102b50;
            color: white;
        }

        .alert {
            font-size: 12px;
            border-radius: 9px;
        }

        .register-text {
            font-size: 12px;
            color: #8994a5;
        }

        .register-text a {
            color: #1e4d83;
            font-weight: 600;
            text-decoration: none;
        }

        .register-text a:hover {
            text-decoration: underline;
        }

        .security-info {
            margin-top: 30px;
            text-align: center;
            font-size: 11px;
            color: #9aa5b5;
        }

        /* TAMPILAN HP */

        @media (max-width: 768px) {

            .login-container {
                flex-direction: column;
            }

            .login-left {
                width: 100%;
                padding: 35px 25px;
                min-height: 290px;
            }

            .brand {
                margin-bottom: 30px;
                font-size: 22px;
            }

            .login-left h1 {
                font-size: 27px;
            }

            .login-left p {
                font-size: 12px;
            }

            .illustration {
                margin-top: 20px;
            }

            .language-box {
                width: 75px;
                height: 65px;
                font-size: 30px;
            }

            .left-footer {
                margin-top: 25px;
            }

            .login-right {
                width: 100%;
                padding: 45px 25px;
            }

            .login-box h2 {
                font-size: 26px;
            }
        }
    </style>
</head>

<body>

<div class="login-container">

    <!-- BAGIAN KIRI -->
    <section class="login-left">

        <div class="brand">
            <i class="bi bi-translate"></i>
            BAHASAQU
        </div>

        <h1>
            Selamat Datang<br>
            di BAHASAQU
        </h1>

        <p>
            Sistem informasi untuk mengelola kegiatan pembelajaran
            Bahasa Inggris dan Bahasa Arab di asrama.

            Mulai dari jadwal, absensi, perizinan, kas, materi,
            hingga tugas dalam satu tempat.
        </p>

        <div class="illustration">

            <div class="language-box">
                Aa
            </div>

            <div class="language-box">
                ع
            </div>

        </div>

        <div class="left-footer">
            © 2026 BAHASAQU. Sistem Informasi Pembelajaran Bahasa.
        </div>

    </section>


    <!-- BAGIAN KANAN -->
    <section class="login-right">

        <div class="login-box">

            <h2>Masuk</h2>

            <p class="subtitle">
                Silakan masuk menggunakan akun BAHASAQU kamu.
            </p>

            <!-- PESAN ERROR -->
            <?php if ($error): ?>

                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-circle me-2"></i>
                    <?= e($error) ?>
                </div>

            <?php endif; ?>


            <!-- FORM LOGIN -->
            <form method="POST">

                <?= csrf_field() ?>

                <div class="mb-3">

                    <label class="form-label">
                        Username
                    </label>

                    <input
                        type="text"
                        name="username"
                        class="form-control"
                        placeholder="Masukkan username"
                        value="<?= e($username) ?>"
                        autocomplete="username"
                        required
                        autofocus
                    >

                </div>


                <div class="mb-4">

                    <label class="form-label">
                        Password
                    </label>

                    <div class="input-group password-group">

                        <input
                            type="password"
                            name="password"
                            id="password"
                            class="form-control"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="btn"
                            onclick="togglePassword()"
                            aria-label="Tampilkan atau sembunyikan password"
                        >
                            <i class="bi bi-eye" id="eyeIcon"></i>
                        </button>

                    </div>

                </div>


                <button type="submit" class="btn-login">
                    <i class="bi bi-box-arrow-in-right me-2"></i>
                    Masuk ke Akun
                </button>

            </form>


            <div class="text-center mt-4 register-text">

                Belum mempunyai akun?

                <a href="register.php">
                    Daftar sebagai mahasiswa
                </a>

            </div>


            <div class="security-info">
                <i class="bi bi-shield-lock me-1"></i>
                Login aman dengan sistem verifikasi akun BAHASAQU.
            </div>

        </div>

    </section>

</div>


<script>

// Menampilkan dan menyembunyikan password
function togglePassword() {

    const password = document.getElementById('password');
    const icon = document.getElementById('eyeIcon');

    if (password.type === 'password') {

        password.type = 'text';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');

    } else {

        password.type = 'password';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');

    }

}

</script>

</body>
</html>
