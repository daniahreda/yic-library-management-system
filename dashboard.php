<?php
// dashboard.php - Personal loans, fines and history (Students & Admins)
require_once 'config/db.php';
require_login();

$userId = $_SESSION['user_id'];
$role   = current_role();

// Return a book (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $error = return_loan($pdo, (int) ($_POST['loan_id'] ?? 0), $userId);
    set_flash($error ? 'error' : 'success', $error ?: 'Book returned. Thank you!');
    redirect('dashboard.php');
}

refresh_overdue($pdo);

$stmt = $pdo->prepare("SELECT l.*, b.title, b.author FROM loans l
                       JOIN books b ON l.book_id = b.book_id
                       WHERE l.user_id = :uid AND l.status IN ('active', 'overdue')
                       ORDER BY l.due_date");
$stmt->execute([':uid' => $userId]);
$activeLoans = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT f.*, b.title FROM fines f
                       JOIN loans l ON f.loan_id = l.loan_id
                       JOIN books b ON l.book_id = b.book_id
                       WHERE f.user_id = :uid ORDER BY f.status ASC, f.issued_date DESC");
$stmt->execute([':uid' => $userId]);
$fines = $stmt->fetchAll();

$unpaidTotal = 0;
foreach ($fines as $fine) {
    if ($fine['status'] === 'unpaid') {
        $unpaidTotal += $fine['amount'];
    }
}

$stmt = $pdo->prepare("SELECT l.*, b.title FROM loans l
                       JOIN books b ON l.book_id = b.book_id
                       WHERE l.user_id = :uid AND l.status = 'returned'
                       ORDER BY l.return_date DESC");
$stmt->execute([':uid' => $userId]);
$history = $stmt->fetchAll();

render_header($role === 'admin' ? 'My Loans & Fines' : 'Student Dashboard',
              $role === 'admin' ? 'Admin Personal Borrowings' : 'Student Portal');
?>

<main class="dashboard-container">
    <h2><?= $role === 'admin' ? 'My Loans &amp; Fines' : 'Student Dashboard' ?></h2>
    <p id="welcomeMessage">Welcome, <?= e($_SESSION['name']) ?>!</p>

    <?php show_flash(); ?>

    <section class="dashboard-section">
        <h3>My Borrowed Books (<?= count($activeLoans) ?> / <?= MAX_ACTIVE_LOANS ?>)</h3>

        <?php if (!$activeLoans): ?>
            <p>You have no borrowed books.</p>
        <?php endif; ?>

        <?php foreach ($activeLoans as $loan): ?>
            <div class="loan-card">
                <h4><?= e($loan['title']) ?></h4>
                <p>Author: <?= e($loan['author']) ?></p>
                <p>Borrow Date: <?= e($loan['borrow_date']) ?></p>
                <p>Due Date: <?= e($loan['due_date']) ?></p>
                <?= status_badge($loan['status']) ?>
                <?php if ($loan['status'] === 'overdue'): ?>
                    <p class="overdue-note"><?= overdue_days($loan['due_date']) ?> days late</p>
                <?php endif; ?>
                <form method="post" action="dashboard.php" class="confirm-form" data-confirm="Return this book?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="loan_id" value="<?= (int) $loan['loan_id'] ?>">
                    <button type="submit" class="return-button">Return Book</button>
                </form>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="dashboard-section">
        <h3>My Fines</h3>

        <?php if (!$fines): ?>
            <p>No fines. Keep returning books on time!</p>
        <?php else: ?>
            <div class="fine-card">
                <p>Total Unpaid (<?= FINE_PER_DAY ?> SAR per late day)</p>
                <h2><?= number_format($unpaidTotal, 2) ?> SAR</h2>
            </div>
            <?php foreach ($fines as $fine): ?>
                <div class="history-card">
                    <p><strong><?= e($fine['title']) ?></strong></p>
                    <p>Amount: <?= number_format($fine['amount'], 2) ?> SAR — Issued: <?= e($fine['issued_date']) ?></p>
                    <?= status_badge($fine['status']) ?>
                </div>
            <?php endforeach; ?>
            <p class="hint">Unpaid fines are paid at the library desk.</p>
        <?php endif; ?>
    </section>

    <section class="dashboard-section">
        <h3>Borrowing History</h3>

        <?php if (!$history): ?>
            <p>No borrowing history yet.</p>
        <?php endif; ?>

        <?php foreach ($history as $loan): ?>
            <div class="history-card">
                <p><strong><?= e($loan['title']) ?></strong></p>
                <p>Borrowed: <?= e($loan['borrow_date']) ?> — Returned: <?= e($loan['return_date']) ?></p>
                <?= status_badge('returned') ?>
            </div>
        <?php endforeach; ?>
    </section>

    <a href="catalog.php" class="back-link">Browse Books</a>
</main>

<?php render_footer(); ?>
