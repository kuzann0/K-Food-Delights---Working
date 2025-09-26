<?php
define('BASE_PATH', __DIR__ . '/..');
require_once BASE_PATH . '/bootstrap.php';

use KFoodDelights\Auth\AuthManager;
$auth = AuthManager::getInstance();

// Check if user is already logged in
if ($auth->isAuthenticated()) {
    // Redirect based on role
    if ($auth->hasRole('admin')) {
        header('Location: /capstone/k_food_admin/dashboard.php');
        exit();
    } elseif ($auth->hasRole('crew')) {
        header('Location: /capstone/k_food_crew/dashboard.php');
        exit();
    } elseif ($auth->hasRole('customer')) {
        header('Location: index.php');
        exit();
    }
}

// Initialize variables for potential error messages
$error = '';

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitizeInput($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        try {
            // Attempt login with AuthManager
            $result = $auth->login($username, $password);
            
            // Store redirect URL if set
            $redirect = isset($_SESSION['redirect_after_login']) ? $_SESSION['redirect_after_login'] : null;
            unset($_SESSION['redirect_after_login']);
            
            // Redirect based on role
            switch ($result['role_id']) {
                case 1: // Admin
                case 2: // Also Admin
                    header('Location: /capstone/k_food_admin/dashboard.php');
                    break;
                case 3: // Crew
                    header('Location: /capstone/k_food_crew/dashboard.php');
                    break;
                case 4: // Customer
                    header('Location: ' . ($redirect ?: 'index.php'));
                    break;
                default:
                    header('Location: index.php');
            }
            exit();
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | K-Food Delight</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/auth.css">
    <link rel="shortcut icon" href="../logo-tab-icon.ico" type="image/x-icon" />
</head>
<body>
    <?php include 'includes/nav.php'; ?>

    <div class="auth-container">
        <div class="auth-box">
            <div class="auth-header">
                <img src="../resources/images/logo.png" alt="K-Food Delight Logo" class="auth-logo">
                <h1>Welcome Back</h1>
                <p>Sign in to your account</p>
            </div>

            <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form class="auth-form" method="POST" action="login.php" id="loginForm">
                <div class="form-group">
                    <label for="username">
                        <i class="fas fa-user"></i>
                        Username
                    </label>
                    <input type="text" id="username" name="username" required
                           value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                </div>

                <div class="form-group">
                    <label for="password">
                        <i class="fas fa-lock"></i>
                        Password
                    </label>
                    <div class="password-input">
                        <input type="password" id="password" name="password" required>
                        <button type="button" class="toggle-password">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember-me">
                        <input type="checkbox" name="remember" id="remember">
                        <span>Remember me</span>
                    </label>
                    <a href="forgot-password.php" class="forgot-password">Forgot Password?</a>
                </div>

                <button type="submit" class="auth-button">
                    <i class="fas fa-sign-in-alt"></i>
                    Sign In
                </button>

                <div class="auth-footer">
                    <p>Don't have an account? <a href="register.php">Sign Up</a></p>
                </div>
            </form>
        </div>
    </div>

    <div id="toast" class="toast"></div>

    <script src="js/auth.js"></script>
</body>
</html>
