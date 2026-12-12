<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/guard.php';

requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$bookId = filter_input(INPUT_POST, 'book_id', FILTER_VALIDATE_INT);

if (!$bookId || $bookId <= 0) {
    $_SESSION['flash_error'] = 'Invalid book selection.';
    header('Location: dashboard.php');
    exit;
}

try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    // Lock active loans for this user to enforce the 4-book limit and prevent duplicate active borrows
    $activeLoansStmt = $pdo->prepare(
        "SELECT loan_id, book_id
         FROM borrow_records
         WHERE student_id = ? AND status = 'borrowed'
         FOR UPDATE"
    );
    $activeLoansStmt->execute([$userId]);
    $activeLoans = $activeLoansStmt->fetchAll();

    if (count($activeLoans) >= 4) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'You already have the maximum of 4 borrowed books.';
        header('Location: dashboard.php');
        exit;
    }

    foreach ($activeLoans as $loan) {
        if ((int) $loan['book_id'] === $bookId) {
            $pdo->rollBack();
            $_SESSION['flash_error'] = 'You already have an active copy of this book borrowed.';
            header('Location: dashboard.php');
            exit;
        }
    }

    // Lock book row and verify it is active and has available copies
    $bookStmt = $pdo->prepare(
        "SELECT book_id, title, available_copies, is_active
         FROM books
         WHERE book_id = ?
         FOR UPDATE"
    );
    $bookStmt->execute([$bookId]);
    $book = $bookStmt->fetch();

    if (!$book || (int) $book['is_active'] !== 1 || (int) $book['available_copies'] <= 0) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Sorry, this book is unavailable.';
        header('Location: dashboard.php');
        exit;
    }

    // Record borrow with a 14-day due date
    $insertLoan = $pdo->prepare(
        "INSERT INTO borrow_records (student_id, book_id, borrowed_at, due_date, status)
         VALUES (?, ?, CURRENT_TIMESTAMP, DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 14 DAY), 'borrowed')"
    );
    $insertLoan->execute([$userId, $bookId]);

    // Decrement available copies safely
    $updateBook = $pdo->prepare(
        "UPDATE books
         SET available_copies = available_copies - 1
         WHERE book_id = ? AND available_copies > 0"
    );
    $updateBook->execute([$bookId]);

    if ($updateBook->rowCount() === 0) {
        throw new RuntimeException('Unable to update available book copies.');
    }

    $pdo->commit();
    $_SESSION['flash_success'] = 'Borrowed "' . (string) $book['title'] . '" successfully.';
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Borrow error: ' . $e->getMessage());
    $_SESSION['flash_error'] = 'Could not process your borrow request. Please try again.';
}

header('Location: dashboard.php');
exit;