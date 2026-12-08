<?php
session_start();
require_once __DIR__ . "/config/db.php";

// Redirect authenticated users.
if (isset($_SESSION["user_id"])) {
    if (($_SESSION["role"] ?? "") === "admin") {
        header("Location: admin/dashboard.php");
    } else {
        header("Location: client/dashboard.php");
    }
    exit;
}

// Generate CSRF token.
if (empty($_SESSION["register_csrf"])) {
    $_SESSION["register_csrf"] = bin2hex(random_bytes(32));
}

$errors = [];
$firstName = "";
$middleName = "";
$lastName = "";
$email = "";
$phone = "";

function clean($value) {
    return trim((string)$value);
}

function escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Validate registration details.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $firstName = clean($_POST["first_name"] ?? "");
    $middleName = clean($_POST["middle_name"] ?? "");
    $lastName = clean($_POST["last_name"] ?? "");
    $email = strtolower(clean($_POST["email"] ?? ""));
    $phone = clean($_POST["phone"] ?? "");

    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";
    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["register_csrf"], $token)) {
        $errors[] = "Invalid request. Please refresh the page.";
    }

    if ($firstName === "") {
        $errors[] = "Please enter your first name.";
    }

    if ($lastName === "") {
        $errors[] = "Please enter your last name.";
    }

    if ($email === "") {
        $errors[] = "Please enter your email address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if (strlen($firstName) > 100 ||
        strlen($middleName) > 100 ||
        strlen($lastName) > 100) {
        $errors[] = "Name fields must be 100 characters or fewer.";
    }

    if (strlen($email) > 150) {
        $errors[] = "Email address is too long.";
    }

    if (strlen($phone) > 30) {
        $errors[] = "Phone number is too long.";
    }

    if ($phone !== "" &&
        !preg_match('/^[0-9+\-\s()]{7,30}$/', $phone)) {
        $errors[] = "Please enter a valid phone number.";
    }

    // Validate password and confirmation.
    if (!is_string($password) || !is_string($confirmPassword)) {
        $errors[] = "Invalid password input.";
    } else {
        if ($password === "") {
            $errors[] = "Please enter a password.";
        } elseif (strlen($password) < 8) {
            $errors[] = "Password must contain at least 8 characters.";
        } elseif (strlen($password) > 72) {
            $errors[] = "Password must not exceed 72 bytes.";
        }

        if (strpos($password, "\0") !== false) {
            $errors[] = "Password contains an invalid character.";
        }

        if ($confirmPassword === "") {
            $errors[] = "Please confirm your password.";
        } elseif ($password !== $confirmPassword) {
            $errors[] = "Passwords do not match.";
        }
    }

    // Check for duplicate email addresses.
    if (empty($errors)) {
        try {
            $check = $conn->prepare(
                "SELECT id FROM users
                 WHERE email = ? LIMIT 1"
            );

            $check->bind_param("s", $email);
            $check->execute();
            $check->store_result();

            if ($check->num_rows > 0) {
                $errors[] = "This email is already registered. Please login.";
            }

            $check->close();
        } catch (mysqli_sql_exception $exception) {
            error_log("Registration check error: " . $exception->getMessage());
            $errors[] = "Unable to check your account. Please try again.";
        }
    }

    // Create a client account with a hashed password.
    if (empty($errors)) {
        $role = "client";
        $accountStatus = "active";

        try {
            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $conn->prepare(
                "INSERT INTO users (
                    first_name,
                    middle_name,
                    last_name,
                    email,
                    phone,
                    password,
                    role,
                    account_status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "ssssssss",
                $firstName,
                $middleName,
                $lastName,
                $email,
                $phone,
                $hashedPassword,
                $role,
                $accountStatus
            );

            if ($stmt->execute()) {
                $stmt->close();

                $_SESSION["register_success"] =
                    "Account created successfully! You can now login.";

                $_SESSION["register_csrf"] =
                    bin2hex(random_bytes(32));

                header("Location: login.php");
                exit;
            }

            $errors[] = "Registration failed. Please try again.";
            $stmt->close();

        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() == 1062) {
                $errors[] = "This email is already registered.";
            } else {
                error_log("Registration error: " . $exception->getMessage());
                $errors[] = "Something went wrong. Please try again later.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | PBMS</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="assets/css/register.css?v=2">
</head>

<body>
<div class="register-container">

    <!-- Photography panel -->
    <section class="photo-panel">
        <div class="photo-overlay"></div>

        <div class="photo-content">
            <span class="photo-eyebrow">
                BEHIND EVERY FRAME, A STORY
            </span>

            <h1>
                Capturing Moments.
                <em>Creating Memories.</em>
            </h1>

            <div class="photo-line"></div>

            <p>Every moment deserves to be remembered.</p>
        </div>
    </section>

    <!-- Registration panel -->
    <section class="form-panel">
        <div class="form-wrapper">
            <div class="form-heading">
                <span class="small-heading">
                    JOIN OUR PHOTOGRAPHY COMMUNITY
                </span>

                <h2>Create an Account</h2>
                <p>Start capturing your special moments with PBMS.</p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert error" role="alert">
                    <?php foreach ($errors as $error): ?>
                        <p><?= escape($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form action="register.php"
                  method="POST"
                  id="registerForm"
                  novalidate>

                <input type="hidden"
                       name="csrf_token"
                       value="<?= escape($_SESSION["register_csrf"]) ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="firstName">
                            First Name <span>*</span>
                        </label>

                        <input type="text"
                               id="firstName"
                               name="first_name"
                               placeholder="First name"
                               maxlength="100"
                               autocomplete="given-name"
                               value="<?= escape($firstName) ?>"
                               required>

                        <small class="field-error"></small>
                    </div>

                    <div class="form-group">
                        <label for="lastName">
                            Last Name <span>*</span>
                        </label>

                        <input type="text"
                               id="lastName"
                               name="last_name"
                               placeholder="Last name"
                               maxlength="100"
                               autocomplete="family-name"
                               value="<?= escape($lastName) ?>"
                               required>

                        <small class="field-error"></small>
                    </div>
                </div>

                <div class="form-group">
                    <label for="middleName">
                        Middle Name
                        <span class="optional">(Optional)</span>
                    </label>

                    <input type="text"
                           id="middleName"
                           name="middle_name"
                           placeholder="Enter your middle name"
                           maxlength="100"
                           autocomplete="additional-name"
                           value="<?= escape($middleName) ?>">

                    <small class="field-error"></small>
                </div>

                <div class="form-group">
                    <label for="email">
                        Email Address <span>*</span>
                    </label>

                    <input type="email"
                           id="email"
                           name="email"
                           placeholder="Enter your email"
                           maxlength="150"
                           autocomplete="email"
                           value="<?= escape($email) ?>"
                           required>

                    <small class="field-error"></small>
                </div>

                <div class="form-group">
                    <label for="phone">
                        Phone Number
                        <span class="optional">(Optional)</span>
                    </label>

                    <input type="tel"
                           id="phone"
                           name="phone"
                           placeholder="e.g. 09123456789"
                           maxlength="30"
                           autocomplete="tel"
                           value="<?= escape($phone) ?>">

                    <small class="field-error"></small>
                </div>

                <div class="form-group">
                    <label for="password">
                        Password <span>*</span>
                    </label>

                    <div class="password-box">
                        <input type="password"
                               id="password"
                               name="password"
                               placeholder="Create a password"
                               autocomplete="new-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="password"
                                aria-label="Show password"
                                aria-pressed="false">
                            <i class="icon icon-eye-off"
                               aria-hidden="true"></i>
                        </button>
                    </div>

                    <small class="password-hint">
                        Use at least 8 characters.
                    </small>

                    <small class="field-error"></small>
                </div>

                <div class="form-group">
                    <label for="confirmPassword">
                        Confirm Password <span>*</span>
                    </label>

                    <div class="password-box">
                        <input type="password"
                               id="confirmPassword"
                               name="confirm_password"
                               placeholder="Confirm your password"
                               autocomplete="new-password"
                               required>

                        <button type="button"
                                class="toggle-password"
                                data-target="confirmPassword"
                                aria-label="Show confirm password"
                                aria-pressed="false">
                            <i class="icon icon-eye"
                               aria-hidden="true"></i>
                        </button>
                    </div>

                    <small class="field-error"></small>
                </div>

                <button type="submit"
                        class="register-button"
                        id="registerButton">
                    Create Account
                </button>
            </form>

            <div class="login-link">
                Already have an account?
                <a href="login.php">Login</a>
            </div>
        </div>
    </section>
</div>

<script src="assets/js/register.js?v=2"></script>
</body>
</html>