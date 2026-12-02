
<?php
require_once 'config/config.php';
require_once 'config/database.php';

if (isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "index.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $mobile = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($name === '' || $email === '' || $mobile === '' ||
        $password === '' || $confirm_password === '') {

        $error = "All fields are required.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Enter a valid email address.";

    } elseif (!preg_match('/^[0-9]{10,15}$/', $mobile)) {

        $error = "Enter a valid mobile number.";

    } elseif (strlen($password) < 8) {

        $error = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirm_password) {

        $error = "Passwords do not match.";

    } elseif (!isset($_POST['terms'])) {

        $error = "Please accept the Terms and Conditions.";

    } else {

        $check = $pdo->prepare(
            "SELECT user_id FROM users WHERE email = ?"
        );

        $check->execute([$email]);

        if ($check->fetch()) {

            $error = "Email address is already registered.";

        } else {

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare(
                "INSERT INTO users
                (name, email, mobile, password, role, status)
                VALUES (?, ?, ?, ?, 'citizen', 'active')"
            );

            if ($stmt->execute([
                $name,
                $email,
                $mobile,
                $hashedPassword
            ])) {
                $success = "Registration successful! Please login.";
            } else {
                $error = "Registration failed. Please try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Registration | SmartCity Connect</title>

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/login.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/register.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="login-page register-page">

    <section class="lg-section">

        <div class="sc-container">

            <!-- Breadcrumb -->

            <div class="lg-breadcrumb">

                <a href="<?= BASE_URL ?>index.php">
                    <i class="fa-solid fa-house"></i>
                    Home
                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Registration</span>

            </div>

            <div class="lg-container rg-container">

                <!-- LEFT BRAND PANEL -->

                <div class="lg-brand-panel">

                    <div class="lg-decoration lg-circle-one"></div>

                    <div class="lg-decoration lg-circle-two"></div>

                    <div class="lg-brand-content">

                        <div class="lg-brand">

                            <div class="lg-brand-icon">
                                <i class="fa-solid fa-city"></i>
                            </div>

                            <div>
                                <h3>SmartCity Connect</h3>
                                <small>CITIZEN REPORTING PORTAL</small>
                            </div>

                        </div>

                        <span class="lg-brand-label">

                            <i class="fa-solid fa-leaf"></i>

                            JOIN OUR COMMUNITY

                        </span>

                        <h1>
                            Be the Change
                            <span>Your City Needs.</span>
                        </h1>

                        <p class="lg-brand-description">

                            Become a part of SmartCity Connect
                            and contribute towards a cleaner,
                            safer and smarter community.

                        </p>

                        <div class="lg-feature-list">

                            <div class="lg-feature">

                                <div class="lg-feature-icon">
                                    <i class="fa-solid fa-user-plus"></i>
                                </div>

                                <div>
                                    <h4>Create Your Account</h4>
                                    <p>Join our citizen reporting platform.</p>
                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">
                                    <i class="fa-solid fa-file-circle-plus"></i>
                                </div>

                                <div>
                                    <h4>Report Local Problems</h4>
                                    <p>Submit civic issues in your area.</p>
                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                </div>

                                <div>
                                    <h4>Track Your Complaints</h4>
                                    <p>Monitor complaint status and progress.</p>
                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">
                                    <i class="fa-solid fa-bell"></i>
                                </div>

                                <div>
                                    <h4>Receive Updates</h4>
                                    <p>Stay informed through notifications.</p>
                                </div>

                            </div>

                            <div class="lg-feature">

                                <div class="lg-feature-icon">
                                    <i class="fa-solid fa-hand-holding-heart"></i>
                                </div>

                                <div>
                                    <h4>Make a Difference</h4>
                                    <p>Help improve your local community.</p>
                                </div>

                            </div>

                        </div>

                        <!-- City Illustration -->

                        <div class="lg-city-illustration"
                             aria-hidden="true">

                            <i class="fa-solid fa-tree"></i>
                            <i class="fa-solid fa-building"></i>
                            <i class="fa-solid fa-building-columns"></i>
                            <i class="fa-solid fa-city"></i>
                            <i class="fa-solid fa-building"></i>
                            <i class="fa-solid fa-tree"></i>

                        </div>

                        <div class="lg-brand-footer">

                            <i class="fa-solid fa-hand-holding-heart"></i>

                            Your City. Your Responsibility.

                        </div>

                    </div>

                </div>

                <!-- RIGHT REGISTRATION PANEL -->

                <div class="lg-form-panel rg-form-panel">

                    <div class="lg-form-content rg-form-content">

                        <div class="lg-login-icon">

                            <i class="fa-solid fa-user-plus"></i>

                        </div>

                        <span class="lg-form-label">

                            CITIZEN REGISTRATION

                        </span>

                        <h2>Create Your Account</h2>

                        <p class="lg-form-description">

                            Fill in your details to get started
                            with SmartCity Connect.

                        </p>

                        <!-- Error Message -->

                        <?php if (!empty($error)): ?>

                            <div class="lg-error" role="alert">

                                <i class="fa-solid fa-circle-exclamation"></i>

                                <div>

                                    <strong>Registration Failed</strong>

                                    <p>
                                        <?= htmlspecialchars(
                                            $error,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </p>

                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- Success Message -->

                        <?php if (!empty($success)): ?>

                            <div class="rg-success" role="status">

                                <i class="fa-solid fa-circle-check"></i>

                                <div>

                                    <strong>Registration Successful!</strong>

                                    <p>
                                        <?= htmlspecialchars(
                                            $success,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </p>

                                    <a href="<?= BASE_URL ?>login.php"
                                       class="rg-success-link">

                                        Login Now
                                        <i class="fa-solid fa-arrow-right"></i>

                                    </a>

                                </div>

                            </div>

                        <?php else: ?>

                        <!-- Registration Form -->

                        <form method="POST"
                              action="<?= BASE_URL ?>register.php"
                              id="rgRegisterForm">

                            <!-- Full Name -->

                            <div class="lg-form-group">

                                <label for="rgName">

                                    Full Name <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-regular fa-user lg-input-icon"></i>

                                    <input
                                        type="text"
                                        id="rgName"
                                        name="name"
                                        placeholder="Enter your full name"
                                        value="<?= htmlspecialchars(
                                            $name ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        maxlength="100"
                                        autocomplete="name"
                                        required>

                                </div>

                            </div>

                            <!-- Email Address -->

                            <div class="lg-form-group">

                                <label for="rgEmail">

                                    Email Address <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-regular fa-envelope lg-input-icon"></i>

                                    <input
                                        type="email"
                                        id="rgEmail"
                                        name="email"
                                        placeholder="Enter your email address"
                                        value="<?= htmlspecialchars(
                                            $email ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        maxlength="150"
                                        autocomplete="email"
                                        required>

                                </div>

                            </div>

                            <!-- Mobile Number -->

                            <div class="lg-form-group">

                                <label for="rgMobile">

                                    Mobile Number <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-solid fa-phone lg-input-icon"></i>

                                    <input
                                        type="tel"
                                        id="rgMobile"
                                        name="mobile"
                                        placeholder="Enter your mobile number"
                                        value="<?= htmlspecialchars(
                                            $mobile ?? '',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        pattern="[0-9]{10,15}"
                                        minlength="10"
                                        maxlength="15"
                                        inputmode="numeric"
                                        autocomplete="tel"
                                        title="Enter 10 to 15 digits"
                                        required>

                                </div>

                                <small class="rg-field-help">

                                    Enter a valid 10–15 digit mobile number.

                                </small>

                            </div>

                            <!-- Password -->

                            <div class="lg-form-group">

                                <label for="rgPassword">

                                    Password <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-solid fa-lock lg-input-icon"></i>

                                    <input
                                        type="password"
                                        id="rgPassword"
                                        name="password"
                                        placeholder="Create a password"
                                        minlength="8"
                                        autocomplete="new-password"
                                        required>

                                    <button
                                        type="button"
                                        class="lg-password-toggle"
                                        data-rg-password="rgPassword"
                                        aria-controls="rgPassword"
                                        aria-label="Show password"
                                        aria-pressed="false">

                                        <i class="fa-regular fa-eye"></i>

                                    </button>

                                </div>

                                <!-- Password Strength -->

                                <div class="rg-strength">

                                    <div class="rg-strength-header">

                                        <span>Password Strength</span>

                                        <strong id="rgStrengthText">
                                            Not entered
                                        </strong>

                                    </div>

                                    <div class="rg-strength-bars"
                                         aria-hidden="true">

                                        <span></span>
                                        <span></span>
                                        <span></span>
                                        <span></span>

                                    </div>

                                </div>

                                <!-- Password Requirements -->

                                <div class="rg-password-rules">

                                    <div id="rgRuleLength">

                                        <i class="fa-regular fa-circle"></i>

                                        At least 8 characters

                                    </div>

                                    <div id="rgRuleUpper">

                                        <i class="fa-regular fa-circle"></i>

                                        Uppercase letter

                                    </div>

                                    <div id="rgRuleNumber">

                                        <i class="fa-regular fa-circle"></i>

                                        At least one number

                                    </div>

                                    <div id="rgRuleSpecial">

                                        <i class="fa-regular fa-circle"></i>

                                        Special character

                                    </div>

                                </div>

                                <small class="rg-field-help">

                                    Uppercase letters, numbers and special
                                    characters are recommended for a
                                    stronger password.

                                </small>

                            </div>

                            <!-- Confirm Password -->

                            <div class="lg-form-group">

                                <label for="rgConfirmPassword">

                                    Confirm Password <span>*</span>

                                </label>

                                <div class="lg-input-wrapper">

                                    <i class="fa-solid fa-lock lg-input-icon"></i>

                                    <input
                                        type="password"
                                        id="rgConfirmPassword"
                                        name="confirm_password"
                                        placeholder="Confirm your password"
                                        autocomplete="new-password"
                                        required>

                                    <button
                                        type="button"
                                        class="lg-password-toggle"
                                        data-rg-password="rgConfirmPassword"
                                        aria-controls="rgConfirmPassword"
                                        aria-label="Show password"
                                        aria-pressed="false">

                                        <i class="fa-regular fa-eye"></i>

                                    </button>

                                </div>

                                <div class="rg-password-match"
                                     id="rgPasswordMatch"
                                     aria-live="polite"
                                     hidden>

                                    <i class="fa-solid fa-circle-check"></i>

                                    <span></span>

                                </div>

                            </div>

                            <!-- Terms and Conditions -->

                            <div class="rg-terms">

                                <input
                                    type="checkbox"
                                    id="rgTerms"
                                    name="terms"
                                    value="1"
                                    <?= isset($_POST['terms'])
                                        ? 'checked'
                                        : '' ?>
                                    required>

                                <label for="rgTerms">

                                    I agree to the Terms and Conditions.

                                </label>

                            </div>

                            <!-- Terms Details -->

                            <details class="rg-terms-details">

                                <summary>
                                    Read platform usage guidelines
                                </summary>

                                <ul>

                                    <li>
                                        Provide accurate account information.
                                    </li>

                                    <li>
                                        Submit genuine civic complaints only.
                                    </li>

                                    <li>
                                        Avoid abusive or misleading content.
                                    </li>

                                    <li>
                                        Keep your account password private.
                                    </li>

                                    <li>
                                        Use the platform responsibly.
                                    </li>

                                </ul>

                            </details>

                            <!-- Citizen Role Information -->

                            <div class="rg-role-note">

                                <div class="rg-role-icon">

                                    <i class="fa-solid fa-user-shield"></i>

                                </div>

                                <div>

                                    <strong>Registering as Citizen</strong>

                                    <p>

                                        Officer and administrator accounts
                                        are not available through public
                                        registration.

                                    </p>

                                </div>

                            </div>

                            <!-- Submit Button -->

                            <button
                                type="submit"
                                class="lg-submit-btn"
                                id="rgSubmitButton">

                                <i class="fa-solid fa-user-plus"></i>

                                <span>Create Account</span>

                                <i class="fa-solid fa-arrow-right lg-submit-arrow"></i>

                            </button>

                        </form>

                        <?php endif; ?>

                        <!-- Login Link -->

                        <div class="lg-register-link">

                            Already have an account?

                            <a href="<?= BASE_URL ?>login.php">

                                Sign In

                            </a>

                        </div>

                        <div class="lg-divider">

                            <span></span>

                            <small>SMARTCITY CONNECT</small>

                            <span></span>

                        </div>

                        <div class="lg-help">

                            <i class="fa-solid fa-headset"></i>

                            Need assistance?

                            <a href="<?= BASE_URL ?>contact.php">

                                Contact Support

                            </a>

                        </div>

                    </div>

                </div>

            </div>

            <div class="lg-bottom-note">

                <i class="fa-solid fa-shield-halved"></i>

                SmartCity Connect — Citizen Problem Reporting System

            </div>

        </div>

    </section>

</main>

<?php include __DIR__ . '/config/footer.php'; ?>

<!-- Common JavaScript -->

<script src="<?= BASE_URL ?>assets/js/public-navbar.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-footer.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-layout.js"></script>

<!-- Registration JavaScript -->

<script src="<?= BASE_URL ?>assets/js/register.js"></script>

</body>

</html>
