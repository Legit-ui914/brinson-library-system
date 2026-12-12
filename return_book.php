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
$loanId = filter_input(INPUT_POST, 'loan_id', FILTER_VALIDATE_INT);

$confirmTitle    = trim($_POST['confirm_title'] ?? '');
$confirmAuthor   = trim($_POST['confirm_author'] ?? '');
$confirmYear     = filter_input(INPUT_POST, 'confirm_year', FILTER_VALIDATE_INT);
$confirmCategory = trim($_POST['confirm_category'] ?? '');

if (!$loanId || $loanId <= 0) {
    $_SESSION['flash_error'] = 'Invalid borrow record selected for return.';
    header('Location: dashboard.php');
    exit;
}

if ($confirmTitle === '' || $confirmAuthor === '' || !$confirmYear || $confirmCategory === '') {
    $_SESSION['flash_error'] = 'Please complete all book specification fields to return the book.';
    header('Location: dashboard.php');
    exit;
}

try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    // Lock the active loan belonging to the current user and join the borrowed book's exact specs
    $stmt = $pdo->prepare(
        "SELECT
            br.loan_id,
            br.book_id,
            b.title,
            b.author,
            b.publication_year,
            b.category,
            b.available_copies,
            b.total_copies
         FROM borrow_records br
         JOIN books b ON b.book_id = br.book_id
         WHERE br.loan_id = ?
           AND br.student_id = ?
           AND br.status = 'borrowed'
         FOR UPDATE"
    );
    $stmt->execute([$loanId, $userId]);
    $loan = $stmt->fetch();

    if (!$loan) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'No active borrowed record found for this book under your account.';
        header('Location: dashboard.php');
        exit;
    }

    // Verify entered specifications match the exact book the student borrowed
    $titleMatches    = mb_strtolower($confirmTitle, 'UTF-8') === mb_strtolower((string) $loan['title'], 'UTF-8');
    $authorMatches   = mb_strtolower($confirmAuthor, 'UTF-8') === mb_strtolower((string) $loan['author'], 'UTF-8');
    $yearMatches     = (int) $confirmYear === (int) $loan['publication_year'];
    $categoryMatches = mb_strtolower($confirmCategory, 'UTF-8') === mb_strtolower((string) $loan['category'], 'UTF-8');

    if (!$titleMatches || !$authorMatches || !$yearMatches || !$categoryMatches) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Return rejected: The details entered do not match the specifications of the book you borrowed.';
        header('Location: dashboard.php');
        exit;
    }

    // Lock the book row before updating copy count
    $lockBook = $pdo->prepare(
        "SELECT available_copies, total_copies
         FROM books
         WHERE book_id = ?
         FOR UPDATE"
    );
    $lockBook->execute([(int) $loan['book_id']]);
    $bookRow = $lockBook->fetch();

    if (!$bookRow || (int) $bookRow['available_copies'] >= (int) $bookRow['total_copies']) {
        throw new RuntimeException('Invalid book copy state during return.');
    }

    // Mark loan as returned
    $updateLoan = $pdo->prepare(
        "UPDATE borrow_records
         SET status = 'returned', returned_at = CURRENT_TIMESTAMP
         WHERE loan_id = ? AND student_id = ? AND status = 'borrowed'"
    );
    $updateLoan->execute([$loanId, $userId]);

    if ($updateLoan->rowCount() === 0) {
        throw new RuntimeException('Failed to update borrow record.');
    }

    // Restore one available copy
    $updateBook = $pdo->prepare(
        "UPDATE books
         SET available_copies = available_copies + 1
         WHERE book_id = ? AND available_copies < total_copies"
    );
    $updateBook->execute([(int) $loan['book_id']]);

    if ($updateBook->rowCount() === 0) {
        throw new RuntimeException('Failed to increment available copies.');
    }

    $pdo->commit();
    $_SESSION['flash_success'] = 'Book verified and returned: "' . (string) $loan['title'] . '".';
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Return verification error: ' . $e->getMessage());
    $_SESSION['flash_error'] = 'Could not process your return right now. Please try again.';
}

header('Location: dashboard.php');
exit;