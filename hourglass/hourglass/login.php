<?php
require_once __DIR__ . '/config.php';

// Initialize variables
$email = '';
$errors = [];
$success_message = '';
// Local debug helpers
$is_local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1']);
$debug_mode = $is_local && isset($_GET['debug']); // require ?debug=1 from localhost to show on-screen debug
$debug_messages = [];

// Check for success messages from session (e.g., after password reset)
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Prefill email if provided by previous flow (e.g., after signup detect existing account)
if (isset($_SESSION['prefill_email']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $email = $_SESSION['prefill_email'];
    unset($_SESSION['prefill_email']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $password = trim($_POST['password'] ?? '');

    // Validate input
    if (empty($email)) {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (empty($password)) {
        $errors[] = 'Password is required.';
    }

    // Process login if no validation errors
    if (empty($errors)) {
        $stmt = $mysqli->prepare('SELECT id, name, password FROM users WHERE email = ? LIMIT 1');
        
        if ($stmt) {
            $stmt->bind_param('s', $email);
            $stmt->execute();
            
            // Get user data
            $user = null;
            if (method_exists($stmt, 'get_result')) {
                $result = $stmt->get_result();
                $user = $result ? $result->fetch_assoc() : null;
            } else {
                $stmt->bind_result($uid, $uname, $upass);
                if ($stmt->fetch()) {
                    $user = ['id' => $uid, 'name' => $uname, 'password' => $upass];
                }
            }
            $stmt->close();
            
            // Verify password
            if (!$user || !password_verify($password, $user['password'])) {
                $errors[] = 'Invalid email or password.';
            } else {
                // LOGIN SUCCESS
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                
                // REDIRECT TO DASHBOARD
                header('Location: dashboard.php');
                exit;
            }
        } else {
            $errors[] = 'Database connection error.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Hourglass | Log In</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="assets/css/styles.css" />
</head>
<body class="auth-body">
    <main class="auth-wrapper">
        <section class="auth-card">
            <div class="logo-circle">
                <span class="logo-icon">⌛</span>
            </div>
            <h1 class="auth-title">Stay Hydrated, Stay Healthy</h1>
            
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success" role="status" aria-live="polite">
                    <div class="alert-content">
                        <span class="alert-icon">✓</span>
                        <span><?php echo htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" role="alert" aria-live="assertive" tabindex="-1">
                    <div class="alert-content">
                        <span class="alert-icon">⚠</span>
                        <ul>
                            <?php foreach ($errors as $error): ?>
                                <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($debug_messages) && $debug_mode): ?>
                <div class="alert alert-success" role="status" aria-live="polite">
                    <div class="alert-content">
                        <span class="alert-icon">ℹ</span>
                        <ul>
                            <?php foreach ($debug_messages as $dm): ?>
                                <li><?php echo htmlspecialchars($dm, ENT_QUOTES, 'UTF-8'); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>
            <form method="POST" action="login.php" class="auth-form" novalidate>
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
                        value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" 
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
                            placeholder="Enter your password" 
                            required 
                            autocomplete="current-password"
                            aria-required="true"
                        />
                        <button 
                            type="button" 
                            class="toggle-password" 
                            aria-label="Toggle password visibility"
                            aria-pressed="false"
                        >
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-eye">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-eye-off" style="display:none;">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </label>
                
                <button type="submit" class="btn btn-primary">Log In</button>
                
                <a href="forgot-password.php" class="link-muted">Forgot Password?</a>
                
                <div class="divider">
                    <span>OR</span>
                </div>
                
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
            
            <p class="auth-footer">
                Don't have an account?
                <a href="signup.php">Sign Up</a>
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
            const toggleBtn = document.querySelector('.toggle-password');
            const passwordInput = document.querySelector('input[type="password"]');
            const iconEye = document.querySelector('.icon-eye');
            const iconEyeOff = document.querySelector('.icon-eye-off');
            
            if (toggleBtn && passwordInput) {
                toggleBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    const isPassword = passwordInput.getAttribute('type') === 'password';
                    const newType = isPassword ? 'text' : 'password';
                    
                    passwordInput.setAttribute('type', newType);
                    toggleBtn.setAttribute('aria-pressed', !isPassword);
                    
                    // Toggle icons
                    if (iconEye && iconEyeOff) {
                        iconEye.style.display = isPassword ? 'none' : 'block';
                        iconEyeOff.style.display = isPassword ? 'block' : 'none';
                    }
                });
            }
            
            // Auto-focus on first error field if present
            const firstError = document.querySelector('.alert-error');
            if (firstError) {
                firstError.setAttribute('tabindex', '0');
                firstError.focus();
            }
        });
    </script>
</body>
</html>