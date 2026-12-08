<?php
session_start();

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../config/db.php";

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

if (empty($_SESSION["users_csrf"])) {
    $_SESSION["users_csrf"] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION["users_csrf"];

// Activate or disable client accounts.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) || !hash_equals($csrf, $token)) {
        http_response_code(403);
        exit("Invalid request. Refresh the page.");
    }

    $userId = filter_var(
        $_POST["user_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $action = $_POST["action"] ?? "";
    $type = "error";
    $message = "Invalid account action.";

    if (
        $userId &&
        $userId > 0 &&
        in_array($action, ["activate", "disable"], true)
    ) {
        if ($userId === (int)$_SESSION["user_id"]) {
            $message = "You cannot change your own account status.";
        } else {
            $newStatus = $action === "activate"
                ? "active"
                : "disabled";

            $requiredStatus = $action === "activate"
                ? "disabled"
                : "active";

            try {
                $stmt = $conn->prepare(
                    "UPDATE users
                     SET account_status = ?
                     WHERE id = ?
                       AND role = 'client'
                       AND account_status = ?"
                );

                $stmt->bind_param(
                    "sis",
                    $newStatus,
                    $userId,
                    $requiredStatus
                );

                $stmt->execute();
                $updated = $stmt->affected_rows === 1;
                $stmt->close();

                if ($updated) {
                    $type = "success";

                    $message = $newStatus === "active"
                        ? "Client account activated successfully!"
                        : "Client account disabled successfully!";
                } else {
                    $message = "Account could not be updated. " .
                        "It may already have that status.";
                }

            } catch (Throwable $ex) {
                error_log(
                    "User status update error: " . $ex->getMessage()
                );

                $message = "Unable to update account. Please try again.";
            }
        }
    }

    $_SESSION["users_flash"] = [
        "type" => $type,
        "message" => $message
    ];

    header("Location: users.php");
    exit;
}

// Retrieve registered clients.
$result = $conn->query(
    "SELECT id, first_name, middle_name, last_name,
            email, phone, account_status, created_at
     FROM users
     WHERE role = 'client'
     ORDER BY created_at DESC, id DESC"
);

if (!$result) {
    error_log("Users query error: " . $conn->error);
    http_response_code(500);
    exit("Unable to load users.");
}

$users = $result->fetch_all(MYSQLI_ASSOC);

// Client statistics.
$total = count($users);
$active = 0;
$disabled = 0;

foreach ($users as $user) {
    if ($user["account_status"] === "active") {
        $active++;
    } elseif ($user["account_status"] === "disabled") {
        $disabled++;
    }
}

$flash = $_SESSION["users_flash"] ?? null;
unset($_SESSION["users_flash"]);

$adminName = $_SESSION["first_name"] ?? "Admin";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PBMS | User Management</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/lucide-static@latest/font/lucide.css">

    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="../assets/css/users.css">
    <link rel="stylesheet" href="../assets/css/admin-layout.css">
    <link rel="stylesheet" href="../assets/css/admin-banners.css">
</head>

<body class="pbms-users">
<div class="dashboard-layout">

    <?php require __DIR__ . "/includes/sidebar.php"; ?>

    <main class="main-content">
        <div class="dashboard-body users-page">

            <!-- Welcome banner -->
            <section class="users-hero">
                <div>
                    <span class="hero-label">PBMS ADMINISTRATOR</span>
                    <h2>Manage Your Clients</h2>

                    <p>
                        Keep client information organized
                        and accounts secure.
                    </p>
                </div>

                <div class="hero-icon">
                    <i class="icon icon-users"></i>
                </div>
            </section>

            <!-- Feedback message -->
            <?php if ($flash): ?>
                <div class="user-alert <?= e($flash["type"]) ?>"
                     role="status">
                    <?= e($flash["message"]) ?>
                </div>
            <?php endif; ?>

            <!-- Client statistics -->
            <section class="user-stats">
                <div class="user-stat purple-card">
                    <div class="user-stat-icon">
                        <i class="icon icon-users"></i>
                    </div>

                    <span>Total Clients</span>
                    <strong><?= $total ?></strong>
                    <small>Registered client accounts</small>
                </div>

                <div class="user-stat green-card">
                    <div class="user-stat-icon">
                        <i class="icon icon-user-check"></i>
                    </div>

                    <span>Active Clients</span>
                    <strong><?= $active ?></strong>
                    <small>Enabled client accounts</small>
                </div>

                <div class="user-stat orange-card">
                    <div class="user-stat-icon">
                        <i class="icon icon-user-x"></i>
                    </div>

                    <span>Disabled Clients</span>
                    <strong><?= $disabled ?></strong>
                    <small>Restricted client accounts</small>
                </div>
            </section>

            <!-- Registered clients -->
            <section class="user-panel">
                <div class="user-panel-header">
                    <div>
                        <h3>Registered Clients</h3>
                        <p>View, search, and manage client accounts</p>
                    </div>

                    <div class="user-count">
                        <?= $total ?> client(s)
                    </div>
                </div>

                <div class="user-toolbar">
                    <div class="user-search">
                        <i class="icon icon-search"></i>

                        <input type="search"
                               id="userSearch"
                               placeholder="Search name, email, phone..."
                               aria-label="Search clients">
                    </div>

                    <select id="userStatusFilter"
                            aria-label="Filter account status">
                        <option value="all">All Accounts</option>
                        <option value="active">Active</option>
                        <option value="disabled">Disabled</option>
                    </select>
                </div>

                <div class="user-table-scroll">
                    <table class="user-table">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Phone</th>
                                <th>Date Registered</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody id="userTableBody">
                        <?php foreach ($users as $user): ?>
                            <?php
                            $fullName = trim(
                                $user["first_name"] . " " .
                                ($user["middle_name"] ?? "") . " " .
                                $user["last_name"]
                            );

                            $registered = date(
                                "M d, Y",
                                strtotime($user["created_at"])
                            );

                            $details = [
                                "id" => $user["id"],
                                "name" => $fullName,
                                "email" => $user["email"],
                                "phone" => $user["phone"] ?: "Not provided",
                                "registered" => $registered,
                                "status" => ucfirst($user["account_status"])
                            ];
                            ?>

                            <tr data-status="<?= e($user["account_status"]) ?>">
                                <td>
                                    <div class="client-cell">
                                        <div class="client-initial">
                                            <?= e(strtoupper(
                                                substr($user["first_name"], 0, 1)
                                            )) ?>
                                        </div>

                                        <div>
                                            <strong><?= e($fullName) ?></strong>
                                            <small><?= e($user["email"]) ?></small>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <?= e($user["phone"] ?: "Not provided") ?>
                                </td>

                                <td><?= e($registered) ?></td>

                                <td>
                                    <span class="user-status status-<?= e($user["account_status"]) ?>">
                                        <?= e(ucfirst($user["account_status"])) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="user-actions">
                                        <button type="button"
                                                class="user-action-btn view-btn"
                                                data-details="<?= e(json_encode(
                                                    $details,
                                                    JSON_HEX_TAG |
                                                    JSON_HEX_AMP |
                                                    JSON_HEX_APOS |
                                                    JSON_HEX_QUOT
                                                )) ?>">

                                            <i class="icon icon-eye"></i>
                                            View
                                        </button>

                                        <form method="POST"
                                              class="user-status-form">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= e($csrf) ?>">

                                            <input type="hidden"
                                                   name="user_id"
                                                   value="<?= (int)$user["id"] ?>">

                                            <?php if ($user["account_status"] === "active"): ?>

                                                <input type="hidden"
                                                       name="action"
                                                       value="disable">

                                                <button type="submit"
                                                        class="user-action-btn disable-btn"
                                                        data-confirm="Disable this client account?">

                                                    <i class="icon icon-user-x"></i>
                                                    Disable
                                                </button>

                                            <?php else: ?>

                                                <input type="hidden"
                                                       name="action"
                                                       value="activate">

                                                <button type="submit"
                                                        class="user-action-btn activate-btn"
                                                        data-confirm="Activate this client account?">

                                                    <i class="icon icon-user-check"></i>
                                                    Activate
                                                </button>

                                            <?php endif; ?>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if (empty($users)): ?>
                        <div class="user-empty">
                            <i class="icon icon-users"></i>
                            <h4>No registered clients yet</h4>

                            <p>
                                Client accounts will appear here
                                after registration.
                            </p>
                        </div>
                    <?php endif; ?>

                    <div id="noUserResults" class="user-empty" hidden>
                        <i class="icon icon-search-x"></i>
                        <h4>No matching clients</h4>
                        <p>Try another search or account status.</p>
                    </div>
                </div>
            </section>
        </div>
    </main>
