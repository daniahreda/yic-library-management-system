<?php
// config/db.php - Database connection (PDO) + shared helpers used by every page.
// Usage: require_once 'config/db.php';  ->  $pdo and all helper functions are available.
date_default_timezone_set('Asia/Riyadh');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ================= Database connection =================
$host     = 'localhost';
$dbname   = 'library_system';
$username = 'root';
$password = '';   // Empty for Laragon default

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ]
    );
    // Use Saudi time so CURDATE() in MySQL matches date() in PHP
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(500);
    die("Database connection failed. Please check server configuration.");
}


// ================= Helpers =================

// ---------- Library rules ----------
const LOAN_DAYS        = 14;  // default loan period in days
const FINE_PER_DAY     = 5;   // SAR per overdue day
const MAX_ACTIVE_LOANS = 3;   // max books a user can hold at the same time
const ACTIVITY_LOG     = __DIR__ . '/../logs/activity.log';

// ---------- PHP File Handling: Audit Logger ----------
function log_activity($event, $details) {
    $dir = dirname(ACTIVITY_LOG);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $line = '[' . date('Y-m-d H:i:s') . '] [' . $event . '] ' . $details . PHP_EOL;
    file_put_contents(ACTIVITY_LOG, $line, FILE_APPEND | LOCK_EX);
}

// ---------- Input & output ----------
function clean_input($data) {
    $data = trim((string) $data);
    $data = stripslashes($data);
    return $data;
}

// Escape output to prevent XSS
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header("Location: $url");
    exit();
}

// ---------- Flash messages (shown once after a redirect) ----------
function set_flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function show_flash() {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<p class="flash flash-' . e($f['type']) . '">' . e($f['message']) . '</p>';
    }
}

// ---------- CSRF protection ----------
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf() {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        die("Invalid request (CSRF token mismatch).");
    }
}

// ---------- Authentication & roles ----------
function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function current_role() {
    return $_SESSION['role'] ?? null;
}

function require_login() {
    if (!is_logged_in()) {
        set_flash('error', 'Please log in first.');
        redirect('index.php');
    }
}

function require_role($role) {
    require_login();
    if (current_role() !== $role) {
        set_flash('error', 'Access denied.');
        redirect(current_role() === 'admin' ? 'admin.php' : 'dashboard.php');
    }
}

// ---------- Library logic ----------
function refresh_overdue($pdo) {
    $pdo->exec("UPDATE loans SET status = 'overdue'
                WHERE status = 'active' AND due_date < CURDATE()");

    $stmt = $pdo->prepare(
        "INSERT INTO fines (loan_id, user_id, amount, status, issued_date)
         SELECT loan_id, user_id, DATEDIFF(CURDATE(), due_date) * :rate, 'unpaid', CURDATE()
         FROM loans WHERE status = 'overdue'
         ON DUPLICATE KEY UPDATE amount = IF(fines.status = 'unpaid', VALUES(amount), fines.amount)"
    );
    $stmt->execute([':rate' => FINE_PER_DAY]);
}

function overdue_days($dueDate) {
    $diff = (strtotime(date('Y-m-d')) - strtotime($dueDate)) / 86400;
    return max(0, (int) $diff);
}

function count_open_loans($pdo, $userId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans
                           WHERE user_id = :uid AND status IN ('active', 'overdue')");
    $stmt->execute([':uid' => $userId]);
    return (int) $stmt->fetchColumn();
}

function has_open_loan($pdo, $userId, $bookId) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans
                           WHERE user_id = :uid AND book_id = :bid AND status IN ('active', 'overdue')");
    $stmt->execute([':uid' => $userId, ':bid' => $bookId]);
    return $stmt->fetchColumn() > 0;
}

/**
 * Create a loan (used by student/admin borrow and admin direct issue).
 * Returns an error message, or null on success.
 */
