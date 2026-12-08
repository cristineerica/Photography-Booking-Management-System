<?php
session_start();

require_once __DIR__ . "/../config/db.php";

date_default_timezone_set("Asia/Manila");

/* =========================================
   PROTECT CLIENT PAGE
========================================= */

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "client") {

    if (($_SESSION["role"] ?? "") === "admin") {
        header("Location: ../admin/dashboard.php");
    } else {
        header("Location: ../login.php");
    }

    exit;
}

$clientId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =========================================
   RETRIEVE CLIENT ACCOUNT
========================================= */

$stmt = $conn->prepare(
    "SELECT
        id,
        first_name,
        middle_name,
        last_name,
        email,
        phone,
        password,
        role,
        account_status,
        created_at
     FROM users
     WHERE id = ?
     AND role = 'client'
     LIMIT 1"
);

$stmt->bind_param("i", $clientId);
$stmt->execute();

$user = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$user || $user["account_status"] !== "active") {

    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

/* =========================================
   CSRF PROTECTION
========================================= */

if (empty($_SESSION["profile_csrf"])) {

    $_SESSION["profile_csrf"] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION["profile_csrf"];

/* =========================================
   SUCCESS AND ERROR MESSAGES
========================================= */

$success = $_SESSION["profile_success"] ?? "";

unset($_SESSION["profile_success"]);

$profileErrors = [];
$passwordErrors = [];

$formData = [
    "first_name" => $user["first_name"],
    "middle_name" => $user["middle_name"] ?? "",
    "last_name" => $user["last_name"],
    "email" => $user["email"],
    "phone" => $user["phone"] ?? ""
];

/* =========================================
   HANDLE FORM SUBMISSIONS
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {

        $profileErrors[] =
            "Invalid request. Please refresh the page.";

    }

    /* =====================================
       UPDATE PERSONAL INFORMATION
    ===================================== */

    elseif ($action === "update_profile") {

        $firstName = trim(
            (string) ($_POST["first_name"] ?? "")
        );

        $middleName = trim(
            (string) ($_POST["middle_name"] ?? "")
        );

        $lastName = trim(
            (string) ($_POST["last_name"] ?? "")
        );

        $email = trim(
            (string) ($_POST["email"] ?? "")
        );

        $phone = trim(
            (string) ($_POST["phone"] ?? "")
        );

        // PRESERVE SUBMITTED VALUES

        $formData = [
            "first_name" => $firstName,
            "middle_name" => $middleName,
            "last_name" => $lastName,
            "email" => $email,
            "phone" => $phone
        ];

        /* =================================
           VALIDATE PERSONAL INFORMATION
        ================================= */

        if ($firstName === "") {

            $profileErrors[] =
                "First name is required.";

        }

        if ($lastName === "") {

            $profileErrors[] =
                "Last name is required.";

        }

        if (
            mb_strlen($firstName) > 100 ||
            mb_strlen($middleName) > 100 ||
            mb_strlen($lastName) > 100
        ) {

            $profileErrors[] =
                "Names must not exceed 100 characters.";

        }

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            mb_strlen($email) > 150
        ) {

            $profileErrors[] =
                "Please enter a valid email address.";

        }

        if (
            $phone !== "" &&
            !preg_match('/^[0-9+() -]{7,30}$/', $phone)
        ) {

            $profileErrors[] =
                "Please enter a valid phone number.";

        }

        /* =================================
           CHECK DUPLICATE EMAIL
        ================================= */

        if (empty($profileErrors)) {

            try {

                $checkStmt = $conn->prepare(
                    "SELECT id
                     FROM users
                     WHERE email = ?
                     AND id != ?
                     LIMIT 1"
                );

                $checkStmt->bind_param(
                    "si",
                    $email,
                    $clientId
                );

                $checkStmt->execute();

                $emailExists =
                    $checkStmt->get_result()->num_rows > 0;

                $checkStmt->close();

                if ($emailExists) {

                    $profileErrors[] =
                        "This email address is already in use.";

                }

                /* =========================
                   UPDATE CLIENT ACCOUNT
                ========================= */

                if (empty($profileErrors)) {

                    $middleNameValue =
                        $middleName !== ""
                            ? $middleName
                            : null;

                    $phoneValue =
                        $phone !== ""
                            ? $phone
                            : null;

                    $updateStmt = $conn->prepare(
                        "UPDATE users
                         SET
                            first_name = ?,
                            middle_name = ?,
                            last_name = ?,
                            email = ?,
                            phone = ?
                         WHERE id = ?
                         AND role = 'client'
                         AND account_status = 'active'"
                    );

                    $updateStmt->bind_param(
                        "sssssi",
                        $firstName,
                        $middleNameValue,
                        $lastName,
                        $email,
                        $phoneValue,
                        $clientId
                    );

                    $updateStmt->execute();

                    $updateStmt->close();

                    // UPDATE SESSION INFORMATION

                    $_SESSION["first_name"] = $firstName;

                    $_SESSION["middle_name"] =
                        $middleNameValue;

                    $_SESSION["last_name"] = $lastName;

                    $_SESSION["email"] = $email;

                    $_SESSION["phone"] = $phoneValue;

                    $_SESSION["profile_success"] =
                        "Your personal information has been "
                        . "updated successfully.";

                    header("Location: profile.php");
                    exit;

                }

            } catch (mysqli_sql_exception $exception) {

                error_log(
                    "Profile Update Error: " .
                    $exception->getMessage()
                );

                if ((int) $exception->getCode() === 1062) {

                    $profileErrors[] =
                        "This email address is already in use.";

                } else {

                    $profileErrors[] =
                        "Unable to update your profile. "
                        . "Please try again later.";

                }

            }

        }

    }

    /* =====================================
       CHANGE ACCOUNT PASSWORD
    ===================================== */

    elseif ($action === "change_password") {

        $currentPassword = (string) (
            $_POST["current_password"] ?? ""
        );

        $newPassword = (string) (
            $_POST["new_password"] ?? ""
        );

        $confirmPassword = (string) (
            $_POST["confirm_password"] ?? ""
        );

        /* =================================
           PASSWORD VALIDATION
        ================================= */

        if ($currentPassword === "") {

            $passwordErrors[] =
                "Current password is required.";

        } elseif (!password_verify(
            $currentPassword,
            $user["password"]
        )) {

            $passwordErrors[] =
                "Your current password is incorrect.";

        }

        if (strlen($newPassword) < 8) {

            $passwordErrors[] =
                "New password must contain "
                . "at least 8 characters.";

        }

        if (
            strlen($newPassword) > 72 ||
            strpos($newPassword, "\0") !== false
        ) {

            $passwordErrors[] =
                "Please use a valid password "
                . "not exceeding 72 bytes.";

        }

        if ($newPassword !== $confirmPassword) {

            $passwordErrors[] =
                "New password and confirmation do not match.";

        }

        if (
            $newPassword !== "" &&
            password_verify(
                $newPassword,
                $user["password"]
            )
        ) {

            $passwordErrors[] =
                "Your new password must be different "
                . "from your current password.";

        }

        /* =================================
           SAVE NEW PASSWORD
        ================================= */

        if (empty($passwordErrors)) {

            try {

                $hashedPassword = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $oldHash = $user["password"];

                $passwordStmt = $conn->prepare(
                    "UPDATE users
                     SET password = ?
                     WHERE id = ?
                     AND role = 'client'
                     AND account_status = 'active'
                     AND password = ?"
                );

                $passwordStmt->bind_param(
                    "sis",
                    $hashedPassword,
                    $clientId,
                    $oldHash
                );

                $passwordStmt->execute();

                $passwordUpdated =
                    $passwordStmt->affected_rows === 1;

                $passwordStmt->close();

                if ($passwordUpdated) {

                    session_regenerate_id(true);

                    $_SESSION["profile_csrf"] =
                        bin2hex(random_bytes(32));

                    $_SESSION["profile_success"] =
                        "Your password has been "
                        . "changed successfully.";

                    header("Location: profile.php");
                    exit;

                }

                $passwordErrors[] =
                    "Your account information has changed. "
                    . "Please refresh and try again.";

            } catch (mysqli_sql_exception $exception) {

                error_log(
                    "Password Update Error: " .
                    $exception->getMessage()
                );

                $passwordErrors[] =
                    "Unable to change your password. "
                    . "Please try again later.";

            }

        }

    } else {

        $profileErrors[] = "Invalid form action.";

    }

}

