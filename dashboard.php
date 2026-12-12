<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/guard.php';

requireLogin(); // Allows both 'student' and 'admin' (admin retains student privileges)

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$userName = (string) $_SESSION['name'];
$role = (string) $_SESSION['role'];

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$selectedCategory = trim($_GET['category'] ?? '');
$searchQuery = trim($_GET['q'] ?? '');

// Active borrowed books for this user (max 4 allowed)
$borrowedStmt = $pdo->prepare(
    "SELECT
        br.loan_id,
        br.borrowed_at,
        br.due_date,
        b.book_id,
        b.title,
        b.author,
        b.publication_year,
        b.category
     FROM borrow_records br
     JOIN books b ON b.book_id = br.book_id
     WHERE br.student_id = ? AND br.status = 'borrowed'
     ORDER BY br.borrowed_at DESC"
);
$borrowedStmt->execute([$userId]);
$borrowedBooks = $borrowedStmt->fetchAll();
$activeBorrowCount = count($borrowedBooks);
$borrowedBookIds = array_map('intval', array_column($borrowedBooks, 'book_id'));

// Categories for catalog filter
$catStmt = $pdo->query(
    "SELECT DISTINCT category
     FROM books
     WHERE is_active = 1 AND available_copies > 0 AND category IS NOT NULL AND category <> ''
     ORDER BY category ASC"
);
$categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);

// Available books: expose only title, author, publication_year, and category (+ book_id for borrow action)
$sql = "SELECT book_id, title, author, publication_year, category
        FROM books
        WHERE is_active = 1 AND available_copies > 0";
$params = [];

if ($selectedCategory !== '') {
    $sql .= " AND category = ?";
    $params[] = $selectedCategory;
}

