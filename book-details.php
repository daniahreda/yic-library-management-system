<?php
// book-details.php - Book details & borrow (5th Core Page)
require_once 'config/db.php';

// ================= Borrow (POST, logged-in students & admins) =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_login();

    $bookId  = (int) ($_POST['book_id'] ?? 0);
    $dueDate = date('Y-m-d', strtotime('+' . LOAN_DAYS . ' days'));
    $error   = create_loan($pdo, $_SESSION['user_id'], $bookId, $dueDate);

    set_flash($error ? 'error' : 'success', $error ?: 'Book borrowed successfully! Due date: ' . $dueDate);
    redirect('book-details.php?id=' . $bookId);
}

$role   = current_role();
$bookId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM books WHERE book_id = :id");
$stmt->execute([':id' => $bookId]);
$book = $stmt->fetch();

if (!$book) {
    set_flash('error', 'Book not found.');
    redirect('catalog.php');
}

$alreadyBorrowed = is_logged_in() && has_open_loan($pdo, $_SESSION['user_id'], $bookId);

render_header('Book Details', 'Book Details');
?>

<main class="details-container">
    <section class="details-card">
        <div class="details-cover"><?= book_cover($book['category']) ?></div>

        <div class="details-info">
            <h2><?= e($book['title']) ?></h2>
            <p><strong>Author:</strong> <?= e($book['author']) ?></p>
            <p><strong>Category:</strong> <?= e($book['category']) ?></p>
            <p><strong>ISBN:</strong> <?= e($book['isbn']) ?></p>
            <p><strong>Total Copies:</strong> <?= (int) $book['total_copies'] ?></p>

            <p class="availability <?= $book['available_copies'] > 0 ? 'in-stock' : 'out-of-stock' ?>">
                Available Copies: <?= (int) $book['available_copies'] ?>
            </p>

            <?php show_flash(); ?>

            <?php if (is_logged_in()): ?>
                <?php if ($alreadyBorrowed): ?>
                    <button id="borrowBtn" disabled>Book Borrowed</button>
                    <p id="borrowMessage">You currently have an active loan for this book.</p>
                <?php elseif ($book['available_copies'] < 1): ?>
                    <button id="borrowBtn" disabled>Unavailable</button>
                    <p id="borrowMessage">All copies of this book are currently loaned out.</p>
                <?php else: ?>
                    <form method="post" action="book-details.php" class="confirm-form" data-confirm="Borrow this book for <?= LOAN_DAYS ?> days?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="book_id" value="<?= (int) $bookId ?>">
                        <button type="submit" id="borrowBtn">Borrow Book (<?= LOAN_DAYS ?> days)</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <a href="index.php" class="book-button">Log in to borrow</a>
            <?php endif; ?>

            <a href="catalog.php" class="book-button">Back to Catalog</a>
        </div>
    </section>
</main>

<?php render_footer(); ?>
