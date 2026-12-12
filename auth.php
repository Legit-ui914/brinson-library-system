<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$loginType = $_POST['login_type'] ?? 'first_time';
$pdo = getDbConnection();

function failAuth(string $mode, string $message, array $oldInput = []): never
{
    $_SESSION['login_error'] = $message;
    $_SESSION['old_input'] = $oldInput;
    header('Location: index.php?mode=' . urlencode($mode));
    exit;
}

function startUserSession(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['student_id'];
    $_SESSION['name'] = (string) $user['name'];
    $_SESSION['admission_number'] = $user['admission_number'] !== null ? (string) $user['admission_number'] : null;
    $_SESSION['email'] = (string) $user['email'];
    $_SESSION['role'] = (string) $user['role'];
    $_SESSION['faculty'] = (string) $user['faculty'];
    $_SESSION['last_activity'] = time();
}

try {
    if ($loginType === 'first_time') {
        $name            = trim($_POST['name'] ?? '');
        $admissionNumber = trim($_POST['admission_number'] ?? '');
        $faculty         = trim($_POST['faculty'] ?? '');
        $email           = strtolower(trim($_POST['email'] ?? ''));
        $gender          = trim($_POST['gender'] ?? '');
        $newPass         = $_POST['new_pass'] ?? '';
        $confirmPass     = $_POST['confirm_pass'] ?? '';

        $old = [
            'name' => $name,
            'admission_number' => $admissionNumber,
            'faculty' => $faculty,
            'email' => $email,
            'gender' => $gender,
        ];

        if ($name === '' || $admissionNumber === '' || $faculty === '' || $email === '' || $gender === '') {
            failAuth('first_time', 'All student fields are required.', $old);
        }

        if (strlen($newPass) < 6) {
            failAuth('first_time', 'Your unique pass must be at least 6 characters long.', $old);
        }

        if ($newPass !== $confirmPass) {
            failAuth('first_time', 'Pass confirmation does not match.', $old);
        }

        // Compare entered details against registered active students in database
        $stmt = $pdo->prepare(
            "SELECT student_id, name, admission_number, email, role, faculty, gender, pass_set, is_active
             FROM students
             WHERE LOWER(admission_number) = LOWER(?)
               AND LOWER(name) = LOWER(?)
               AND faculty = ?
               AND LOWER(email) = LOWER(?)
               AND gender = ?
               AND role = 'student'
             LIMIT 1"
        );
        $stmt->execute([$admissionNumber, $name, $faculty, $email, $gender]);
        $student = $stmt->fetch();

        if (!$student || (int) $student['is_active'] !== 1) {
            failAuth('first_time', 'Access denied: Your details do not match any registered student in our database.', $old);
        }

        if ((int) $student['pass_set'] === 1) {
            failAuth(
                'student',
                'Your account is already verified. Please sign in using your Admission Number and Pass.',
                ['identifier' => $student['admission_number']]
            );
        }

        // Save the student's unique pass and mark account as verified
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $update = $pdo->prepare(
            "UPDATE students
             SET password_hash = ?, pass_set = 1
             WHERE student_id = ? AND pass_set = 0"
        );
        $update->execute([$hash, (int) $student['student_id']]);

        startUserSession($student);
        $_SESSION['flash_success'] = 'Identity verified and personal pass saved. Welcome to Brinson Library!';
        header('Location: dashboard.php');
        exit;
    }

    if ($loginType === 'student') {
        $identifier = trim($_POST['identifier'] ?? '');
        $pass = $_POST['pass'] ?? '';

        if ($identifier === '' || $pass === '') {
            failAuth('student', 'Please enter your Admission Number and Pass.', ['identifier' => $identifier]);
        }

        $stmt = $pdo->prepare(
            "SELECT student_id, name, admission_number, email, role, faculty, password_hash, pass_set, is_active
             FROM students
             WHERE LOWER(admission_number) = LOWER(?) AND role = 'student'
             LIMIT 1"
        );
        $stmt->execute([$identifier]);
        $student = $stmt->fetch();

        if (!$student || (int) $student['is_active'] !== 1) {
            failAuth('student', 'Unregistered or inactive student account.', ['identifier' => $identifier]);
        }

        if ((int) $student['pass_set'] === 0) {
            failAuth(
                'first_time',
                'First-time access detected. Please verify your full student details and create your unique pass first.',
                ['admission_number' => $student['admission_number']]
            );
        }

        if (!password_verify($pass, (string) $student['password_hash'])) {
            failAuth('student', 'Incorrect pass. Access denied.', ['identifier' => $identifier]);
        }

        startUserSession($student);
        header('Location: dashboard.php');
        exit;
    }

    if ($loginType === 'admin') {
        $identifier = strtolower(trim($_POST['identifier'] ?? ''));
        $pass = $_POST['pass'] ?? '';

        if ($identifier === '' || $pass === '') {
            failAuth('admin', 'Please enter your Admin Email and Pass.', ['identifier' => $identifier]);
        }

        $stmt = $pdo->prepare(
            "SELECT student_id, name, admission_number, email, role, faculty, password_hash, is_active
             FROM students
             WHERE LOWER(email) = ? AND role = 'admin'
             LIMIT 1"
        );
        $stmt->execute([$identifier]);
        $admin = $stmt->fetch();

        if (!$admin || (int) $admin['is_active'] !== 1 || !password_verify($pass, (string) $admin['password_hash'])) {
            failAuth('admin', 'Invalid administrator credentials.', ['identifier' => $identifier]);
        }

        startUserSession($admin);
        header('Location: admin.php');
        exit;
    }

    failAuth('first_time', 'Invalid sign-in mode.');
} catch (Throwable $e) {
    error_log('Auth error: ' . $e->getMessage());
    failAuth('first_time', 'A system error occurred while verifying your details. Please try again.');
}