<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/guard.php';

requireLogin();

if (($_SESSION['role'] ?? '') === 'admin') {
    header('Location: admin.php');
    exit;
}

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Generates a clean, zero-dependency A4 PDF binary in pure PHP.
 */
function buildReceiptPdf(array $meta, array $owedBooks, string $today): string
{
    $esc = static fn(string $s): string => str_replace(
        ['\\', '(', ')', "\r", "\n"],
        ['\\\\', '\\(', '\\)', '', ' '],
        preg_replace('/[^\x20-\x7E]/', '?', $s) ?? ''
    );

    $lines = [];
    $y = 780;

    $addText = static function (string $text, int $x, int $size = 10, bool $bold = false) use (&$lines, &$y, $esc): void {
        $font = $bold ? '/F2' : '/F1';
        $lines[] = "BT {$font} {$size} Tf {$x} {$y} Td (" . $esc($text) . ") Tj ET";
    };

    $addText('BRINSON LIBRARY - BORROWED BOOKS RECEIPT', 50, 15, true);
    $y -= 18;
    $addText('Official Member Loan Statement', 50, 10, false);
    $y -= 14;
    $lines[] = '0.6 w 50 ' . $y . ' m 545 ' . $y . ' l S';
    $y -= 20;

    $details = [
        'Receipt No: ' . $meta['receiptCode'],
        'Generated At: ' . $meta['generatedAt'],
        'Member Name: ' . $meta['userName'],
        'Admission Number: ' . $meta['admissionNumber'],
        'Faculty: ' . $meta['faculty'],
        'Email: ' . $meta['email'],
        'Total Books Currently Owed: ' . count($owedBooks) . ' / 4',
    ];

    foreach ($details as $detail) {
        $addText($detail, 50, 10, false);
        $y -= 15;
    }

    $y -= 8;
    $lines[] = '0.6 w 50 ' . $y . ' m 545 ' . $y . ' l S';
    $y -= 20;
    $addText('BOOKS CURRENTLY OWED', 50, 12, true);
    $y -= 18;

    if ($owedBooks) {
        $addText('ID   | Title                          | Author               | Borrowed   | Due Date   | Status', 50, 9, true);
        $y -= 12;
        $lines[] = '0.4 w 50 ' . $y . ' m 545 ' . $y . ' l S';
        $y -= 14;

        foreach ($owedBooks as $item) {
            if ($y < 80) {
                break;
            }
            $dueDateStr = $item['due_date'] ? date('Y-m-d', strtotime((string) $item['due_date'])) : 'N/A';
            $isOverdue = ($dueDateStr !== 'N/A' && $dueDateStr < $today);
            $status = $isOverdue ? 'OVERDUE' : 'Borrowed';

            $idCol = str_pad('#' . (int) $item['loan_id'], 4);
            $titleCol = str_pad(mb_strimwidth((string) $item['title'], 0, 30, '...'), 30);
            $authorCol = str_pad(mb_strimwidth((string) $item['author'], 0, 20, '...'), 20);
            $borCol = str_pad(date('Y-m-d', strtotime((string) $item['borrowed_at'])), 10);
            $dueCol = str_pad($dueDateStr, 10);

            $rowText = "{$idCol} | {$titleCol} | {$authorCol} | {$borCol} | {$dueCol} | {$status}";
            $addText($rowText, 50, 8, false);
            $y -= 14;
        }
    } else {
        $addText('No books currently owed. All borrowed books have been returned.', 50, 10, false);
        $y -= 16;
    }

    $y -= 18;
    $lines[] = '0.4 w 50 ' . $y . ' m 545 ' . $y . ' l S';
    $y -= 15;
    $addText('Brinson Library 2026 - designed by Legitimacy Solutions', 50, 9, false);

    $stream = implode("\n", $lines);

    $objects = [];
    $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj";
    $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj";
    $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>\nendobj";
    $objects[] = "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj";
    $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>\nendobj";
    $objects[] = "6 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold >>\nendobj";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= $obj . "\n";
    }

    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1, $n = count($objects); $i <= $n; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n{$xrefPos}\n%%EOF";

    return $pdf;
}

$pdo = getDbConnection();
$userId = (int) $_SESSION['user_id'];
$userName = (string) $_SESSION['name'];
$admissionNumber = (string) ($_SESSION['admission_number'] ?? '');
$faculty = (string) ($_SESSION['faculty'] ?? '');
$email = (string) ($_SESSION['email'] ?? '');

