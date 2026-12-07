<?php
// catalog.php - Book list (search, filter, pagination)
require_once 'config/db.php';

// ================= Catalog list view =================
$search   = clean_input($_GET['search'] ?? '');
$category = clean_input($_GET['category'] ?? 'all');
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 6;

// Build the WHERE part with placeholders only
$where  = [];
$params = [];

if ($search !== '') {
    $where[] = "(title LIKE :s1 OR author LIKE :s2 OR category LIKE :s3)";
    $params[':s1'] = $params[':s2'] = $params[':s3'] = "%$search%";
}
if ($category !== 'all' && $category !== '') {
    $where[] = "category = :cat";
    $params[':cat'] = $category;
}
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

// Count for pagination
$stmt = $pdo->prepare("SELECT COUNT(*) FROM books $whereSql");
$stmt->execute($params);
$totalBooks = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalBooks / $perPage));
$page   = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare("SELECT * FROM books $whereSql ORDER BY title LIMIT :limit OFFSET :offset");
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$books = $stmt->fetchAll();

$categories = $pdo->query("SELECT DISTINCT category FROM books ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

function page_link($p, $search, $category) {
    return 'catalog.php?' . http_build_query(['search' => $search, 'category' => $category, 'page' => $p]);
}

render_header('Book Catalog', 'Book Catalog');
?>

<main class="catalog-container">

    <?php show_flash(); ?>

    <section class="catalog-header">
        <h2>Available Books</h2>
        <p>Find your favorite books</p>

        <form method="get" action="catalog.php" class="search-form">
            <input type="text" id="searchInput" name="search" value="<?= e($search) ?>"
                   placeholder="Search by title, author, or category">

            <select id="categoryFilter" name="category">
                <option value="all">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat) ?>" <?= $cat === $category ? 'selected' : '' ?>><?= e($cat) ?></option>
                <?php endforeach; ?>
            </select>

            <button type="submit">Search</button>
        </form>
    </section>

    <section class="book-grid" id="bookGrid">
        <?php if (!$books): ?>
            <p class="empty-message">No books found matching your criteria.</p>
        <?php endif; ?>

        <?php foreach ($books as $book): ?>
            <article class="book-card">
                <div class="book-cover"><?= book_cover($book['category']) ?></div>
                <h3><?= e($book['title']) ?></h3>
                <p>Author: <?= e($book['author']) ?></p>
                <p>Category: <?= e($book['category']) ?></p>
                <p class="availability <?= $book['available_copies'] > 0 ? 'in-stock' : 'out-of-stock' ?>">
                    Available Copies: <?= (int) $book['available_copies'] ?>
                </p>
                <a href="book-details.php?id=<?= (int) $book['book_id'] ?>" class="book-button">View Details</a>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination">
            <?php if ($page > 1): ?>
                <a href="<?= e(page_link($page - 1, $search, $category)) ?>">&laquo; Prev</a>
            <?php endif; ?>
            <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                <a href="<?= e(page_link($p, $search, $category)) ?>" class="<?= $p === $page ? 'current' : '' ?>"><?= $p ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
                <a href="<?= e(page_link($page + 1, $search, $category)) ?>">Next &raquo;</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

</main>

<?php render_footer(); ?>
