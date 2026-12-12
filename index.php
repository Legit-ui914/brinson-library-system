<?php
declare(strict_types=1);

session_start();

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin.php' : 'dashboard.php'));
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

$allowedModes = ['first_time', 'student', 'admin'];
$mode = $_GET['mode'] ?? 'first_time';
if (!in_array($mode, $allowedModes, true)) {
    $mode = 'first_time';
}

$error = $_SESSION['login_error'] ?? '';
$old = $_SESSION['old_input'] ?? [];
unset($_SESSION['login_error'], $_SESSION['old_input']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Brinson Library - Access Portal</title>
    <link rel="stylesheet" href="design.css">
    <link rel="icon" type="image/jpeg" href="images/image2.jpeg">
</head>
<body>
    <nav>
        <div>
            <img src="images/logo.jpeg" alt="Brinson Library Logo">&nbsp;
            <span>Welcome to Brinson Library</span>
            <hr>
        </div>
    </nav>

    <main>
        <h1>Brinson Library Self-Service Portal</h1>

        <div class="portal-tabs" role="navigation" aria-label="Portal Sign In Modes">
            <a
                href="index.php?mode=first_time"
                class="portal-tab<?= $mode === 'first_time' ? ' is-active' : '' ?>"
                <?= $mode === 'first_time' ? 'aria-current="page"' : '' ?>
            >First-Time Student Verification</a>

            <a
                href="index.php?mode=student"
                class="portal-tab<?= $mode === 'student' ? ' is-active' : '' ?>"
                <?= $mode === 'student' ? 'aria-current="page"' : '' ?>
            >Returning Student Sign In</a>

            <a
                href="index.php?mode=admin"
                class="portal-tab<?= $mode === 'admin' ? ' is-active' : '' ?>"
                <?= $mode === 'admin' ? 'aria-current="page"' : '' ?>
            >Admin Sign In</a>
        </div>

        <?php if ($error !== ''): ?>
            <p role="alert"><strong><?= e($error) ?></strong></p>
        <?php endif; ?>

        <?php if ($mode === 'first_time'): ?>
            <p>Enter your exact student details to verify your record and set your unique library pass.</p>

            <form action="auth.php" method="post" autocomplete="off">
                <input type="hidden" name="login_type" value="first_time">

                <table>
                    <tr>
                        <th><label for="name">Full Name</label></th>
                        <td>
                            <input
                                id="name"
                                type="text"
                                name="name"
                                value="<?= e($old['name'] ?? '') ?>"
                                required
                            >
                        </td>
                    </tr>
                    <tr>
                        <th><label for="admission_number">Admission Number</label></th>
                        <td>
                            <input
                                id="admission_number"
                                type="text"
                                name="admission_number"
                                value="<?= e($old['admission_number'] ?? '') ?>"
                                placeholder="e.g. EB1/38470/24"
                                required
                            >
                        </td>
                    </tr>
                    <tr>
                        <th><label for="faculty">Faculty</label></th>
                        <td>
                            <?php $selectedFaculty = $old['faculty'] ?? ''; ?>
                            <select id="faculty" name="faculty" required>
                                <option value="" disabled <?= $selectedFaculty === '' ? 'selected' : '' ?>>
                                    Choose your faculty
                                </option>
                                <?php
                                $faculties = [
                                    'Science and Technology',
                                    'Education',
                                    'Environment',
                                    'Law',
                                    'Nursing',
                                    'Engineering',
                                ];
                                foreach ($faculties as $fac):
                                ?>
                                    <option value="<?= e($fac) ?>" <?= $selectedFaculty === $fac ? 'selected' : '' ?>>
                                        <?= e($fac) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="email">Email</label></th>
                        <td>
                            <input
                                id="email"
                                type="email"
                                name="email"
                                value="<?= e($old['email'] ?? '') ?>"
                                required
                            >
                        </td>
                    </tr>
                    <tr>
                        <th>Gender</th>
                        <td>
                            <?php $selectedGender = $old['gender'] ?? ''; ?>
                            <label>
                                <input type="radio" name="gender" value="Male" <?= $selectedGender === 'Male' ? 'checked' : '' ?> required>
                                Male
                            </label>
                            <label>
                                <input type="radio" name="gender" value="Female" <?= $selectedGender === 'Female' ? 'checked' : '' ?>>
                                Female
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="new_pass">Create Unique Pass</label></th>
                        <td>
                            <div class="password-wrapper">
                                <input
                                    id="new_pass"
                                    type="password"
                                    name="new_pass"
                                    minlength="6"
                                    placeholder="At least 6 characters"
                                    required
                                >
                                <button
                                    type="button"
                                    class="toggle-pass"
                                    data-target="new_pass"
                                    aria-label="Show password"
                                >Show</button>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="confirm_pass">Confirm Pass</label></th>
                        <td>
                            <div class="password-wrapper">
                                <input
                                    id="confirm_pass"
                                    type="password"
                                    name="confirm_pass"
                                    minlength="6"
                                    required
                                >
                                <button
                                    type="button"
                                    class="toggle-pass"
                                    data-target="confirm_pass"
                                    aria-label="Show password"
                                >Show</button>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><button type="submit">Verify &amp; Enter</button></td>
                        <td><button type="reset">Clear</button></td>
                    </tr>
                </table>
            </form>

        <?php elseif ($mode === 'student'): ?>
            <p>Already verified? Sign in with your Admission Number and personal pass.</p>

            <form action="auth.php" method="post" autocomplete="off">
                <input type="hidden" name="login_type" value="student">

                <table>
                    <tr>
                        <th><label for="admission_number">Admission Number</label></th>
                        <td>
                            <input
                                id="admission_number"
                                type="text"
                                name="identifier"
                                value="<?= e($old['identifier'] ?? '') ?>"
                                placeholder="e.g. EB1/38470/24"
                                required
                            >
                        </td>
                    </tr>
                    <tr>
                        <th><label for="student_pass">Pass</label></th>
                        <td>
                            <div class="password-wrapper">
                                <input id="student_pass" type="password" name="pass" required>
                                <button
                                    type="button"
                                    class="toggle-pass"
                                    data-target="student_pass"
                                    aria-label="Show password"
                                >Show</button>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><button type="submit">Proceed</button></td>
                        <td><button type="reset">Cancel</button></td>
                    </tr>
                </table>
            </form>

        <?php else: ?>
            <p>Administrator access only.</p>

            <form action="auth.php" method="post" autocomplete="off">
                <input type="hidden" name="login_type" value="admin">

                <table>
                    <tr>
                        <th><label for="admin_email">Admin Email</label></th>
                        <td>
                            <input
                                id="admin_email"
                                type="email"
                                name="identifier"
                                value="<?= e($old['identifier'] ?? '') ?>"
                                placeholder="jww.9948@gmail.com"
                                required
                            >
                        </td>
                    </tr>
                    <tr>
                        <th><label for="admin_pass">Pass</label></th>
                        <td>
                            <div class="password-wrapper">
                                <input id="admin_pass" type="password" name="pass" required>
                                <button
                                    type="button"
                                    class="toggle-pass"
                                    data-target="admin_pass"
                                    aria-label="Show password"
                                >Show</button>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><button type="submit">Proceed</button></td>
                        <td><button type="reset">Cancel</button></td>
                    </tr>
                </table>
            </form>
        <?php endif; ?>

        <div class="hero-banner">
            <img src="images/image3.jpeg" alt="Brinson Library self-service kiosk and stacked books">
            <div class="hero-banner-overlay">
                <h1>Brinson Library Self-Service Portal</h1>
                <p>Verify your pass, check out up to four books, return titles with confirmation, and print your borrow receipt.</p>
            </div>
        </div>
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
    </script>
</body>
</html>