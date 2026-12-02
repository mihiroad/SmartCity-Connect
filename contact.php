
<?php

require_once __DIR__ . '/config/config.php';

// ========================================
// HELPER FUNCTIONS
// ========================================

function contactE($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function contactInput($key)
{
    $value = $_POST[$key] ?? '';

    return is_string($value)
        ? trim($value)
        : '';
}

// ========================================
// CSRF TOKEN
// ========================================

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token'])
) {
    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
}

// ========================================
// ROLE BASED NAVIGATION
// ========================================

$contactRole = $_SESSION['role'] ?? '';

$contactDashboards = [
    'citizen' => 'citizen/dashboard.php',
    'officer' => 'officer/dashboard.php',
    'admin'   => 'admin/dashboard.php'
];

$contactLoggedIn =
    !empty($_SESSION['user_id']) &&
    isset($contactDashboards[$contactRole]);

$contactIsCitizen =
    $contactLoggedIn &&
    $contactRole === 'citizen';

$contactReportUrl = $contactIsCitizen
    ? BASE_URL . 'citizen/report-complaint.php'
    : BASE_URL . 'login.php';

$contactTrackUrl = $contactIsCitizen
    ? BASE_URL . 'citizen/track-complaint.php'
    : BASE_URL . 'login.php';

// ========================================
// INITIAL VALUES
// ========================================

$success = $_SESSION['contact_success'] ?? '';

unset($_SESSION['contact_success']);

$error = '';

$name = $contactLoggedIn
    ? (string) ($_SESSION['name'] ?? '')
    : '';

$email = $contactLoggedIn
    ? (string) ($_SESSION['email'] ?? '')
    : '';

$subject = '';
$message = '';

// ========================================
// CONTACT FORM SUBMISSION
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = contactInput('name');
    $email = contactInput('email');
    $subject = contactInput('subject');
    $message = contactInput('message');

    $csrfToken = contactInput('csrf_token');

    // CSRF Validation

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $csrfToken
        )
    ) {

        $error =
            'Invalid form request. Please refresh the page.';

    }

    // Spam Protection

    elseif (!empty($_POST['website'])) {

        $error =
            'Unable to process your request.';

    }

    // Required Fields

    elseif (
        $name === '' ||
        $email === '' ||
        $subject === '' ||
        $message === ''
    ) {

        $error =
            'Please fill in all required fields.';

    }

    // Length Validation

    elseif (
        mb_strlen($name) > 100 ||
        mb_strlen($email) > 150 ||
        mb_strlen($subject) > 200 ||
        mb_strlen($message) > 5000
    ) {

        $error =
            'One or more fields exceed the allowed length.';

    }

    // Email Validation

    elseif (
        !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
    ) {

        $error =
            'Please enter a valid email address.';

    }

    // Save Message

    else {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO contact_messages
                (
                    name,
                    email,
                    subject,
                    message
                )
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $name,
                $email,
                $subject,
                $message
            ]);

            $_SESSION['contact_success'] =
                'Thank you! Your message has been submitted successfully.';

            $_SESSION['csrf_token'] =
                bin2hex(random_bytes(32));

            // Prevent Duplicate Form Submission
            // When Refreshing the Page

            header(
                'Location: ' .
                BASE_URL .
                'contact.php#contact-form'
            );

            exit;

        } catch (PDOException $e) {

            error_log(
                'Contact form error: ' .
                $e->getMessage()
            );

            $error =
                'Something went wrong. Please try again later.';

        }

    }

}

// ========================================
// SUPPORT INFORMATION
// ========================================

$contactSupport = [

    [
        'icon' => 'fa-headset',
        'title' => 'General Support',
        'description' =>
            'Get assistance with platform features, account access and general enquiries.'
    ],

    [
        'icon' => 'fa-clipboard-list',
        'title' => 'Complaint Assistance',
        'description' =>
            'Need help reporting or tracking a civic complaint? Send us your questions.'
    ],

    [
        'icon' => 'fa-comments',
        'title' => 'Feedback & Suggestions',
        'description' =>
            'Share your ideas and suggestions to help improve SmartCity Connect.'
    ],

    [
        'icon' => 'fa-clock',
        'title' => 'Online Availability',
        'description' =>
            'Submit your message anytime through our online contact form.'
    ]

];

// ========================================
// FREQUENTLY ASKED QUESTIONS
// ========================================