/* =========================================
   CLIENT DISPLAY INFORMATION
========================================= */

$clientName = $user["first_name"];

$fullName = trim(
    $user["first_name"] . " " .
    $user["last_name"]
);

$initial = mb_strtoupper(
    mb_substr($clientName, 0, 1)
);

$createdTimestamp = strtotime($user["created_at"]);

$memberSince = $createdTimestamp !== false
    ? date("F d, Y", $createdTimestamp)
    : "Not available";

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>My Profile | PBMS Client</title>

    <!-- DM SANS FONT -->

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <!-- LUCIDE ICONS -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css"
    >

    <!-- SHARED CLIENT DESIGN -->

    <link
        rel="stylesheet"
        href="../assets/css/client-dashboard.css?v=2"
    >

    <!-- PROFILE DESIGN -->

    <link
        rel="stylesheet"
        href="../assets/css/client-profile.css?v=1"
    >

</head>

<body class="cd-body">

<div class="cd-layout">

    <!-- SHARED SIDEBAR -->

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->

    <main class="cd-main cd-inner-page cpr-main">

        <!-- MOBILE HEADER -->

        <div class="cd-mobile-header">

            <button
                type="button"
                id="sidebarToggle"
                class="cd-menu-toggle"
                aria-label="Toggle sidebar"
                aria-controls="clientSidebar"
                aria-expanded="false"
            >

                <i class="icon icon-menu"></i>

            </button>

            <strong>My Profile</strong>

            <a
                href="notifications.php"
                class="cd-mobile-notification"
                aria-label="Notifications"
            >

                <i class="icon icon-bell"></i>

            </a>

        </div>

        <!-- WELCOME BANNER -->

        <section class="cd-welcome">

            <div class="cd-welcome-content">

                <span class="cd-welcome-label">

                    YOUR PHOTOGRAPHY WORKSPACE

                </span>

                <h1>My Profile</h1>

                <p>

                    Manage your personal information
                    and account security.

                </p>

            </div>

            <div class="cd-welcome-account">

                <div class="cd-account-info">

                    <div class="cd-avatar">

                        <?= e($initial) ?>

                    </div>

                    <div>

                        <strong><?= e($fullName) ?></strong>

                        <small>Client Account</small>

                    </div>

                </div>

                <div class="cd-date">

                    <i class="icon icon-calendar-days"></i>

                    <?= date("D, M d, Y") ?>

                </div>

            </div>

        </section>

        <!-- SUCCESS MESSAGE -->

        <?php if ($success !== ""): ?>

            <div class="cpr-alert cpr-success" role="status">

                <i class="icon icon-circle-check"></i>

                <span><?= e($success) ?></span>

            </div>

        <?php endif; ?>

        <!-- ACCOUNT OVERVIEW -->

        <section class="cd-panel cpr-account-panel">

            <div class="cpr-account-overview">

                <div class="cpr-profile-avatar">

                    <?= e($initial) ?>

                </div>

                <div class="cpr-account-name">

                    <h2><?= e($fullName) ?></h2>

                    <p><?= e($user["email"]) ?></p>

                    <span class="cpr-active-badge">

                        <i class="icon icon-circle-check"></i>

                        Active Account

                    </span>

                </div>

            </div>

            <div class="cpr-account-details">

                <div class="cpr-account-detail">

                    <div class="cpr-detail-icon">

                        <i class="icon icon-user-round"></i>

                    </div>

                    <div>

                        <span>Account Role</span>

                        <strong>Client</strong>

                    </div>

                </div>

                <div class="cpr-account-detail">

                    <div class="cpr-detail-icon">

                        <i class="icon icon-calendar-days"></i>

                    </div>

                    <div>

                        <span>Member Since</span>

                        <strong><?= e($memberSince) ?></strong>

                    </div>

                </div>

            </div>

        </section>

        <!-- PROFILE FORM GRID -->

        <div class="cpr-grid">

            <!-- PERSONAL INFORMATION -->

            <section class="cd-panel cpr-personal-panel">

                <div class="cd-panel-heading">

                    <div>

                        <h2>Personal Information</h2>

                        <p>

                            Update your personal and contact details.

                        </p>

                    </div>

                    <div class="cd-panel-icon">

                        <i class="icon icon-user-round"></i>

                    </div>

                </div>

                <!-- PROFILE ERRORS -->

                <?php if (!empty($profileErrors)): ?>

                    <div
                        class="cpr-alert cpr-error"
                        role="alert"
                    >

                        <i class="icon icon-circle-alert"></i>

                        <div>

                            <?php foreach ($profileErrors as $error): ?>

                                <p><?= e($error) ?></p>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php endif; ?>

                <form
                    method="POST"
                    action="profile.php"
                    id="profileForm"
                    class="cpr-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="update_profile"
                    >

                    <!-- FIRST AND MIDDLE NAME -->

                    <div class="cpr-form-row">

                        <div class="cpr-form-group">

                            <label for="firstName">

                                First Name

                                <span class="cpr-required">*</span>

                            </label>

                            <input
                                type="text"
                                name="first_name"
                                id="firstName"
                                value="<?= e($formData["first_name"]) ?>"
                                placeholder="Enter first name"
                                maxlength="100"
                                autocomplete="given-name"
                                required
                            >

                        </div>

                        <div class="cpr-form-group">

                            <label for="middleName">

                                Middle Name

                                <span class="cpr-optional">

                                    (Optional)

                                </span>

                            </label>

                            <input
                                type="text"
                                name="middle_name"
                                id="middleName"
                                value="<?= e($formData["middle_name"]) ?>"
                                placeholder="Enter middle name"
                                maxlength="100"
                                autocomplete="additional-name"
                            >

                        </div>

                    </div>

                    <!-- LAST NAME AND PHONE -->

                    <div class="cpr-form-row">

                        <div class="cpr-form-group">

                            <label for="lastName">

                                Last Name

                                <span class="cpr-required">*</span>

                            </label>

                            <input
                                type="text"
                                name="last_name"
                                id="lastName"
                                value="<?= e($formData["last_name"]) ?>"
                                placeholder="Enter last name"
                                maxlength="100"
                                autocomplete="family-name"
                                required
                            >

                        </div>

                        <div class="cpr-form-group">

                            <label for="phone">

                                Phone Number

                                <span class="cpr-optional">

                                    (Optional)

                                </span>

                            </label>

                            <input
                                type="tel"
                                name="phone"
                                id="phone"
                                value="<?= e($formData["phone"]) ?>"
                                placeholder="09XXXXXXXXX"
                                maxlength="30"
                                autocomplete="tel"
                            >

                        </div>

                    </div>

                    <!-- EMAIL ADDRESS -->

                    <div class="cpr-form-group">

                        <label for="email">

                            Email Address

                            <span class="cpr-required">*</span>

                        </label>

                        <div class="cpr-input-icon-wrapper">

                            <i class="icon icon-mail"></i>

                            <input
                                type="email"
                                name="email"
                                id="email"
                                value="<?= e($formData["email"]) ?>"
                                placeholder="Enter email address"
                                maxlength="150"
                                autocomplete="email"
                                required
                            >

                        </div>

                        <small>

                            This email address is used
                            to log in to your account.

                        </small>

                    </div>

                    <!-- FORM ACTIONS -->

                    <div class="cpr-form-actions">

                        <a
                            href="profile.php"
                            class="cd-secondary-btn"
                        >

                            Cancel

                        </a>

                        <button
                            type="submit"
                            class="cpr-primary-btn"
                            id="saveProfileButton"
                        >

                            <i class="icon icon-save"></i>

                            Save Changes

                        </button>

                    </div>

                </form>

            </section>

            <!-- CHANGE PASSWORD -->

            <section class="cd-panel cpr-password-panel">

                <div class="cd-panel-heading">

                    <div>

                        <h2>Change Password</h2>

                        <p>Keep your account secure.</p>

                    </div>

                    <div class="cd-panel-icon">

                        <i class="icon icon-shield-check"></i>

                    </div>

                </div>

                <!-- PASSWORD ERRORS -->

                <?php if (!empty($passwordErrors)): ?>

                    <div
                        class="cpr-alert cpr-error"
                        role="alert"
                    >

                        <i class="icon icon-circle-alert"></i>

                        <div>

                            <?php foreach ($passwordErrors as $error): ?>

                                <p><?= e($error) ?></p>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php endif; ?>

                <form
                    method="POST"
                    action="profile.php"
                    id="passwordForm"
                    class="cpr-form"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="change_password"
                    >

                    <!-- CURRENT PASSWORD -->

                    <div class="cpr-form-group">

                        <label for="currentPassword">

                            Current Password

                            <span class="cpr-required">*</span>

                        </label>

                        <div class="cpr-password-wrapper">

                            <input
                                type="password"
                                name="current_password"
                                id="currentPassword"
                                placeholder="Enter current password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="cpr-toggle-password"
                                data-target="currentPassword"
                                aria-label="Show current password"
                                aria-pressed="false"
                            >

                                <i class="icon icon-eye-off"></i>

                            </button>

                        </div>

                    </div>

                    <!-- NEW PASSWORD -->

                    <div class="cpr-form-group">

                        <label for="newPassword">

                            New Password

                            <span class="cpr-required">*</span>

                        </label>

                        <div class="cpr-password-wrapper">

                            <input
                                type="password"
                                name="new_password"
                                id="newPassword"
                                placeholder="Enter new password"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="cpr-toggle-password"
                                data-target="newPassword"
                                aria-label="Show new password"
                                aria-pressed="false"
                            >

                                <i class="icon icon-eye"></i>

                            </button>

                        </div>

                        <!-- PASSWORD STRENGTH -->

                        <div
                            class="cpr-password-strength"
                            id="passwordStrength"
                            hidden
                        >

                            <div class="cpr-strength-track">

                                <div
                                    class="cpr-strength-fill"
                                    id="passwordStrengthBar"
                                ></div>

                            </div>

                            <span
                                id="passwordStrengthText"
                                aria-live="polite"
                            ></span>

                        </div>

                        <small>

                            Use at least 8 characters.

                        </small>

                    </div>

                    <!-- CONFIRM PASSWORD -->

                    <div class="cpr-form-group">

                        <label for="confirmPassword">

                            Confirm New Password

                            <span class="cpr-required">*</span>

                        </label>

                        <div class="cpr-password-wrapper">

                            <input
                                type="password"
                                name="confirm_password"
                                id="confirmPassword"
                                placeholder="Confirm new password"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                required
                            >

                            <button
                                type="button"
                                class="cpr-toggle-password"
                                data-target="confirmPassword"
                                aria-label="Show password confirmation"
                                aria-pressed="false"
                            >

                                <i class="icon icon-eye"></i>

                            </button>

                        </div>

                        <small
                            id="passwordMatchMessage"
                            aria-live="polite"
                        ></small>

                    </div>

                    <!-- PASSWORD FORM ACTIONS -->

                    <div class="cpr-form-actions">

                        <button
                            type="submit"
                            class="cpr-primary-btn"
                            id="changePasswordButton"
                        >

                            <i class="icon icon-lock-keyhole"></i>

                            Update Password

                        </button>

                    </div>

                </form>

            </section>

        </div>

        <!-- SECURITY REMINDER -->

        <section class="cpr-reminder">

            <div class="cpr-reminder-icon">

                <i class="icon icon-shield-check"></i>

            </div>

            <div>

                <h3>Account Security</h3>

                <p>

                    Keep your personal information up to date.
                    Use a strong and unique password, and
                    never share your login details with anyone.

                </p>

            </div>

        </section>

        <!-- SHARED FOOTER -->

        <footer class="cd-footer">

            <p>

                &copy; <?= date("Y") ?> PBMS.
                Photography Booking Management System.

            </p>

            <span>

                Every moment tells a story.

            </span>

        </footer>

    </main>

</div>

<!-- SHARED CLIENT FUNCTIONALITY -->

<script src="../assets/js/client-dashboard.js?v=1"></script>

<!-- PROFILE FUNCTIONALITY -->

<script src="../assets/js/client-profile.js?v=1"></script>

</body>
</html>