</div>

<!-- Client details modal -->
<div class="user-modal" id="userModal" hidden>
    <div class="modal-overlay" id="userModalOverlay"></div>

    <div class="modal-box"
         role="dialog"
         aria-modal="true"
         aria-labelledby="userModalTitle">

        <div class="modal-header">
            <div>
                <span class="modal-eyebrow">CLIENT INFORMATION</span>
                <h3 id="userModalTitle">Client Details</h3>
            </div>

            <button type="button"
                    id="closeUserModal"
                    class="modal-close"
                    aria-label="Close client details">

                <i class="icon icon-x"></i>
            </button>
        </div>

        <div class="modal-content">
            <div class="modal-detail">
                <span>Client ID</span>
                <strong id="detailUserId"></strong>
            </div>

            <div class="modal-detail">
                <span>Full Name</span>
                <strong id="detailUserName"></strong>
            </div>

            <div class="modal-detail">
                <span>Email</span>
                <strong id="detailUserEmail"></strong>
            </div>

            <div class="modal-detail">
                <span>Phone</span>
                <strong id="detailUserPhone"></strong>
            </div>

            <div class="modal-detail">
                <span>Date Registered</span>
                <strong id="detailUserRegistered"></strong>
            </div>

            <div class="modal-detail">
                <span>Account Status</span>
                <strong id="detailUserStatus"></strong>
            </div>
        </div>

        <div class="modal-footer">
            <button type="button"
                    class="modal-done"
                    id="userModalDone">
                Close
            </button>
        </div>
    </div>
</div>

<script src="../assets/js/users.js"></script>
</body>
</html>