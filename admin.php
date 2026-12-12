<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/guard.php';

requireLogin('admin');

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$pdo = getDbConnection();
$adminName = (string) $_SESSION['name'];
$adminId = (int) $_SESSION['user_id'];
$today = date('Y-m-d');

$hasBinColumn = (bool) $pdo->query("SHOW COLUMNS FROM books LIKE 'in_bin'")->fetch();
$hasDeletedAtColumn = (bool) $pdo->query("SHOW COLUMNS FROM books LIKE 'deleted_at'")->fetch();

$allowedFaculties = [
    'Science and Technology',
    'Education',
    'Environment',
    'Law',
    'Nursing',
    'Engineering',
];
$allowedGenders = ['Male', 'Female'];

$flashSuccess = $_SESSION['admin_success'] ?? '';
$flashError = $_SESSION['admin_error'] ?? '';
unset($_SESSION['admin_success'], $_SESSION['admin_error']);

function redirectAdmin(string $type, string $message): never
{
    if ($type === 'success') {
        $_SESSION['admin_success'] = $message;
    } else {
        $_SESSION['admin_error'] = $message;
    }
    header('Location: admin.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        // 1. Add a new student
        if ($action === 'add_student') {
            $name            = trim($_POST['name'] ?? '');
            $admissionNumber = trim($_POST['admission_number'] ?? '');
            $faculty         = trim($_POST['faculty'] ?? '');
            $email           = strtolower(trim($_POST['email'] ?? ''));
            $gender          = trim($_POST['gender'] ?? '');
            $regDate         = trim($_POST['registration_date'] ?? '');
            $initialPass     = $_POST['initial_pass'] ?? '';

            if ($regDate === '') {
                $regDate = date('Y-m-d');
            }

            if ($name === '' || $admissionNumber === '' || $email === '' || $initialPass === '') {
                redirectAdmin('error', 'Name, admission number, email, and initial pass are required.');
            }
            if (!in_array($faculty, $allowedFaculties, true)) {
                redirectAdmin('error', 'Please select a valid faculty.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                redirectAdmin('error', 'Please provide a valid email address.');
            }
            if (!in_array($gender, $allowedGenders, true)) {
                redirectAdmin('error', 'Please select a valid gender.');
            }
            if (strlen($initialPass) < 6) {
                redirectAdmin('error', 'Initial pass must be at least 6 characters.');
            }

            $hash = password_hash($initialPass, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                "INSERT INTO students (
                    name, admission_number, password_hash, pass_set, role,
                    faculty, email, gender, registration_date, is_active
                 ) VALUES (?, ?, ?, 0, 'student', ?, ?, ?, ?, 1)"
            );
            $stmt->execute([
                $name,
                $admissionNumber,
                $hash,
                $faculty,
                $email,
                $gender,
                $regDate,
            ]);

            redirectAdmin('success', 'Student "' . $name . '" (' . $admissionNumber . ') added.');
        }

        // 2. Change a student's password
        if ($action === 'change_student_password') {
            $studentId = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);
            $newPass   = $_POST['new_password'] ?? '';

            if (!$studentId || $studentId <= 0) {
                redirectAdmin('error', 'Invalid student selected.');
            }
            if (strlen($newPass) < 6) {
                redirectAdmin('error', 'New pass must be at least 6 characters.');
            }

            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "UPDATE students
                 SET password_hash = ?, pass_set = 1
                 WHERE student_id = ? AND role = 'student'"
            );
            $stmt->execute([$hash, $studentId]);

            if ($stmt->rowCount() === 0) {
                redirectAdmin('error', 'Student account not found.');
            }

            redirectAdmin('success', 'Student pass updated successfully.');
        }

        // 3. Remove (deactivate) a student
        if ($action === 'remove_student') {
            $studentId = filter_input(INPUT_POST, 'student_id', FILTER_VALIDATE_INT);

            if (!$studentId || $studentId <= 0 || $studentId === $adminId) {
                redirectAdmin('error', 'Invalid student selection.');
            }

            $stmt = $pdo->prepare(
                "UPDATE students
                 SET is_active = 0
                 WHERE student_id = ? AND role = 'student'"
            );
            $stmt->execute([$studentId]);

            if ($stmt->rowCount() === 0) {
                redirectAdmin('error', 'Student record not found.');
            }

            redirectAdmin('success', 'Student account deactivated and removed from active access.');
        }

        // 4. Add a new book (minimum 10 copies)
        if ($action === 'add_book') {
            $isbn            = trim($_POST['isbn'] ?? '');
            $title           = trim($_POST['title'] ?? '');
            $author          = trim($_POST['author'] ?? '');
            $publisher       = trim($_POST['publisher'] ?? '');
            $publicationYear = filter_input(INPUT_POST, 'publication_year', FILTER_VALIDATE_INT);
            $category        = trim($_POST['category'] ?? '');
            $totalCopies     = filter_input(INPUT_POST, 'total_copies', FILTER_VALIDATE_INT);

            if ($title === '' || $author === '') {
                redirectAdmin('error', 'Book title and author are required.');
            }
            if (!$totalCopies || $totalCopies < 10) {
                redirectAdmin('error', 'Each book must have at least 10 copies.');
            }
            if ($publicationYear !== false && $publicationYear !== null && ($publicationYear < 1900 || $publicationYear > 2099)) {
                redirectAdmin('error', 'Publication year must be between 1900 and 2099.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO books (
                    isbn, title, author, publisher, publication_year,
                    category, total_copies, available_copies, is_active
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $stmt->execute([
                $isbn !== '' ? $isbn : null,
                $title,
                $author,
                $publisher !== '' ? $publisher : null,
                ($publicationYear !== false && $publicationYear !== null) ? $publicationYear : null,
                $category !== '' ? $category : null,
                $totalCopies,
                $totalCopies,
            ]);

            redirectAdmin('success', 'Book "' . $title . '" added with ' . $totalCopies . ' copies.');
        }

        // 5. Move book to Recycle Bin (remove from catalog list)
        if ($action === 'remove_book') {
            $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);

            if (!$bookId || $bookId <= 0) {
                redirectAdmin('error', 'Invalid book selected.');
            }

            if ($hasBinColumn) {
                $sql = $hasDeletedAtColumn
                    ? "UPDATE books SET in_bin = 1, is_active = 0, deleted_at = NOW() WHERE book_id = ?"
                    : "UPDATE books SET in_bin = 1, is_active = 0 WHERE book_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$bookId]);
            } else {
                $stmt = $pdo->prepare("UPDATE books SET is_active = 0 WHERE book_id = ?");
                $stmt->execute([$bookId]);
            }

            if ($stmt->rowCount() === 0) {
                redirectAdmin('error', 'Book not found.');
            }

            redirectAdmin('success', 'Book moved to Recycle Bin.');
        }

        // 6. Restore book from Recycle Bin back to catalog
        if ($action === 'restore_book') {
            $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);

            if (!$bookId || $bookId <= 0) {
                redirectAdmin('error', 'Invalid book selected.');
            }

            if ($hasBinColumn) {
                $sql = $hasDeletedAtColumn
                    ? "UPDATE books SET in_bin = 0, is_active = 1, deleted_at = NULL WHERE book_id = ?"
                    : "UPDATE books SET in_bin = 0, is_active = 1 WHERE book_id = ?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$bookId]);
            } else {
                $stmt = $pdo->prepare("UPDATE books SET is_active = 1 WHERE book_id = ?");
                $stmt->execute([$bookId]);
            }

            if ($stmt->rowCount() === 0) {
                redirectAdmin('error', 'Book not found in Recycle Bin.');
            }

            redirectAdmin('success', 'Book restored to active catalog.');
        }

        // 7. Permanently delete book from database
        if ($action === 'delete_book_permanently') {
            $bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);

            if (!$bookId || $bookId <= 0) {
                redirectAdmin('error', 'Invalid book selected.');
            }

            $stmt = $pdo->prepare("DELETE FROM books WHERE book_id = ?");
            $stmt->execute([$bookId]);

            if ($stmt->rowCount() === 0) {
                redirectAdmin('error', 'Book not found.');
            }

            redirectAdmin('success', 'Book permanently deleted.');
        }

        redirectAdmin('error', 'Unknown admin action.');
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            if ($action === 'delete_book_permanently') {
                redirectAdmin('error', 'Cannot permanently delete this book because it has existing borrowing records.');
            }
            redirectAdmin('error', 'Duplicate admission number, email, or ISBN already exists.');
        }
        error_log('Admin DB error: ' . $e->getMessage());
        redirectAdmin('error', 'Database error while processing admin request.');
    } catch (Throwable $e) {
        error_log('Admin error: ' . $e->getMessage());
        redirectAdmin('error', 'Unable to complete the request.');
    }
}

