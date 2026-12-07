<?php
// index.php - Login + student registration (index.php?register=1)
require_once 'config/db.php';

if (is_logged_in()) {
    redirect(current_role() === 'admin' ? 'admin.php' : 'dashboard.php');
}

$showRegister = isset($_GET['register']) || ($_POST['form'] ?? '') === 'register';
$errors = [];
$name = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email    = clean_input($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email.";
    }

    // ---------- Register ----------
    if ($showRegister) {
        $name    = clean_input($_POST['name'] ?? '');
        $confirm = $_POST['confirm_password'] ?? '';

        if (!preg_match("/^[a-zA-Z\p{Arabic}' -]{3,100}$/u", $name)) {
            $errors[] = "Name must be 3-100 letters.";
        }
        if (strlen($password) < 6) {
            $errors[] = "Password must be at least 6 characters.";
        } elseif ($password !== $confirm) {
            $errors[] = "Passwords do not match.";
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
            $stmt->execute([':email' => $email]);
            if ($stmt->fetchColumn() > 0) {
                $errors[] = "This email is already registered.";
            }
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role)
                                   VALUES (:name, :email, :hash, 'student')");
            $stmt->execute([
                ':name'  => $name,
                ':email' => $email,
                ':hash'  => password_hash($password, PASSWORD_DEFAULT)
            ]);
            log_activity('REGISTER', "New student registered: $email");
            set_flash('success', 'Account created! You can log in now.');
            redirect('index.php');
        }

    // ---------- Login ----------
    } else {
        if ($password === '') {
            $errors[] = "Please enter your password.";
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare("SELECT user_id, name, password_hash, role FROM users WHERE email = :email");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);   // prevent session fixation
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = $user['role'];

                log_activity('LOGIN', "User #{$user['user_id']} ($email) logged in as {$user['role']}");
                redirect($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php');
            }
            $errors[] = "Invalid email or password.";
        }
    }
}

render_header($showRegister ? 'Register' : 'Library Management System',
              $showRegister ? 'Create a Student Account' : 'Your Digital Library');
?>

<main>
    <section class="login-container">

        <?php show_flash(); ?>
        <?php foreach ($errors as $error): ?>
            <p class="flash flash-error"><?= e($error) ?></p>
        <?php endforeach; ?>

        <?php if ($showRegister): ?>
            <h2>Create Account</h2>
            <p>Register as a student</p>

            <form id="registerForm" method="post" action="index.php?register=1" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="register">

                <label for="name">Full Name:</label>
                <input type="text" id="name" name="name" value="<?= e($name) ?>"
                       placeholder="Enter your full name" required>

                <label for="email">Email:</label>
                <input type="email" id="email" name="email" value="<?= e($email) ?>"
                       placeholder="Enter your email" required>

                <label for="password">Password:</label>
                <input type="password" id="password" name="password"
                       placeholder="At least 6 characters" required>

                <label for="confirm_password">Confirm Password:</label>
                <input type="password" id="confirm_password" name="confirm_password"
                       placeholder="Repeat your password" required>

                <button type="submit">Register</button>
            </form>

            <p class="form-switch">Already have an account? <a href="index.php">Login</a></p>

        <?php else: ?>
            <h2>Welcome Back!</h2>
            <p>Login to your account</p>

            <form id="loginForm" method="post" action="index.php" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form" value="login">

                <label for="email">Email:</label>
                <input type="email" id="email" name="email" value="<?= e($email) ?>"
                       placeholder="Enter your email" required>

                <label for="password">Password:</label>
                <input type="password" id="password" name="password"
                       placeholder="Enter your password" required>

                <button type="submit">Login</button>
            </form>

            <p class="form-switch">New student? <a href="index.php?register=1">Create an account</a></p>
        <?php endif; ?>

    </section>
</main>

<?php render_footer(); ?>