$contactFaqs = [

    [
        'question' =>
            'How can I report a civic problem?',
        'answer' =>
            'Log in to your citizen account and open the Report Problem page. Enter the required complaint details and submit your report.'
    ],

    [
        'question' =>
            'How can I track my complaint?',
        'answer' =>
            'Open the Track Complaint section in your citizen dashboard and enter your unique complaint tracking ID.'
    ],

    [
        'question' =>
            'Do I need an account to send a message?',
        'answer' =>
            'No. Both registered users and visitors can submit general enquiries through the contact form.'
    ],

    [
        'question' =>
            'Can I suggest a new platform feature?',
        'answer' =>
            'Yes. Enter your suggestion in the contact form and submit it for administrator review.'
    ],

    [
        'question' =>
            'Can I report a complaint using this contact form?',
        'answer' =>
            'The contact form is intended for general enquiries and feedback. Please use the dedicated Report Problem page for civic complaints.'
    ],

    [
        'question' =>
            'Is this an emergency response service?',
        'answer' =>
            'No. For an immediate threat to life or public safety, contact the appropriate emergency services directly.'
    ]

];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="Contact SmartCity Connect for platform assistance, general enquiries, feedback and suggestions.">

    <title>Contact Us | SmartCity Connect</title>

    <!-- Common CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-layout.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-navbar.css">

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/public-footer.css">

    <!-- Contact CSS -->

    <link rel="stylesheet"
          href="<?= BASE_URL ?>assets/css/contact.css">

    <!-- Font Awesome -->

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

</head>

<body class="sc-public">

<?php include __DIR__ . '/config/navbar.php'; ?>