// Fetch students for management
$studentsStmt = $pdo->query(
    "SELECT student_id, name, admission_number, faculty, email, gender, registration_date, is_active
     FROM students
     WHERE role = 'student'
     ORDER BY student_id ASC"
);
$students = $studentsStmt->fetchAll();

// Fetch active catalog books (excludes binned books)
if ($hasBinColumn) {
    $booksStmt = $pdo->query(
        "SELECT book_id, isbn, title, author, publisher, publication_year, category,
                total_copies, available_copies, is_active
         FROM books
         WHERE in_bin = 0 AND is_active = 1
         ORDER BY book_id ASC"
    );
    $binnedStmt = $pdo->query(
        "SELECT book_id, isbn, title, author, publisher, publication_year, category,
                total_copies, available_copies" . ($hasDeletedAtColumn ? ", deleted_at" : "") . "
         FROM books
         WHERE in_bin = 1
         ORDER BY book_id DESC"
    );
    $binnedBooks = $binnedStmt->fetchAll();
} else {
    $booksStmt = $pdo->query(
        "SELECT book_id, isbn, title, author, publisher, publication_year, category,
                total_copies, available_copies, is_active
         FROM books
         WHERE is_active = 1
         ORDER BY book_id ASC"
    );
    $binnedBooks = [];
}
$books = $booksStmt->fetchAll();

