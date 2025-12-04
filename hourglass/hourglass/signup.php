<?php
require_once __DIR__ . '/config.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($name === '') {
        $errors[] = 'Full name is required.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        if ($stmt = $mysqli->prepare('SELECT id FROM users WHERE email = ? LIMIT 1')) {
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                // If the email already exists, send the user to the login page
                // with a friendly message and prefill their email.
                $_SESSION['success_message'] = 'An account with that email already exists. Please log in.';
                $_SESSION['prefill_email'] = $email;
                header('Location: login.php');
                exit;
            }

            $stmt->close();
        } else {
            error_log('DB prepare failed: ' . $mysqli->error);
            $errors[] = 'Server error. Try again later.';
        }
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        if ($ins = $mysqli->prepare('INSERT INTO users (name, email, password) VALUES (?, ?, ?)')) {
            $ins->bind_param('sss', $name, $email, $hash);
            if ($ins->execute()) {
                $_SESSION['user_id'] = $mysqli->insert_id;
                $_SESSION['user_name'] = $name;
                header('Location: dashboard.php');
                exit;
            } else {
                error_log('Insert failed: ' . $ins->error);
                $errors[] = 'Unable to create account right now.';
            }
            $ins->close();
        } else {
            error_log('DB prepare failed: ' . $mysqli->error);
            $errors[] = 'Server error. Try again later.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Hourglass | Sign Up</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="auth-body">
    <main class="auth-wrapper">
        <section class="auth-card">
            <div class="logo-circle">
                <span class="logo-icon">⌛</span>
            </div>
            <h1 class="auth-title">Create Your Account</h1>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" role="alert" aria-live="assertive">
                    <div class="alert-content">
                        <span class="alert-icon">⚠</span>
                        <ul>
                            <?php foreach ($errors as $e): ?>
                                <li><?php echo htmlspecialchars($e, ENT_QUOTES, 'UTF-8'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" action="signup.php" class="auth-form" novalidate>
                <label class="input-field">
                    <span class="input-label">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        <span>Full Name</span>
                    </span>
                    <input
                        type="text"
                        name="name"
                        id="name"
                        value="<?php echo htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your full name"
                        required
                        autocomplete="name"
                        aria-required="true"
                    />
                </label>

                <label class="input-field">
                    <span class="input-label">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                            <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                        </svg>
                        <span>Email</span>
                    </span>
                    <input
                        type="email"
                        name="email"
                        id="email"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                        placeholder="Enter your email"
                        required
                        autocomplete="email"
                        aria-required="true"
                    />
                </label>

                <label class="input-field password-field">
                    <span class="input-label">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <span>Password</span>
                    </span>
                    <div class="password-input">
                        <input
                            type="password"
                            name="password"
                            id="password"
                            placeholder="Create a password"
                            required
                            autocomplete="new-password"
                            aria-required="true"
                        />
                        <button type="button" class="toggle-password" aria-label="Toggle password visibility" aria-pressed="false">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-eye">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-eye-off" style="display:none;">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </label>

                <label class="input-field password-field">
                    <span class="input-label">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        <span>Confirm Password</span>
                    </span>
                    <div class="password-input">
                        <input
                            type="password"
                            name="confirm_password"
                            id="confirm_password"
                            placeholder="Confirm your password"
                            required
                            autocomplete="new-password"
                            aria-required="true"
                        />
                        <button type="button" class="toggle-password" aria-label="Toggle password visibility" aria-pressed="false">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-eye">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-eye-off" style="display:none;">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </label>

                <button type="submit" class="btn btn-primary">Sign Up</button>

                <div class="divider"><span>OR</span></div>

                <button type="button" class="btn btn-google" aria-label="Continue with Google">
                    <svg width="20" height="20" viewBox="0 0 24 24">
                        <path fill="#EA4335" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/>
                        <path fill="#4285F4" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                    </svg>
                    Continue with Google
                </button>
            </form>

            <p class="auth-footer">Already have an account? 
                <a id="loginLink" href="<?php echo 'login.php' . (isset($_SESSION['prefill_email']) ? '?email=' . urlencode($_SESSION['prefill_email']) : ''); ?>">Log In</a>
            </p>

            <div class="water-drop-footer">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" opacity="0.3">
                    <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.32 0z"></path>
                </svg>
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // handle toggles for all password fields within the form
            document.querySelectorAll('.password-input').forEach(function(container) {
                var input = container.querySelector('input');
                var btn = container.querySelector('.toggle-password');
                var eye = btn ? btn.querySelector('.icon-eye') : null;
                var eyeOff = btn ? btn.querySelector('.icon-eye-off') : null;

                if (!input || !btn) return;

                btn.addEventListener('click', function(e) {
                    e.preventDefault();
                    var isPwd = input.getAttribute('type') === 'password';
                    input.setAttribute('type', isPwd ? 'text' : 'password');
                    btn.setAttribute('aria-pressed', isPwd ? 'true' : 'false');
                    if (eye && eyeOff) {
                        eye.style.display = isPwd ? 'none' : 'block';
                        eyeOff.style.display = isPwd ? 'block' : 'none';
                    }
                });
            });

            // focus first error if present
            var firstError = document.querySelector('.alert-error');
            if (firstError) {
                firstError.setAttribute('tabindex', '0');
                firstError.focus();
            }
        });
    </script>
</body>
</html>