<main class="contact-page">

    <!-- ========================================
         HERO SECTION
    ========================================= -->

    <section class="cu-hero">

        <div class="cu-decoration cu-circle-one"></div>

        <div class="cu-decoration cu-circle-two"></div>

        <div class="sc-container cu-hero-content">

            <div class="cu-breadcrumb">

                <a href="<?= BASE_URL ?>index.php">

                    <i class="fa-solid fa-house"></i>

                    Home

                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>Contact Us</span>

            </div>

            <span class="cu-hero-label">

                <i class="fa-regular fa-envelope"></i>

                WE ARE HERE TO HELP

            </span>

            <h1>

                Let's Get in <span>Touch.</span>

            </h1>

            <p>

                Have a question, suggestion or feedback?
                Connect with SmartCity Connect and help
                us build a better experience for everyone.

            </p>

        </div>

    </section>

    <!-- ========================================
         CONTACT SECTION
    ========================================= -->

    <section class="sc-section cu-contact-section"
             id="contact-form">

        <div class="sc-container">

            <div class="cu-contact-grid">

                <!-- ========================================
                     LEFT SIDE - CONTACT INFORMATION
                ========================================= -->

                <aside class="cu-information">

                    <span class="sc-section-label">

                        <i class="fa-solid fa-headset"></i>

                        GET IN TOUCH

                    </span>

                    <h2>

                        How Can We <span>Help?</span>

                    </h2>

                    <p class="cu-info-description">

                        Your questions, feedback and suggestions
                        help us improve our platform and create
                        a better experience for our community.

                    </p>

                    <div class="cu-support-list">

                        <?php foreach ($contactSupport as $support): ?>

                            <article class="cu-support-item">

                                <div class="cu-support-icon">

                                    <i class="fa-solid <?= contactE($support['icon']) ?>"></i>

                                </div>

                                <div>

                                    <h3>

                                        <?= contactE($support['title']) ?>

                                    </h3>

                                    <p>

                                        <?= contactE($support['description']) ?>

                                    </p>

                                </div>

                            </article>

                        <?php endforeach; ?>

                    </div>

                    <!-- Report Problem Card -->

                    <div class="cu-report-card">

                        <div class="cu-report-icon">

                            <i class="fa-solid fa-file-circle-plus"></i>

                        </div>

                        <h3>

                            Want to Report a Problem?

                        </h3>

                        <p>

                            Use our dedicated complaint reporting
                            portal to report civic issues in
                            your community.

                        </p>

                        <?php if (!$contactLoggedIn || $contactIsCitizen): ?>

                            <a href="<?= contactE($contactReportUrl) ?>"
                               class="cu-report-btn">

                                Report a Problem

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        <?php else: ?>

                            <a href="<?= BASE_URL . $contactDashboards[$contactRole] ?>"
                               class="cu-report-btn">

                                Go to Dashboard

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        <?php endif; ?>

                    </div>

                </aside>

                <!-- ========================================
                     RIGHT SIDE - CONTACT FORM
                ========================================= -->

                <div class="cu-form-card">

                    <div class="cu-form-header">

                        <div class="cu-form-icon">

                            <i class="fa-regular fa-paper-plane"></i>

                        </div>

                        <div>

                            <h2>Send Us a Message</h2>

                            <p>

                                Fill in the form below to
                                submit your enquiry.

                            </p>

                        </div>

                    </div>

                    <!-- Success Message -->

                    <?php if ($success !== ''): ?>

                        <div class="cu-alert cu-alert-success"
                             role="status">

                            <i class="fa-solid fa-circle-check"></i>

                            <div>

                                <strong>Message Submitted!</strong>

                                <p><?= contactE($success) ?></p>

                            </div>

                        </div>

                    <?php endif; ?>

                    <!-- Error Message -->

                    <?php if ($error !== ''): ?>

                        <div class="cu-alert cu-alert-error"
                             role="alert">

                            <i class="fa-solid fa-circle-exclamation"></i>

                            <div>

                                <strong>Submission Failed</strong>

                                <p><?= contactE($error) ?></p>

                            </div>

                        </div>

                    <?php endif; ?>

                    <?php if ($contactLoggedIn): ?>

                        <div class="cu-account-note">

                            <i class="fa-solid fa-circle-info"></i>

                            Your available account details
                            have been filled automatically.

                        </div>

                    <?php endif; ?>

                    <form method="POST"
                          action="<?= BASE_URL ?>contact.php#contact-form"
                          id="cuContactForm">

                        <!-- CSRF Token -->

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= contactE($_SESSION['csrf_token']) ?>">

                        <!-- Spam Protection -->

                        <div class="cu-honeypot"
                             aria-hidden="true">

                            <label for="cuWebsite">

                                Leave this field empty

                            </label>

                            <input
                                type="text"
                                id="cuWebsite"
                                name="website"
                                tabindex="-1"
                                autocomplete="off">

                        </div>

                        <div class="cu-form-row">

                            <!-- Full Name -->

                            <div class="cu-form-group">

                                <label for="cuName">

                                    Full Name

                                    <span>*</span>

                                </label>

                                <div class="cu-input-wrapper">

                                    <i class="fa-regular fa-user"></i>

                                    <input
                                        type="text"
                                        id="cuName"
                                        name="name"
                                        placeholder="Enter your name"
                                        value="<?= contactE($name) ?>"
                                        maxlength="100"
                                        autocomplete="name"
                                        required>

                                </div>

                            </div>

                            <!-- Email Address -->

                            <div class="cu-form-group">

                                <label for="cuEmail">

                                    Email Address

                                    <span>*</span>

                                </label>

                                <div class="cu-input-wrapper">

                                    <i class="fa-regular fa-envelope"></i>

                                    <input
                                        type="email"
                                        id="cuEmail"
                                        name="email"
                                        placeholder="Enter your email"
                                        value="<?= contactE($email) ?>"
                                        maxlength="150"
                                        autocomplete="email"
                                        required>

                                </div>

                            </div>

                        </div>

                        <!-- Subject -->

                        <div class="cu-form-group">

                            <label for="cuSubject">

                                Subject

                                <span>*</span>

                            </label>

                            <div class="cu-input-wrapper">

                                <i class="fa-solid fa-heading"></i>

                                <input
                                    type="text"
                                    id="cuSubject"
                                    name="subject"
                                    placeholder="What is your message about?"
                                    value="<?= contactE($subject) ?>"
                                    maxlength="200"
                                    required>

                            </div>

                        </div>

                        <!-- Message -->

                        <div class="cu-form-group">

                            <label for="cuMessage">

                                Your Message

                                <span>*</span>

                            </label>

                            <textarea
                                id="cuMessage"
                                name="message"
                                rows="8"
                                maxlength="5000"
                                placeholder="Write your message here..."
                                required><?= contactE($message) ?></textarea>

                            <div class="cu-field-bottom">

                                <span>

                                    Please provide clear details.

                                </span>

                                <span id="cuMessageCount">

                                    0 / 5000

                                </span>

                            </div>

                        </div>

                        <!-- Information -->

                        <div class="cu-form-note">

                            <i class="fa-solid fa-shield-halved"></i>

                            <p>

                                Your contact information and message
                                will be available to the administrator
                                for reviewing your enquiry.

                            </p>

                        </div>

                        <!-- Submit Button -->

                        <button
                            type="submit"
                            class="cu-submit-btn"
                            id="cuSubmitButton">

                            <i class="fa-solid fa-paper-plane"></i>

                            <span>Send Message</span>

                            <i class="fa-solid fa-arrow-right cu-submit-arrow"></i>

                        </button>

                        <p class="cu-required-note">

                            Fields marked with * are required.

                        </p>

                    </form>

                </div>

            </div>

        </div>

    </section>

    <!-- ========================================
         QUICK HELP SECTION
    ========================================= -->

    <section class="sc-section cu-quick-section">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-circle-question"></i>

                    QUICK ASSISTANCE

                </span>

                <h2>

                    Find What You <span>Need.</span>

                </h2>

                <p>

                    Explore useful resources and get
                    started with SmartCity Connect.

                </p>

            </div>

            <div class="cu-quick-grid">

                <!-- Services -->

                <article class="cu-quick-card"
                         data-sc-reveal>

                    <div class="cu-quick-icon">

                        <i class="fa-solid fa-layer-group"></i>

                    </div>

                    <h3>Explore Services</h3>

                    <p>

                        Discover available civic complaint
                        categories and reporting guidelines.

                    </p>

                    <a href="<?= BASE_URL ?>services.php">

                        View Services

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </article>

                <!-- How It Works -->

                <article class="cu-quick-card"
                         data-sc-reveal>

                    <div class="cu-quick-icon">

                        <i class="fa-solid fa-route"></i>

                    </div>

                    <h3>How It Works</h3>

                    <p>

                        Understand the complete process
                        from reporting to resolution.

                    </p>

                    <a href="<?= BASE_URL ?>how-it-works.php">

                        Learn More

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </article>

                <!-- Track Complaint -->

                <article class="cu-quick-card"
                         data-sc-reveal>

                    <div class="cu-quick-icon">

                        <i class="fa-solid fa-magnifying-glass"></i>

                    </div>

                    <h3>Track Complaint</h3>

                    <p>

                        Check your complaint progress
                        using your unique tracking ID.

                    </p>

                    <?php if (!$contactLoggedIn || $contactIsCitizen): ?>

                        <a href="<?= contactE($contactTrackUrl) ?>">

                            Track Now

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    <?php else: ?>

                        <a href="<?= BASE_URL . $contactDashboards[$contactRole] ?>">

                            Open Dashboard

                            <i class="fa-solid fa-arrow-right"></i>

                        </a>

                    <?php endif; ?>

                </article>

            </div>

        </div>

    </section>

    <!-- ========================================
         FAQ SECTION
    ========================================= -->

    <section class="sc-section cu-faq-section">

        <div class="sc-container">

            <div class="sc-section-heading">

                <span class="sc-section-label">

                    <i class="fa-solid fa-comments"></i>

                    COMMON QUESTIONS

                </span>

                <h2>

                    Frequently Asked <span>Questions.</span>

                </h2>

                <p>

                    Find answers to common questions
                    before sending your enquiry.

                </p>

            </div>

            <div class="cu-faq-list">

                <?php foreach ($contactFaqs as $faq): ?>

                    <details class="cu-faq-item">

                        <summary>

                            <span>

                                <?= contactE($faq['question']) ?>

                            </span>

                            <i class="fa-solid fa-plus cu-faq-icon"></i>

                        </summary>

                        <div class="cu-faq-answer">

                            <p>

                                <?= contactE($faq['answer']) ?>

                            </p>

                        </div>

                    </details>

                <?php endforeach; ?>

            </div>

        </div>

    </section>

</main>

<!-- Common Footer -->

<?php include __DIR__ . '/config/footer.php'; ?>

<!-- Common JavaScript -->

<script src="<?= BASE_URL ?>assets/js/public-navbar.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-footer.js"></script>

<script src="<?= BASE_URL ?>assets/js/public-layout.js"></script>

<!-- Contact JavaScript -->

<script src="<?= BASE_URL ?>assets/js/contact.js"></script>

</body>

</html>