$stmt = $pdo->prepare(
    "SELECT
        br.loan_id,
        br.borrowed_at,
        br.due_date,
        b.title,
        b.author,
        b.publication_year,
        b.category
     FROM borrow_records br
     JOIN books b ON b.book_id = br.book_id
     WHERE br.student_id = ? AND br.status = 'borrowed'
     ORDER BY br.borrowed_at ASC"
);
$stmt->execute([$userId]);
$owedBooks = $stmt->fetchAll();

$receiptCode = 'BRN-' . date('YmdHis') . '-' . $userId;
$generatedAt = date('Y-m-d H:i:s');
$today = date('Y-m-d');
$downloadFormat = strtolower(trim((string) ($_GET['download'] ?? '')));

// Direct Word (.doc) download - no printer dialog
if ($downloadFormat === 'doc') {
    $fileName = 'Brinson_Library_Receipt_' . $receiptCode . '.doc';
    header('Content-Type: application/msword; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    ?>
    <html xmlns:o="urn:schemas-microsoft-com:office:office"
          xmlns:w="urn:schemas-microsoft-com:office:word"
          xmlns="http://www.w3.org/TR/REC-html40">
    <head>
        <meta charset="UTF-8">
        <title>Brinson Library Receipt - <?= e($receiptCode) ?></title>
        <style>
            body { font-family: Arial, sans-serif; color: #111111; line-height: 1.45; }
            h1 { font-size: 18pt; margin-bottom: 4pt; }
            h2 { font-size: 13pt; margin-top: 16pt; margin-bottom: 6pt; }
            p { margin: 3pt 0; font-size: 10.5pt; }
            table { width: 100%; border-collapse: collapse; margin-top: 8pt; font-size: 9.5pt; }
            th, td { border: 1px solid #333333; padding: 6pt; text-align: left; }
            th { background-color: #efefef; }
            .footer { margin-top: 20pt; font-size: 9pt; color: #555555; border-top: 1px solid #cccccc; padding-top: 6pt; }
        </style>
    </head>
    <body>
        <h1>Brinson Library — Borrowed Books Receipt</h1>
        <p><strong>Receipt No:</strong> <?= e($receiptCode) ?></p>
        <p><strong>Generated At:</strong> <?= e($generatedAt) ?></p>
        <p><strong>Member Name:</strong> <?= e($userName) ?></p>
        <p><strong>Admission Number:</strong> <?= e($admissionNumber) ?></p>
        <p><strong>Faculty:</strong> <?= e($faculty) ?></p>
        <p><strong>Email:</strong> <?= e($email) ?></p>
        <p><strong>Total Books Currently Owed:</strong> <?= count($owedBooks) ?> / 4</p>

        <h2>Books Currently Owed</h2>
        <?php if ($owedBooks): ?>
            <table>
                <thead>
                    <tr>
                        <th>Loan ID</th>
                        <th>Title</th>
                        <th>Author</th>
                        <th>Year</th>
                        <th>Category</th>
                        <th>Borrowed Date</th>
                        <th>Due Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($owedBooks as $item): ?>
                        <?php
                        $dueDateStr = $item['due_date'] ? date('Y-m-d', strtotime((string) $item['due_date'])) : '';
                        $isOverdue = ($dueDateStr !== '' && $dueDateStr < $today);
                        ?>
                        <tr>
                            <td>#<?= (int) $item['loan_id'] ?></td>
                            <td><?= e($item['title']) ?></td>
                            <td><?= e($item['author']) ?></td>
                            <td><?= e($item['publication_year']) ?></td>
                            <td><?= e($item['category']) ?></td>
                            <td><?= e(date('Y-m-d', strtotime((string) $item['borrowed_at']))) ?></td>
                            <td><?= $dueDateStr !== '' ? e($dueDateStr) : 'N/A' ?></td>
                            <td><?= $isOverdue ? 'OVERDUE' : 'Borrowed' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No books currently owed. All borrowed books have been returned.</p>
        <?php endif; ?>

        <p class="footer">&copy; Brinson Library 2026 &mdash; designed by Legitimacy Solutions</p>
    </body>
    </html>
    <?php
    exit;
}

// Direct PDF (.pdf) download - no printer dialog
if ($downloadFormat === 'pdf') {
    $pdfBinary = buildReceiptPdf([
        'receiptCode'     => $receiptCode,
        'generatedAt'     => $generatedAt,
        'userName'        => $userName,
        'admissionNumber' => $admissionNumber,
        'faculty'         => $faculty,
        'email'           => $email,
    ], $owedBooks, $today);

    $fileName = 'Brinson_Library_Receipt_' . $receiptCode . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . strlen($pdfBinary));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    echo $pdfBinary;
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borrowed Books Receipt - Brinson Library</title>
    <link rel="stylesheet" href="design.css">
    <link rel="icon" type="image/jpeg" href="images/image2.jpeg">
    <style>
        .receipt-actions {
            display: inline-flex;
            align-items: center;
            gap: 12px;
        }
        .download-dropdown {
            position: relative;
            display: inline-block;
        }
        .download-menu {
            display: none;
            position: absolute;
            top: 100%;
            left: 0;
            min-width: 170px;
            background: #ffffff;
            border: 1px solid #333333;
            z-index: 20;
        }
        .download-menu a {
            display: block;
            padding: 8px 12px;
            text-decoration: none;
            color: #111111;
        }
        .download-menu a + a {
            border-top: 1px solid #dddddd;
        }
        .download-menu a:hover,
        .download-menu a:focus {
            background: #f0f0f0;
        }
        .download-dropdown:hover .download-menu,
        .download-dropdown:focus-within .download-menu {
            display: block;
        }
    </style>
</head>
<body>
    <nav>
        <div>
            <img src="images/logo.jpeg" alt="Brinson Library Logo">&nbsp;
            <span>Welcome to Brinson Library</span>
            | <a href="dashboard.php">Back to Portal</a>
            | <a href="logout.php">Logout</a>
            <hr>
        </div>
    </nav>

    <main>
        <div class="receipt-actions">
            <div class="download-dropdown">
                <button type="button" aria-haspopup="true">Download Receipt</button>
                <div class="download-menu" role="menu">
                    <a href="receipt.php?download=doc" role="menuitem">Word (.doc)</a>
                    <a href="receipt.php?download=pdf" role="menuitem">PDF (.pdf)</a>
                </div>
            </div>
            <a href="dashboard.php">Back to Dashboard</a>
        </div>
        <br>

        <section>
            <h1>Brinson Library — Borrowed Books Receipt</h1>
            <p><strong>Receipt No:</strong> <?= e($receiptCode) ?></p>
            <p><strong>Generated At:</strong> <?= e($generatedAt) ?></p>
            <p><strong>Member Name:</strong> <?= e($userName) ?></p>
            <p><strong>Admission Number:</strong> <?= e($admissionNumber) ?></p>
            <p><strong>Faculty:</strong> <?= e($faculty) ?></p>
            <p><strong>Email:</strong> <?= e($email) ?></p>
            <p><strong>Total Books Currently Owed:</strong> <?= count($owedBooks) ?> / 4</p>
        </section>

        <hr>

        <section>
            <h2>Books Currently Owed</h2>

            <?php if ($owedBooks): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Loan ID</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Publication Year</th>
                            <th>Category</th>
                            <th>Borrowed Date</th>
                            <th>Due Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($owedBooks as $item): ?>
                            <?php
                            $dueDateStr = $item['due_date'] ? date('Y-m-d', strtotime((string) $item['due_date'])) : '';
                            $isOverdue = ($dueDateStr !== '' && $dueDateStr < $today);
                            ?>
                            <tr>
                                <td>#<?= (int) $item['loan_id'] ?></td>
                                <td><?= e($item['title']) ?></td>
                                <td><?= e($item['author']) ?></td>
                                <td><?= e($item['publication_year']) ?></td>
                                <td><?= e($item['category']) ?></td>
                                <td><?= e(date('Y-m-d', strtotime((string) $item['borrowed_at']))) ?></td>
                                <td><?= $dueDateStr !== '' ? e($dueDateStr) : 'N/A' ?></td>
                                <td><?= $isOverdue ? 'OVERDUE' : 'Borrowed' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>No books currently owed. All borrowed books have been returned.</p>
            <?php endif; ?>
        </section>
    </main>

    <footer>&copy; Brinson Library 2026 &mdash; designed by Legitimacy Solutions</footer>
</body>
</html>