if ($searchQuery !== '') {
    $sql .= " AND (title LIKE ? OR author LIKE ?)";
    $like = '%' . $searchQuery . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY category ASC, title ASC";
$booksStmt = $pdo->prepare($sql);
$booksStmt->execute($params);
$availableBooks = $booksStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Brinson Library - Portal</title>
    <link rel="stylesheet" href="design.css">
    <link rel="icon" type="image/jpeg" href="images/image2.jpeg">
</head>
<body>
    <nav>
        <div>
            <img src="images/logo.jpeg" alt="Brinson Library Logo">&nbsp;
            <span>Welcome to Brinson Library, <?= e($userName) ?></span>
            <?php if ($role === 'admin'): ?>
                | <a href="admin.php">Admin Panel</a>
            <?php endif; ?>
            | <a href="receipt.php" target="_blank">Print Owed Receipt</a>
            | <a href="logout.php">Logout</a>
            <hr>
        </div>
    </nav>

    <main>
        <?php if ($flashSuccess !== ''): ?>
            <p role="status"><strong><?= e($flashSuccess) ?></strong></p>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <p role="alert"><strong><?= e($flashError) ?></strong></p>
        <?php endif; ?>

        <!-- Section 1: Currently Borrowed Books -->
        <section>
            <h2>My Borrowed Books (<?= $activeBorrowCount ?> / 4)</h2>

            <?php if ($borrowedBooks): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Publication Year</th>
                            <th>Category</th>
                            <th>Borrowed Date</th>
                            <th>Due Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($borrowedBooks as $loan): ?>
                            <tr>
                                <td><?= e($loan['title']) ?></td>
                                <td><?= e($loan['author']) ?></td>
                                <td><?= e($loan['publication_year']) ?></td>
                                <td><?= e($loan['category']) ?></td>
                                <td><?= e(date('Y-m-d', strtotime((string) $loan['borrowed_at']))) ?></td>
                                <td>
                                    <?= $loan['due_date']
                                        ? e(date('Y-m-d', strtotime((string) $loan['due_date'])))
                                        : 'N/A' ?>
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        onclick="openReturnModal(<?= (int) $loan['loan_id'] ?>, <?= e(json_encode((string) $loan['title'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>)"
                                    >
                                        Return
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>You currently have no borrowed books.</p>
            <?php endif; ?>
        </section>

        <hr>

        <!-- Section 2: Available Books Catalog -->
        <section>
            <h2>Available Books</h2>

            <form method="get" action="dashboard.php">
                <label for="q">Search:</label>
                <input
                    id="q"
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Title or author"
                >

                <label for="category">Category:</label>
                <select id="category" name="category">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>" <?= $selectedCategory === $cat ? 'selected' : '' ?>>
                            <?= e($cat) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button type="submit">Filter</button>
                <a href="dashboard.php">Reset</a>
            </form>
            <br>

            <?php if ($availableBooks): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Publication Year</th>
                            <th>Category</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($availableBooks as $book): ?>
                            <?php
                            $bookId = (int) $book['book_id'];
                            $alreadyBorrowed = in_array($bookId, $borrowedBookIds, true);
                            $limitReached = $activeBorrowCount >= 4;
                            ?>
                            <tr>
                                <td><?= e($book['title']) ?></td>
                                <td><?= e($book['author']) ?></td>
                                <td><?= e($book['publication_year']) ?></td>
                                <td><?= e($book['category']) ?></td>
                                <td>
                                    <?php if ($alreadyBorrowed): ?>
                                        <span>Already Borrowed</span>
                                    <?php elseif ($limitReached): ?>
                                        <span>Limit Reached (4/4)</span>
                                    <?php else: ?>
                                        <form method="post" action="borrow.php">
                                            <input type="hidden" name="book_id" value="<?= $bookId ?>">
                                            <button type="submit">Borrow</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No available books matched your filter.</p>
            <?php endif; ?>
        </section>
        <div class="hero-banner">
    <img src="images/image1.jpeg" alt="Sunlit university library reading room with wooden tables and bookshelves">
    <div class="hero-banner-overlay">
        <h2>Welcome Back, <?= e($userName) ?></h2>
        <p>Manage your active loans, browse available titles by category, and print an up-to-date owed-books receipt.</p>
    </div>
</div>
    </main>

    <!-- Inline Return Pop-Up Modal -->
    <dialog id="returnModal">
        <form method="post" action="return_book.php">
            <h3>Confirm Book Return</h3>
            <p>Returning: <strong id="modalBookTitle"></strong></p>
            <p>Enter the exact specifications of the book you borrowed to verify the return:</p>

            <input type="hidden" name="loan_id" id="modalLoanId" value="">

            <table>
                <tr>
                    <th><label for="confirm_title">Book Title</label></th>
                    <td><input id="confirm_title" type="text" name="confirm_title" required></td>
                </tr>
                <tr>
                    <th><label for="confirm_author">Author</label></th>
                    <td><input id="confirm_author" type="text" name="confirm_author" required></td>
                </tr>
                <tr>
                    <th><label for="confirm_year">Publication Year</label></th>
                    <td><input id="confirm_year" type="number" name="confirm_year" min="1900" max="2099" required></td>
                </tr>
                <tr>
                    <th><label for="confirm_category">Category</label></th>
                    <td><input id="confirm_category" type="text" name="confirm_category" required></td>
                </tr>
                <tr>
                    <td><button type="submit">Confirm Return</button></td>
                    <td><button type="button" onclick="closeReturnModal()">Cancel</button></td>
                </tr>
            </table>
        </form>
    </dialog>

    <footer>&copy; Brinson Library 2026 &mdash; designed by Legitimacy Solutions</footer>

    <script>
        function openReturnModal(loanId, title) {
            const modal = document.getElementById('returnModal');
            document.getElementById('modalLoanId').value = loanId;
            document.getElementById('modalBookTitle').textContent = title;
            document.getElementById('confirm_title').value = '';
            document.getElementById('confirm_author').value = '';
            document.getElementById('confirm_year').value = '';
            document.getElementById('confirm_category').value = '';
            modal.showModal();
        }

        function closeReturnModal() {
            const modal = document.getElementById('returnModal');
            modal.close();
        }
    </script>
</body>
</html>