function create_loan($pdo, $userId, $bookId, $dueDate) {
    if (count_open_loans($pdo, $userId) >= MAX_ACTIVE_LOANS) {
        return "Limit reached: a user can hold at most " . MAX_ACTIVE_LOANS . " books.";
    }
    if (has_open_loan($pdo, $userId, $bookId)) {
        return "This user already has an active loan for this book.";
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("UPDATE books SET available_copies = available_copies - 1
                               WHERE book_id = :bid AND available_copies > 0");
        $stmt->execute([':bid' => $bookId]);
        if ($stmt->rowCount() === 0) {
            $pdo->rollBack();
            return "No copies of this book are available right now.";
        }

        $stmt = $pdo->prepare("INSERT INTO loans (user_id, book_id, borrow_date, due_date, status)
                               VALUES (:uid, :bid, CURDATE(), :due, 'active')");
        $stmt->execute([':uid' => $userId, ':bid' => $bookId, ':due' => $dueDate]);

        $pdo->commit();
        log_activity('LOAN_ISSUED', "User #$userId borrowed Book #$bookId until $dueDate");
        return null;
    } catch (PDOException $ex) {
        $pdo->rollBack();
        return "Could not create the loan. Please try again.";
    }
}

/**
 * Return a loan. If $userId is given, the loan must belong to that user.
 * Returns an error message, or null on success.
 */
function return_loan($pdo, $loanId, $userId = null) {
    $pdo->beginTransaction();
    try {
        $sql = "SELECT * FROM loans WHERE loan_id = :lid AND status IN ('active', 'overdue')";
        $params = [':lid' => $loanId];
        if ($userId !== null) {
            $sql .= " AND user_id = :uid";
            $params[':uid'] = $userId;
        }
        $stmt = $pdo->prepare($sql . " FOR UPDATE");
        $stmt->execute($params);
        $loan = $stmt->fetch();

        if (!$loan) {
            $pdo->rollBack();
            return "Loan not found or already returned.";
        }

        $stmt = $pdo->prepare("UPDATE loans SET status = 'returned', return_date = CURDATE()
                               WHERE loan_id = :lid");
        $stmt->execute([':lid' => $loanId]);

        $stmt = $pdo->prepare("UPDATE books SET available_copies = available_copies + 1
                               WHERE book_id = :bid AND available_copies < total_copies");
        $stmt->execute([':bid' => $loan['book_id']]);

        $days = overdue_days($loan['due_date']);
        if ($days > 0) {
            $stmt = $pdo->prepare(
                "INSERT INTO fines (loan_id, user_id, amount, status, issued_date)
                 VALUES (:lid, :uid, :amount, 'unpaid', CURDATE())
                 ON DUPLICATE KEY UPDATE amount = IF(status = 'unpaid', VALUES(amount), amount)"
            );
            $stmt->execute([
                ':lid'    => $loanId,
                ':uid'    => $loan['user_id'],
                ':amount' => $days * FINE_PER_DAY
            ]);
        }

        $pdo->commit();
        log_activity('LOAN_RETURNED', "Loan #$loanId returned for User #{$loan['user_id']}");
        return null;
    } catch (PDOException $ex) {
        $pdo->rollBack();
        return "Could not return the book. Please try again.";
    }
}

// Emoji cover by category (books table has no cover column)
function book_cover($category) {
    $covers = [
        'Technology'  => '💻',
        'Science'     => '🔬',
        'Literature'  => '📖',
        'Mathematics' => '📐',
        'History'     => '🏛️'
    ];
    return $covers[$category] ?? '📚';
}

function status_badge($status) {
    $labels = ['active' => 'Active', 'overdue' => 'Overdue', 'returned' => 'Returned',
               'unpaid' => 'Unpaid', 'paid' => 'Paid'];
    $class = in_array($status, ['overdue', 'unpaid']) ? 'overdue'
           : (in_array($status, ['returned', 'paid']) ? 'returned' : '');
    return '<span class="status ' . $class . '">' . e($labels[$status] ?? $status) . '</span>';
}

// ---------- Page layout (header + role-based navbar / footer) ----------
function render_header($pageTitle, $pageSubtitle) {
    $role = current_role();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<header>
    <h1>Library Management System</h1>
    <p><?= e($pageSubtitle) ?></p>
</header>

<nav class="navbar">
    <?php if (!$role): ?>
        <a href="index.php">Login</a>
        <a href="index.php?register=1">Register</a>
        <a href="catalog.php">Catalog</a>
    <?php elseif ($role === 'admin'): ?>
        <span class="nav-user">Admin: <strong><?= e($_SESSION['name']) ?></strong></span>
        <a href="admin.php">Admin Dashboard</a>
        <a href="catalog.php">Browse Catalog</a>
        <a href="dashboard.php">My Loans &amp; Fines</a>
        <a href="logout.php">Logout</a>
    <?php else: ?>
        <span class="nav-user">Student: <strong><?= e($_SESSION['name']) ?></strong></span>
        <a href="catalog.php">Catalog</a>
        <a href="dashboard.php">My Loans &amp; Fines</a>
        <a href="logout.php">Logout</a>
    <?php endif; ?>
</nav>
    <?php
}

function render_footer() {
    ?>
<footer>
    <p>Library Management System &copy; 2026</p>
</footer>

<script src="js/main.js"></script>
</body>
</html>
    <?php
}
