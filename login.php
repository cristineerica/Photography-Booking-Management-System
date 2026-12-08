<?php
session_start();
require_once __DIR__ . "/config/db.php";

// Redirect authenticated users.
if (isset($_SESSION["user_id"])) {
    $sessionRole = $_SESSION["role"] ?? "";

    if ($sessionRole === "admin") {
        header("Location: admin/dashboard.php");
        exit;
    } elseif ($sessionRole === "client") {
        header("Location: client/dashboard.php");
        exit;
    } else {
        $_SESSION = [];
        session_destroy();

        header("Location: login.php");
        exit;
    }
}

$error = "";
$email = "";

$registerSuccess = $_SESSION["register_success"] ?? "";
unset($_SESSION["register_success"]);

// Validate and process login.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = isset($_POST["email"]) &&
             is_string($_POST["email"])
        ? strtolower(trim($_POST["email"]))
        : "";

    $password = isset($_POST["password"]) &&
                is_string($_POST["password"])
        ? $_POST["password"]
        : "";

    if ($email === "" && $password === "") {
        $error = "Please enter your email and password.";
    } elseif ($email === "") {
        $error = "Please enter your email address.";
    } elseif ($password === "") {
        $error = "Please enter your password.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } elseif (strlen($email) > 150) {
        $error = "Email address is too long.";
    } else {
        try {
            $stmt = $conn->prepare(
                "SELECT id, first_name, middle_name, last_name,
                        email, password, role, account_status
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $id = null;
            $firstName = "";
            $middleName = "";
            $lastName = "";
            $dbEmail = "";
            $hashedPassword = "";
            $role = "";
            $accountStatus = "";

            $stmt->bind_result(
                $id,
                $firstName,
                $middleName,
                $lastName,
                $dbEmail,
                $hashedPassword,
                $role,
                $accountStatus
            );

            $userFound = $stmt->fetch();
            $stmt->close();

            // Verify credentials and account status.
            if (
                $userFound &&
                is_string($hashedPassword) &&
                password_verify($password, $hashedPassword)
            ) {
                if ($accountStatus !== "active") {
                    $error = "Your account is disabled. Please contact the administrator.";
                } elseif ($role !== "admin" && $role !== "client") {
                    $error = "Invalid account role.";
                } else {
                    // Regenerate the session after authentication.
                    $_SESSION = [];
                    session_regenerate_id(true);

                    $_SESSION["user_id"] = $id;
                    $_SESSION["first_name"] = $firstName;
                    $_SESSION["middle_name"] = $middleName;
                    $_SESSION["last_name"] = $lastName;
                    $_SESSION["email"] = $dbEmail;
                    $_SESSION["role"] = $role;

                    if ($role === "admin") {
                        header("Location: admin/dashboard.php");
                        exit;
                    } elseif ($role === "client") {
                        header("Location: client/dashboard.php");
                        exit;
                    }
                }
            } else {
                $error = "Invalid email or password.";
            }
        } catch (mysqli_sql_exception $exception) {
            error_log("PBMS Login Error: " . $exception->getMessage());
            $error = "Something went wrong. Please try again later.";
        }
    }
}

// Escape output to prevent HTML injection.
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | PBMS</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">
    <link rel="stylesheet" href="assets/css/login.css?v=2">

    <style>
        .password-box {
            position: relative;
        }

        .password-box input {
            padding-right: 55px;
        }

        .password-box .toggle-password {
            position: absolute;
            top: 50%;
            right: 12px;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 35px;
            height: 35px;
            padding: 0;
            background: transparent;
            border: none;
            border-radius: 6px;
            color: #d1a3f5;
            font-size: 20px;
            cursor: pointer;
            transition: color 0.2s ease, background 0.2s ease;
        }

        .password-box .toggle-password .icon {
            font-size: 20px;
            line-height: 1;
        }

        .password-box .toggle-password:hover {
            color: #ffffff;
            background: rgba(209, 163, 245, 0.1);
        }

        .password-box .toggle-password:focus-visible {
            outline: 2px solid #d1a3f5;
            outline-offset: 2px;
        }

        .password-box .toggle-password[aria-pressed="true"] {
            color: #e4c4ff;
        }

        .login-loading {
            display: inline-block;
            margin-right: 6px;
            animation: loginSpin 0.8s linear infinite;
        }

        @keyframes loginSpin {
            from {
                transform: rotate(0deg);
            }

            to {
                transform: rotate(360deg);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .login-loading {
                animation: none;
            }

            .password-box .toggle-password {
                transition: none;
            }
        }
    </style>
</head>

<body>
<div class="login-container">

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

    <!-- Login panel -->
    <section class="form-panel">
        <div class="form-wrapper">
            <div class="form-heading">
                <h2>Welcome Back!</h2>
                <p>Login to your PBMS account.</p>
            </div>

            <?php if ($registerSuccess !== ""): ?>
                <div class="alert success" role="status">
                    <?= e($registerSuccess) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="alert error" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST"
                  id="loginForm" novalidate>

                <div class="form-group">
                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your email"
                        value="<?= e($email) ?>"
                        autocomplete="email"
                        maxlength="150"
                        required
                    >

                    <small class="field-error" id="emailError"></small>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>

                    <div class="password-box">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="togglePassword"
                            aria-label="Show password"
                            aria-pressed="false"
                        >
                            <i class="icon icon-eye" aria-hidden="true"></i>
                        </button>
                    </div>

                    <small class="field-error" id="passwordError"></small>
                </div>

                <button type="submit" class="login-button" id="loginButton">
                    Login
                </button>
            </form>

            <div class="register-link">
                Don't have an account?
                <a href="register.php">Create Account</a>
            </div>
        </div>
    </section>
</div>

<script src="assets/js/login.js?v=3"></script>
</body>
</html>