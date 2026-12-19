<?php
/**
 * admin_login
 * Staff/admin login page (checks the `admins` table). This is the live,
 * database-backed version.
 * Login is now blocked until the admin's email is verified, and any
 * admin with must_change_password=1 is redirected to
 * admin_change_password before reaching their dashboard. Requires
 * the `admins.must_change_password` / `email_verified_at` /
 * `verification_token` columns added in db_migrations.sql.
 * NOTE: "admin login.html" is a static duplicate of this page's markup
 * with no PHP logic - likely a leftover design draft. It can't actually
 * log anyone in, so it's a candidate for removal.
 * Access: public form, staff-only destination.
 */

require_once __DIR__ . '/../private/bootstrap.php';
pca_session_start('PCA_OFFICE');
pca_force_https();

require_once __DIR__ . '/../private/db.php';

$error = '';
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  csrf_verify();
  $usernameInput = trim((string) ($_POST['username'] ?? ''));
  $passwordInput = (string) ($_POST['password'] ?? '');
  $generic = "Invalid username or password, or the account is temporarily locked. Please try again.";

  if (pca_rate_limited($conn, 'admin_login', 10, 900) || $usernameInput === '' || $passwordInput === '' || strlen($passwordInput) > 200) {
    $error = $generic;
  } elseif (pca_check_lockout($conn, 'admins', 'username', $usernameInput)) {
    pca_burn_password_check($passwordInput);
    $error = $generic;
  } else {
    $stmt = $conn->prepare("SELECT id, username, password, role, fullname, must_change_password, email_verified_at FROM admins WHERE username = ?");
    $stmt->bind_param("s", $usernameInput);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row && password_verify($passwordInput, $row['password'])) {
      $role = pca_norm_role($row['role']);
      if (empty($row['email_verified_at'])) {
        $error = "Please verify your email before logging in. Check your inbox for the verification link we sent when your account was created.";
      } elseif ($role === '') {
        $error = $generic;
      } else {
        pca_reset_attempts($conn, 'admins', (int) $row['id']);
        pca_session_login_rotate();
        $_SESSION['admin_id'] = (int) $row['id'];
        $_SESSION['username'] = $row['username'];
        $_SESSION['role'] = $role;
        $_SESSION['fullname'] = !empty($row['fullname']) ? $row['fullname'] : $row['username'];
        $_SESSION['last_activity'] = time();
        $_SESSION['login_time'] = time();
        pca_log_admin_action($conn, (int) $row['id'], 'admin_login', 'Signed in');
        if ((int) $row['must_change_password'] === 1) {
          header("Location: admin_change_password");
        } else {
          header("Location: " . pca_role_home($role));
        }
        exit();
      }
    } else {
      if (!$row) { pca_burn_password_check($passwordInput); }
      pca_register_failed_attempt($conn, 'admins', 'username', $usernameInput);
      pca_rate_hit($conn, 'admin_login');
      $error = $generic;
    }
  }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>PCA Admin Login</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <style>
    :root {
      --primary: #002366;
      --accent: #FFD700;
      --light-bg: #F5F9FC;
      --text-color: #333333;
      --light-text: #FFFFFF;
    }

    body {
      margin: 0;
      font-family: "Segoe UI", sans-serif;
      background-color: var(--light-bg);
      color: var(--text-color);
      padding: 20px;
    }

    .form-container {
      display: flex;
      flex-direction: column;
      align-items: center;
      margin-top: 20px;
    }

    .logo-container {
      text-align: center;
      margin-bottom: 20px;
    }

    /* Logo is now static */
    .logo-container img {
      height: 160px;
      max-width: 300px;
      width: auto;
      border-radius: 10px;
      pointer-events: none; /* completely static */
      cursor: default;
    }

    .login-box {
      background: white;
      max-width: 400px;
      width: 100%;
      margin: 0 auto;
      padding: 30px;
      border-radius: 10px;
      box-shadow: 0 0 10px rgba(0,0,0,0.1);
    }

    .login-box h2 {
      text-align: center;
      color: var(--primary);
      margin-bottom: 20px;
    }

    label {
      display: block;
      margin-top: 15px;
      font-weight: bold;
    }

    input[type="text"], input[type="password"] {
      width: 100%;
      padding: 10px;
      margin-top: 5px;
      border: 1px solid #ccc;
      border-radius: 5px;
    }

    .password-wrapper {
      position: relative;
    }

    .password-wrapper i {
      position: absolute;
      top: 50%;
      right: 10px;
      transform: translateY(-50%);
      cursor: pointer;
      color: #777;
    }

    button {
      width: 100%;
      padding: 12px;
      background: var(--primary);
      color: white;
      border: none;
      margin-top: 20px;
      border-radius: 5px;
      font-weight: bold;
      cursor: pointer;
    }

    .error {
      color: red;
      text-align: center;
      margin-top: 10px;
    }

    /* Removed back-link styles since link is gone */
  </style>
</head>
<body>

  <div class="form-container">
    <!-- Static Logo -->
    <div class="logo-container">
      <img src="assets/PCA logo.webp" alt="PCA Logo" />
    </div>

    <!-- Login Form -->
    <div class="login-box">
      <h2>Admin Login</h2>

      <?php if (!empty($error)) echo "<p class='error'>" . e($error) . "</p>"; ?>

      <form method="POST">
        <?= csrf_field() ?>
        <label for="username">Username:</label>
        <input type="text" id="username" name="username" required>

        <label for="password">Password:</label>
        <div class="password-wrapper">
          <input type="password" id="password" name="password" required>
          <i class="fa fa-eye-slash" id="togglePassword"></i>
        </div>

        <button type="submit">Login</button>
      </form>
    </div>
  </div>

  <script>
    const togglePassword = document.getElementById("togglePassword");
    const passwordInput = document.getElementById("password");

    togglePassword.addEventListener("click", () => {
      const isHidden = passwordInput.type === "password";
      passwordInput.type = isHidden ? "text" : "password";
      togglePassword.classList.toggle("fa-eye-slash", !isHidden);
      togglePassword.classList.toggle("fa-eye", isHidden);
    });
  </script>

</body>
</html>



