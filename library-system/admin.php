<?php
// admin.php - Admin / Librarian console
// GET  -> shows the dashboard (stats, student search + profile, books, loans, overdue)
// POST -> runs one action (issue_loan, return_loan, pay_fine, add_student, save_book, delete_book),
//         then redirects back (Post/Redirect/Get) so refreshing never repeats an action.
require_once 'config/db.php';
require_role('admin');

// Build the URL to go back to after an action
function admin_url($userId = 0, $q = '', $anchor = 'loans') {
    $params = [];
    if ($q !== '') { $params['q'] = $q; }
    if ($userId)   { $params['student'] = $userId; $anchor = 'profile'; }
    return 'admin.php' . ($params ? '?' . http_build_query($params) : '') . '#' . $anchor;
}

// ================= Actions (POST) =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';
    $userId = (int) ($_POST['user_id'] ?? 0);
    $q      = clean_input($_POST['q'] ?? '');

    switch ($action) {

        // ----- Issue a book to a student or admin -----
        case 'issue_loan':
            $bookId  = (int) ($_POST['book_id'] ?? 0);
            $dueDate = clean_input($_POST['due_date'] ?? '');

            $stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = :id");
            $stmt->execute([':id' => $userId]);
            $targetRole = $stmt->fetchColumn();
            $d = DateTime::createFromFormat('Y-m-d', $dueDate);

            if (!$targetRole) {
                set_flash('error', 'User not found.');
                redirect(admin_url(0, $q, 'loans'));
            } elseif (!$d || $d->format('Y-m-d') !== $dueDate || $dueDate < date('Y-m-d')) {
                set_flash('error', 'Please choose a valid due date (today or later).');
            } elseif ($bookId <= 0) {
                set_flash('error', 'Please select a book.');
            } else {
                $error = create_loan($pdo, $userId, $bookId, $dueDate);
                set_flash($error ? 'error' : 'success', $error ?: "Book issued successfully. Due on $dueDate.");
            }
            redirect($targetRole === 'admin' ? admin_url(0, $q, 'loans') : admin_url($userId, $q));

        // ----- Return a book -----
        case 'return_loan':
            $error = return_loan($pdo, (int) ($_POST['loan_id'] ?? 0));
            set_flash($error ? 'error' : 'success', $error ?: 'Book returned successfully.');
            redirect(admin_url($userId, $q));

        // ----- Mark a fine as paid -----
        case 'pay_fine':
            $fineId = (int) ($_POST['fine_id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE fines SET status = 'paid' WHERE fine_id = :id AND status = 'unpaid'");
            $stmt->execute([':id' => $fineId]);
            if ($stmt->rowCount()) {
                log_activity('FINE_PAID', "Fine #$fineId marked paid by Admin #{$_SESSION['user_id']}");
            }
            set_flash($stmt->rowCount() ? 'success' : 'error',
                      $stmt->rowCount() ? 'Fine marked as paid.' : 'Fine not found or already paid.');
            redirect(admin_url($userId, $q));

        // ----- Create a student account -----
        case 'add_student':
            $name     = clean_input($_POST['name'] ?? '');
            $email    = clean_input($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            $errors = [];
            if (!preg_match("/^[a-zA-Z\p{Arabic}' -]{3,100}$/u", $name)) { $errors[] = "Name must be 3-100 letters."; }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL))               { $errors[] = "Invalid email."; }
            if (strlen($password) < 6)                                    { $errors[] = "Password must be at least 6 characters."; }

            if (!$errors) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
                $stmt->execute([':email' => $email]);
                if ($stmt->fetchColumn() > 0) { $errors[] = "This email is already registered."; }
            }

            if ($errors) {
                set_flash('error', implode(' ', $errors));
                redirect(admin_url(0, '', 'students'));
            }

            $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role)
                                   VALUES (:name, :email, :hash, 'student')");
            $stmt->execute([':name' => $name, ':email' => $email,
                            ':hash' => password_hash($password, PASSWORD_DEFAULT)]);
            $newId = (int) $pdo->lastInsertId();
            log_activity('STUDENT_ADDED', "Admin #{$_SESSION['user_id']} added Student #$newId ($email)");
            set_flash('success', "Student \"$name\" added.");
            redirect(admin_url($newId));

        // ----- Add or update a book -----
        case 'save_book':
            $bookId   = (int) ($_POST['book_id'] ?? 0);
            $title    = clean_input($_POST['title'] ?? '');
            $author   = clean_input($_POST['author'] ?? '');
            $category = clean_input($_POST['category'] ?? '');
            $isbn     = clean_input($_POST['isbn'] ?? '');
            $copies   = (int) ($_POST['total_copies'] ?? 0);
            $back     = 'admin.php' . ($bookId ? "?edit=$bookId" : '') . '#books';

            $errors = [];
            if ($title === '' || mb_strlen($title, 'UTF-8') > 180)      { $errors[] = "Title is required (max 180)."; }
            if ($author === '' || mb_strlen($author, 'UTF-8') > 120)    { $errors[] = "Author is required (max 120)."; }
            if ($category === '' || mb_strlen($category, 'UTF-8') > 80) { $errors[] = "Category is required (max 80)."; }
            if (!preg_match('/^[0-9X-]{10,30}$/', $isbn))                { $errors[] = "ISBN must be 10-30 digits/dashes."; }
            if ($copies < 1)                                            { $errors[] = "Copies must be at least 1."; }

            if (!$errors) {   // ISBN must be unique
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM books WHERE isbn = :isbn AND book_id <> :id");
                $stmt->execute([':isbn' => $isbn, ':id' => $bookId]);
                if ($stmt->fetchColumn() > 0) { $errors[] = "Another book already uses this ISBN."; }
            }
            if ($errors) {
                set_flash('error', implode(' ', $errors));
                redirect($back);
            }

            if ($bookId) {
                $stmt = $pdo->prepare("SELECT total_copies, available_copies FROM books WHERE book_id = :id");
                $stmt->execute([':id' => $bookId]);
                $book = $stmt->fetch();
                if (!$book) {
                    set_flash('error', 'Book not found.');
                    redirect('admin.php#books');
                }

                $onLoan = $book['total_copies'] - $book['available_copies'];
                if ($copies < $onLoan) {
                    set_flash('error', "Copies cannot be less than active loans ($onLoan).");
                    redirect($back);
                }

                $stmt = $pdo->prepare("UPDATE books SET title = :title, author = :author, category = :category,
                                              isbn = :isbn, total_copies = :copies, available_copies = :available
                                       WHERE book_id = :id");
                $stmt->execute([':title' => $title, ':author' => $author, ':category' => $category,
                                ':isbn' => $isbn, ':copies' => $copies, ':available' => $copies - $onLoan,
                                ':id' => $bookId]);
                log_activity('BOOK_UPDATED', "Admin #{$_SESSION['user_id']} updated Book #$bookId ($title)");
                set_flash('success', 'Book updated.');
            } else {
                $stmt = $pdo->prepare("INSERT INTO books (isbn, title, author, category, total_copies, available_copies)
                                       VALUES (:isbn, :title, :author, :category, :copies, :available)");
                $stmt->execute([':isbn' => $isbn, ':title' => $title, ':author' => $author,
                                ':category' => $category, ':copies' => $copies, ':available' => $copies]);
                log_activity('BOOK_ADDED', "Admin #{$_SESSION['user_id']} added Book ($title)");
                set_flash('success', 'Book added.');
            }
            redirect('admin.php#books');

        // ----- Delete a book (only if it has no loan records) -----
        case 'delete_book':
            $bookId = (int) ($_POST['book_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE book_id = :id");
            $stmt->execute([':id' => $bookId]);

            if ($stmt->fetchColumn() > 0) {
                set_flash('error', 'This book has loan records and cannot be deleted. Reduce its copies instead.');
            } else {
                $stmt = $pdo->prepare("DELETE FROM books WHERE book_id = :id");
                $stmt->execute([':id' => $bookId]);
                if ($stmt->rowCount()) {
                    log_activity('BOOK_DELETED', "Admin #{$_SESSION['user_id']} deleted Book #$bookId");
                }
                set_flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Book deleted.' : 'Book not found.');
            }
            redirect('admin.php#books');

        default:
            set_flash('error', 'Unknown action.');
            redirect('admin.php');
    }
}

refresh_overdue($pdo);

// ================= Statistics =================
$stats = $pdo->query(
    "SELECT
        (SELECT COALESCE(SUM(total_copies), 0)     FROM books) AS total_books,
        (SELECT COALESCE(SUM(available_copies), 0) FROM books) AS available_copies,
        (SELECT COUNT(*) FROM loans WHERE status IN ('active', 'overdue')) AS active_loans,
        (SELECT COUNT(*) FROM loans WHERE status = 'overdue') AS overdue_loans,
        (SELECT COUNT(*) FROM users WHERE role = 'student') AS students"
)->fetch();

// ================= Student search =================
$search = clean_input($_GET['q'] ?? '');
$searchResults = [];

if ($search !== '') {
    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.name, u.email,
                (SELECT COUNT(*) FROM loans l
                  WHERE l.user_id = u.user_id AND l.status IN ('active', 'overdue')) AS open_loans,
                (SELECT COALESCE(SUM(f.amount), 0) FROM fines f
                  WHERE f.user_id = u.user_id AND f.status = 'unpaid') AS unpaid
         FROM users u
         WHERE u.role = 'student'
           AND (u.name LIKE :q1 OR u.email LIKE :q2 OR u.user_id = :id)
         ORDER BY u.name"
    );
    $stmt->execute([
        ':q1' => "%$search%",
        ':q2' => "%$search%",
        ':id' => ctype_digit($search) ? (int) $search : 0
    ]);
    $searchResults = $stmt->fetchAll();
}

// ================= Selected student profile =================
$student = null;
$studentId = (int) ($_GET['student'] ?? 0);

if ($studentId) {
    $stmt = $pdo->prepare("SELECT user_id, name, email, created_at FROM users
                           WHERE user_id = :id AND role = 'student'");
    $stmt->execute([':id' => $studentId]);
    $student = $stmt->fetch();
}

if ($student) {
    $stmt = $pdo->prepare("SELECT l.*, b.title FROM loans l
                           JOIN books b ON l.book_id = b.book_id
                           WHERE l.user_id = :id AND l.status IN ('active', 'overdue')
                           ORDER BY l.due_date");
    $stmt->execute([':id' => $studentId]);
    $studentLoans = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT l.*, b.title FROM loans l
                           JOIN books b ON l.book_id = b.book_id
                           WHERE l.user_id = :id AND l.status = 'returned'
                           ORDER BY l.return_date DESC");
    $stmt->execute([':id' => $studentId]);
    $studentHistory = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT f.*, b.title FROM fines f
                           JOIN loans l ON f.loan_id = l.loan_id
                           JOIN books b ON l.book_id = b.book_id
                           WHERE f.user_id = :id
                           ORDER BY f.status ASC, f.issued_date DESC");
    $stmt->execute([':id' => $studentId]);
    $studentFines = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT book_id, title, available_copies FROM books
                           WHERE available_copies > 0
                             AND book_id NOT IN (SELECT book_id FROM loans
                                                 WHERE user_id = :id AND status IN ('active', 'overdue'))
                           ORDER BY title");
    $stmt->execute([':id' => $studentId]);
    $issuableBooks = $stmt->fetchAll();
}

// ================= Books & users for direct issue =================
$books = $pdo->query("SELECT * FROM books ORDER BY title")->fetchAll();
$allUsers = $pdo->query("SELECT user_id, name, email, role FROM users ORDER BY role DESC, name")->fetchAll();
$availableBooks = array_filter($books, fn($b) => $b['available_copies'] > 0);

$editBook = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM books WHERE book_id = :id");
    $stmt->execute([':id' => (int) $_GET['edit']]);
    $editBook = $stmt->fetch();
}

// ================= Loans & overdue =================
$openLoans = $pdo->query(
    "SELECT l.*, b.title, u.name AS student_name, u.role AS user_role FROM loans l
     JOIN books b ON l.book_id = b.book_id
     JOIN users u ON l.user_id = u.user_id
     WHERE l.status IN ('active', 'overdue')
     ORDER BY l.due_date"
)->fetchAll();

$overdueLoans = array_filter($openLoans, fn($l) => $l['status'] === 'overdue');

$today = date('Y-m-d');
$defaultDue = date('Y-m-d', strtotime('+' . LOAN_DAYS . ' days'));

render_header('Library Admin Dashboard', 'Admin / Librarian Console');
?>

<main class="admin-container">

    <?php show_flash(); ?>

    <!-- Statistics -->
    <section class="admin-stats">
        <div class="stat-card">
            <h3>Total Books</h3>
            <p><?= (int) $stats['total_books'] ?></p>
        </div>
        <div class="stat-card">
            <h3>Available Copies</h3>
            <p><?= (int) $stats['available_copies'] ?></p>
        </div>
        <div class="stat-card">
            <h3>Active Loans</h3>
            <p><?= (int) $stats['active_loans'] ?></p>
        </div>
        <div class="stat-card">
            <h3>Overdue Books</h3>
            <p><?= (int) $stats['overdue_loans'] ?></p>
        </div>
    </section>

    <!-- ================= Student Search ================= -->
    <section class="admin-section" id="students">
        <h2>Student Search</h2>

        <form method="get" action="admin.php#students" class="student-search">
            <input type="text" name="q" value="<?= e($search) ?>"
                   placeholder="Search by student name, email, or ID" required>
            <button type="submit">Search</button>
            <?php if ($search !== '' || $student): ?>
                <a href="admin.php#students" class="clear-link">Clear</a>
            <?php endif; ?>
        </form>

        <?php if ($search !== ''): ?>
            <h3>Results for "<?= e($search) ?>" (<?= count($searchResults) ?>)</h3>
            <?php if (!$searchResults): ?>
                <p>No students found.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Books Borrowed</th>
                            <th>Unpaid Fines</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($searchResults as $row): ?>
                            <tr>
                                <td><?= (int) $row['user_id'] ?></td>
                                <td><?= e($row['name']) ?></td>
                                <td><?= e($row['email']) ?></td>
                                <td><?= (int) $row['open_loans'] ?></td>
                                <td><?= number_format($row['unpaid'], 2) ?> SAR</td>
                                <td>
                                    <a class="table-link"
                                       href="admin.php?<?= e(http_build_query(['q' => $search, 'student' => $row['user_id']])) ?>#profile">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($studentId && !$student): ?>
            <p>Student not found.</p>
        <?php endif; ?>

        <?php if ($student): ?>
            <div class="student-profile" id="profile">
                <h3><?= e($student['name']) ?></h3>
                <p>
                    <strong>ID:</strong> <?= (int) $student['user_id'] ?> &nbsp;|&nbsp;
                    <strong>Email:</strong> <?= e($student['email']) ?> &nbsp;|&nbsp;
                    <strong>Member since:</strong> <?= e(substr($student['created_at'], 0, 10)) ?>
                </p>

                <!-- Issue a loan to this student -->
                <h4>Issue a Book to This Student</h4>
                <?php if (count($studentLoans) >= MAX_ACTIVE_LOANS): ?>
                    <p class="hint">This student already has <?= MAX_ACTIVE_LOANS ?> books (the maximum).</p>
                <?php elseif (!$issuableBooks): ?>
                    <p class="hint">No available books to issue.</p>
                <?php else: ?>
                    <form method="post" action="admin.php" class="inline-form" id="issueForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="issue_loan">
                        <input type="hidden" name="user_id" value="<?= (int) $student['user_id'] ?>">
                        <input type="hidden" name="q" value="<?= e($search) ?>">

                        <div>
                            <label for="issueBook">Book</label>
                            <select id="issueBook" name="book_id" required>
                                <option value="">Select a book</option>
                                <?php foreach ($issuableBooks as $b): ?>
                                    <option value="<?= (int) $b['book_id'] ?>">
                                        <?= e($b['title']) ?> (<?= (int) $b['available_copies'] ?> available)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="issueDue">Due Date</label>
                            <input type="date" id="issueDue" name="due_date"
                                   value="<?= $defaultDue ?>" min="<?= $today ?>" required>
                        </div>

                        <button type="submit">Issue Book</button>
                    </form>
                <?php endif; ?>

                <!-- Current loans -->
                <h4>Current Loans (<?= count($studentLoans) ?> / <?= MAX_ACTIVE_LOANS ?>)</h4>
                <?php if (!$studentLoans): ?>
                    <p>No books borrowed right now.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Book</th><th>Borrow Date</th><th>Due Date</th><th>Status</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentLoans as $loan): ?>
                                <tr>
                                    <td><?= e($loan['title']) ?></td>
                                    <td><?= e($loan['borrow_date']) ?></td>
                                    <td><?= e($loan['due_date']) ?></td>
                                    <td><?= status_badge($loan['status']) ?></td>
                                    <td>
                                        <form method="post" action="admin.php" class="confirm-form" data-confirm="Confirm book return?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="return_loan">
                                            <input type="hidden" name="loan_id" value="<?= (int) $loan['loan_id'] ?>">
                                            <input type="hidden" name="user_id" value="<?= (int) $student['user_id'] ?>">
                                            <input type="hidden" name="q" value="<?= e($search) ?>">
                                            <button type="submit">Return</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <!-- Fines -->
                <h4>Fines</h4>
                <?php if (!$studentFines): ?>
                    <p>No fines.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Book</th><th>Amount</th><th>Issued</th><th>Status</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentFines as $fine): ?>
                                <tr>
                                    <td><?= e($fine['title']) ?></td>
                                    <td><?= number_format($fine['amount'], 2) ?> SAR</td>
                                    <td><?= e($fine['issued_date']) ?></td>
                                    <td><?= status_badge($fine['status']) ?></td>
                                    <td>
                                        <?php if ($fine['status'] === 'unpaid'): ?>
                                            <form method="post" action="admin.php" class="confirm-form" data-confirm="Mark this fine as paid?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="pay_fine">
                                                <input type="hidden" name="fine_id" value="<?= (int) $fine['fine_id'] ?>">
                                                <input type="hidden" name="user_id" value="<?= (int) $student['user_id'] ?>">
                                                <input type="hidden" name="q" value="<?= e($search) ?>">
                                                <button type="submit">Mark Paid</button>
                                            </form>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <!-- History -->
                <h4>Borrowing History</h4>
                <?php if (!$studentHistory): ?>
                    <p>No returned books yet.</p>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr><th>Book</th><th>Borrowed</th><th>Due</th><th>Returned</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($studentHistory as $loan): ?>
                                <tr>
                                    <td><?= e($loan['title']) ?></td>
                                    <td><?= e($loan['borrow_date']) ?></td>
                                    <td><?= e($loan['due_date']) ?></td>
                                    <td><?= e($loan['return_date']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Add a new student -->
        <details class="add-student">
            <summary>+ Add New Student (<?= (int) $stats['students'] ?> registered)</summary>
            <form method="post" action="admin.php" class="inline-form" id="studentForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_student">
                <div>
                    <label for="studentName">Full Name</label>
                    <input type="text" id="studentName" name="name" required>
                </div>
                <div>
                    <label for="studentEmail">Email</label>
                    <input type="email" id="studentEmail" name="email" required>
                </div>
                <div>
                    <label for="studentPassword">Temporary Password</label>
                    <input type="password" id="studentPassword" name="password" minlength="6" required>
                </div>
                <button type="submit">Add Student</button>
            </form>
        </details>
    </section>

    <!-- ================= Book Management ================= -->
    <section class="admin-section" id="books">
        <h2>Book Management</h2>

        <form id="bookForm" method="post" action="admin.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_book">
            <input type="hidden" name="book_id" value="<?= (int) ($editBook['book_id'] ?? 0) ?>">

            <div>
                <label for="bookTitle">Book Title</label>
                <input type="text" id="bookTitle" name="title" value="<?= e($editBook['title'] ?? '') ?>" required>
            </div>

            <div>
                <label for="bookAuthor">Author</label>
                <input type="text" id="bookAuthor" name="author" value="<?= e($editBook['author'] ?? '') ?>" required>
            </div>

            <div>
                <label for="bookCategory">Category</label>
                <input type="text" id="bookCategory" name="category" value="<?= e($editBook['category'] ?? '') ?>" required>
            </div>

            <div>
                <label for="bookIsbn">ISBN</label>
                <input type="text" id="bookIsbn" name="isbn" value="<?= e($editBook['isbn'] ?? '') ?>" required>
            </div>

            <div>
                <label for="bookCopies">Total Copies</label>
                <input type="number" id="bookCopies" name="total_copies" min="1"
                       value="<?= (int) ($editBook['total_copies'] ?? 1) ?>" required>
            </div>

            <div class="form-buttons">
                <button type="submit" id="saveBookBtn"><?= $editBook ? 'Update Book' : 'Add Book' ?></button>
                <?php if ($editBook): ?>
                    <a href="admin.php#books" id="cancelEditBtn" class="button-link">Cancel</a>
                <?php endif; ?>
            </div>
        </form>

        <h3>Books Inventory</h3>

        <table>
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Author</th>
                    <th>Category</th>
                    <th>ISBN</th>
                    <th>Total Copies</th>
                    <th>Available</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($books as $book): ?>
                    <tr>
                        <td><?= e($book['title']) ?></td>
                        <td><?= e($book['author']) ?></td>
                        <td><?= e($book['category']) ?></td>
                        <td><?= e($book['isbn']) ?></td>
                        <td><?= (int) $book['total_copies'] ?></td>
                        <td><?= (int) $book['available_copies'] ?></td>
                        <td>
                            <a class="table-link" href="admin.php?edit=<?= (int) $book['book_id'] ?>#books">Edit</a>
                            <form method="post" action="admin.php" class="confirm-form inline"
                                  data-confirm="Are you sure you want to delete this book?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_book">
                                <input type="hidden" name="book_id" value="<?= (int) $book['book_id'] ?>">
                                <button type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <!-- ================= Loan Management ================= -->
    <section class="admin-section" id="loans">
        <h2>Loan Management</h2>

        <h3>Issue / Reserve Book for a Student or Yourself</h3>
        <?php if (!$allUsers || !$availableBooks): ?>
            <p class="hint">Users and available books are required to issue a loan.</p>
        <?php else: ?>
            <form method="post" action="admin.php" class="inline-form" id="directIssueForm" style="margin-bottom: 20px;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="issue_loan">

                <div>
                    <label for="directStudent">User (Student or Admin)</label>
                    <select id="directStudent" name="user_id" required>
                        <option value="">Select a user</option>
                        <?php foreach ($allUsers as $usr): ?>
                            <option value="<?= (int) $usr['user_id'] ?>">
                                <?= e($usr['name']) ?> (<?= e($usr['email']) ?>)<?= $usr['role'] === 'admin' ? ' [Admin]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="directBook">Book</label>
                    <select id="directBook" name="book_id" required>
                        <option value="">Select a book</option>
                        <?php foreach ($availableBooks as $bk): ?>
                            <option value="<?= (int) $bk['book_id'] ?>">
                                <?= e($bk['title']) ?> (<?= (int) $bk['available_copies'] ?> available)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="directDue">Due Date</label>
                    <input type="date" id="directDue" name="due_date"
                           value="<?= $defaultDue ?>" min="<?= $today ?>" required>
                </div>

                <button type="submit">Issue Book</button>
            </form>
        <?php endif; ?>

        <?php if (!$openLoans): ?>
            <p>No active loans.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Borrower</th>
                        <th>Book</th>
                        <th>Borrow Date</th>
                        <th>Due Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($openLoans as $loan): ?>
                        <tr>
                            <td>
                                <?php if ($loan['user_role'] === 'student'): ?>
                                    <a class="table-link" href="admin.php?student=<?= (int) $loan['user_id'] ?>#profile"><?= e($loan['student_name']) ?></a>
                                <?php else: ?>
                                    <?= e($loan['student_name']) ?> (Admin)
                                <?php endif; ?>
                            </td>
                            <td><?= e($loan['title']) ?></td>
                            <td><?= e($loan['borrow_date']) ?></td>
                            <td><?= e($loan['due_date']) ?></td>
                            <td><?= status_badge($loan['status']) ?></td>
                            <td>
                                <form method="post" action="admin.php" class="confirm-form" data-confirm="Confirm book return?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="return_loan">
                                    <input type="hidden" name="loan_id" value="<?= (int) $loan['loan_id'] ?>">
                                    <button type="submit">Return Book</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <!-- ================= Overdue Management ================= -->
    <section class="admin-section" id="overdue">
        <h2>Overdue Management</h2>

        <?php if (!$overdueLoans): ?>
            <p>No overdue books.</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Borrower</th>
                        <th>Book</th>
                        <th>Due Date</th>
                        <th>Overdue Days</th>
                        <th>Fine So Far</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($overdueLoans as $loan): ?>
                        <?php $days = overdue_days($loan['due_date']); ?>
                        <tr>
                            <td><?= e($loan['student_name']) ?><?= $loan['user_role'] === 'admin' ? ' (Admin)' : '' ?></td>
                            <td><?= e($loan['title']) ?></td>
                            <td><?= e($loan['due_date']) ?></td>
                            <td><?= $days ?></td>
                            <td><?= number_format($days * FINE_PER_DAY, 2) ?> SAR</td>
                            <td><?= status_badge('overdue') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

</main>

<?php render_footer(); ?>