// Fetch borrowed and returned records
$recordsStmt = $pdo->query(
    "SELECT
        br.loan_id,
        br.status,
        br.borrowed_at,
        br.due_date,
        br.returned_at,
        s.name AS student_name,
        s.admission_number,
        s.faculty,
        b.title AS book_title,
        b.author AS book_author
     FROM borrow_records br
     JOIN students s ON s.student_id = br.student_id
     JOIN books b ON b.book_id = br.book_id
     ORDER BY br.borrowed_at DESC, br.loan_id DESC"
);
$loanRecords = $recordsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Brinson Library</title>
    <link rel="stylesheet" href="design.css">
    <link rel="icon" type="image/jpeg" href="images/image2.jpeg">
</head>
<body>
    <nav>
        <div>
            <img src="images/logo.jpeg" alt="Brinson Library Logo">&nbsp;
            <span>Brinson Library Admin — <?= e($adminName) ?></span>
            | <a href="dashboard.php">Student Portal (Borrow/Return)</a>
            | <a href="logout.php">Logout</a>
            <hr>
        </div>
    </nav>

    <main>
        <h1>Administrator Control Panel</h1>

        <?php if ($flashSuccess !== ''): ?>
            <p role="status"><strong><?= e($flashSuccess) ?></strong></p>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <p role="alert"><strong><?= e($flashError) ?></strong></p>
        <?php endif; ?>

        <!-- Add Student -->
        <section>
            <h2>Add Student</h2>
            <form method="post" action="admin.php">
                <input type="hidden" name="action" value="add_student">
                <table>
                    <tr>
                        <th><label for="stu_name">Name</label></th>
                        <td><input id="stu_name" type="text" name="name" required></td>
                    </tr>
                    <tr>
                        <th><label for="stu_adm">Admission Number</label></th>
                        <td><input id="stu_adm" type="text" name="admission_number" required></td>
                    </tr>
                    <tr>
                        <th><label for="stu_fac">Faculty</label></th>
                        <td>
                            <select id="stu_fac" name="faculty" required>
                                <option value="" disabled selected>Choose faculty</option>
                                <?php foreach ($allowedFaculties as $fac): ?>
                                    <option value="<?= e($fac) ?>"><?= e($fac) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="stu_email">Email</label></th>
                        <td><input id="stu_email" type="email" name="email" required></td>
                    </tr>
                    <tr>
                        <th>Gender</th>
                        <td>
                            <label><input type="radio" name="gender" value="Male" required> Male</label>
                            <label><input type="radio" name="gender" value="Female"> Female</label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="stu_date">Registration Date</label></th>
                        <td>
                            <input
                                id="stu_date"
                                type="date"
                                name="registration_date"
                                value="<?= e(date('Y-m-d')) ?>"
                                required
                            >
                        </td>
                    </tr>
                    <tr>
                        <th><label for="stu_pass">Initial Pass</label></th>
                        <td>
                            <div class="password-wrapper">
                                <input id="stu_pass" type="password" name="initial_pass" minlength="6" required>
                                <button
                                    type="button"
                                    class="toggle-pass"
                                    data-target="stu_pass"
                                    aria-label="Show password"
                                >Show</button>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="2"><button type="submit">Add Student</button></td>
                    </tr>
                </table>
            </form>
        </section>

        <hr>

        <!-- Manage Students (Change Password & Remove) -->
        <section>
            <h2>Registered Students</h2>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Admission No.</th>
                        <th>Faculty</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Change Pass</th>
                        <th>Remove</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $stu): ?>
                        <tr>
                            <td><?= (int) $stu['student_id'] ?></td>
                            <td><?= e($stu['name']) ?></td>
                            <td><?= e($stu['admission_number']) ?></td>
                            <td><?= e($stu['faculty']) ?></td>
                            <td><?= e($stu['email']) ?></td>
                            <td><?= (int) $stu['is_active'] === 1 ? 'Active' : 'Inactive' ?></td>
                            <td>
                                <form method="post" action="admin.php">
                                    <input type="hidden" name="action" value="change_student_password">
                                    <input type="hidden" name="student_id" value="<?= (int) $stu['student_id'] ?>">
                                    <input
                                        type="password"
                                        name="new_password"
                                        minlength="6"
                                        placeholder="New pass"
                                        required
                                    >
                                    <button type="submit">Update Pass</button>
                                </form>
                            </td>
                            <td>
                                <?php if ((int) $stu['is_active'] === 1): ?>
                                    <form method="post" action="admin.php">
                                        <input type="hidden" name="action" value="remove_student">
                                        <input type="hidden" name="student_id" value="<?= (int) $stu['student_id'] ?>">
                                        <button type="submit">Remove</button>
                                    </form>
                                <?php else: ?>
                                    <span>Removed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <hr>

        <!-- Add Book -->
        <section>
            <h2>Add Book (Minimum 10 Copies)</h2>
            <form method="post" action="admin.php">
                <input type="hidden" name="action" value="add_book">
                <table>
                    <tr>
                        <th><label for="book_isbn">ISBN</label></th>
                        <td><input id="book_isbn" type="text" name="isbn"></td>
                    </tr>
                    <tr>
                        <th><label for="book_title">Title</label></th>
                        <td><input id="book_title" type="text" name="title" required></td>
                    </tr>
                    <tr>
                        <th><label for="book_author">Author</label></th>
                        <td><input id="book_author" type="text" name="author" required></td>
                    </tr>
                    <tr>
                        <th><label for="book_pub">Publisher</label></th>
                        <td><input id="book_pub" type="text" name="publisher"></td>
                    </tr>
                    <tr>
                        <th><label for="book_year">Publication Year</label></th>
                        <td><input id="book_year" type="number" name="publication_year" min="1900" max="2099"></td>
                    </tr>
                    <tr>
                        <th><label for="book_cat">Category</label></th>
                        <td><input id="book_cat" type="text" name="category"></td>
                    </tr>
                    <tr>
                        <th><label for="book_copies">Total Copies (Min 10)</label></th>
                        <td><input id="book_copies" type="number" name="total_copies" min="10" value="10" required></td>
                    </tr>
                    <tr>
                        <td colspan="2"><button type="submit">Add Book</button></td>
                    </tr>
                </table>
            </form>
        </section>

        <hr>

        <!-- Active Library Books Inventory -->
        <section>
            <h2>Library Books Inventory</h2>
            <?php if ($books): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Year</th>
                            <th>Category</th>
                            <th>Available / Total</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($books as $book): ?>
                            <tr>
                                <td><?= (int) $book['book_id'] ?></td>
                                <td><?= e($book['title']) ?></td>
                                <td><?= e($book['author']) ?></td>
                                <td><?= e($book['publication_year']) ?></td>
                                <td><?= e($book['category']) ?></td>
                                <td><?= (int) $book['available_copies'] ?> / <?= (int) $book['total_copies'] ?></td>
                                <td>
                                    <form
                                        method="post"
                                        action="admin.php"
                                        class="js-confirm-book-action"
                                        data-confirm-message="Are you sure you want to delete this book?"
                                    >
                                        <input type="hidden" name="action" value="remove_book">
                                        <input type="hidden" name="book_id" value="<?= (int) $book['book_id'] ?>">
                                        <button type="submit">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No active books in the catalog.</p>
            <?php endif; ?>
        </section>

        <hr>

        <!-- Recycle Bin (Restore or Permanently Delete) -->
        <section>
            <h2>Recycle Bin (Deleted Books)</h2>
            <?php if (!$hasBinColumn): ?>
                <p>Add the <code>in_bin</code> column to <code>books</code> so removed books can be moved here and restored.</p>
            <?php elseif ($binnedBooks): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Year</th>
                            <th>Category</th>
                            <th>Available / Total</th>
                            <?php if ($hasDeletedAtColumn): ?>
                                <th>Moved to Bin</th>
                            <?php endif; ?>
                            <th>Recycle / Delete</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($binnedBooks as $binned): ?>
                            <tr>
                                <td><?= (int) $binned['book_id'] ?></td>
                                <td><?= e($binned['title']) ?></td>
                                <td><?= e($binned['author']) ?></td>
                                <td><?= e($binned['publication_year']) ?></td>
                                <td><?= e($binned['category']) ?></td>
                                <td><?= (int) $binned['available_copies'] ?> / <?= (int) $binned['total_copies'] ?></td>
                                <?php if ($hasDeletedAtColumn): ?>
                                    <td><?= e($binned['deleted_at'] ?? '—') ?></td>
                                <?php endif; ?>
                                <td>
                                    <form method="post" action="admin.php" style="display:inline;">
                                        <input type="hidden" name="action" value="restore_book">
                                        <input type="hidden" name="book_id" value="<?= (int) $binned['book_id'] ?>">
                                        <button type="submit">Restore</button>
                                    </form>
                                    <form
                                        method="post"
                                        action="admin.php"
                                        class="js-confirm-book-action"
                                        data-confirm-message="Are you sure you want to permanently delete this book?"
                                        style="display:inline;"
                                    >
                                        <input type="hidden" name="action" value="delete_book_permanently">
                                        <input type="hidden" name="book_id" value="<?= (int) $binned['book_id'] ?>">
                                        <button type="submit">Delete Permanently</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Recycle Bin is empty.</p>
            <?php endif; ?>
        </section>

        <hr>

        <!-- Borrowed and Returned Books Records -->
        <section>
            <h2>Borrowed &amp; Returned Books Records</h2>
            <?php if ($loanRecords): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Loan ID</th>
                            <th>Student Name</th>
                            <th>Admission No.</th>
                            <th>Faculty</th>
                            <th>Book Title</th>
                            <th>Author</th>
                            <th>Borrowed Date</th>
                            <th>Due Date</th>
                            <th>Returned Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($loanRecords as $rec): ?>
                            <?php
                            $rawStatus = strtolower((string) ($rec['status'] ?? ''));
                            $dueDateStr = !empty($rec['due_date']) ? date('Y-m-d', strtotime((string) $rec['due_date'])) : '';
                            $returnedStr = !empty($rec['returned_at']) ? date('Y-m-d', strtotime((string) $rec['returned_at'])) : '—';

                            if ($rawStatus === 'returned' || !empty($rec['returned_at'])) {
                                $displayStatus = 'Returned';
                            } elseif ($dueDateStr !== '' && $dueDateStr < $today) {
                                $displayStatus = 'OVERDUE';
                            } else {
                                $displayStatus = 'Borrowed';
                            }
                            ?>
                            <tr>
                                <td>#<?= (int) $rec['loan_id'] ?></td>
                                <td><?= e($rec['student_name']) ?></td>
                                <td><?= e($rec['admission_number']) ?></td>
                                <td><?= e($rec['faculty']) ?></td>
                                <td><?= e($rec['book_title']) ?></td>
                                <td><?= e($rec['book_author']) ?></td>
                                <td><?= e(date('Y-m-d', strtotime((string) $rec['borrowed_at']))) ?></td>
                                <td><?= $dueDateStr !== '' ? e($dueDateStr) : 'N/A' ?></td>
                                <td><?= e($returnedStr) ?></td>
                                <td><?= e($displayStatus) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No borrowing or return records found yet.</p>
            <?php endif; ?>
        </section>
    </main>

    <footer>&copy; Brinson Library 2026 &mdash; designed by Legitimacy Solutions</footer>

    <script>
    document.querySelectorAll('.toggle-pass').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = document.getElementById(this.dataset.target);
            if (!input) return;

            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            this.textContent = isHidden ? 'Hide' : 'Show';
            this.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    });

    document.querySelectorAll('.js-confirm-book-action').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            const message = this.dataset.confirmMessage || 'Are you sure you want to delete this book?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
    </script>
</body>
</html>