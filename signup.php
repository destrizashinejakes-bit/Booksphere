<?php
session_start();

// Already logged in → redirect
if (isset($_SESSION['user_id'])) {
    header("Location: " . ($_SESSION['role'] === 'librarian' ? 'librarian/dashboard.php' : 'member/dashboard.php'));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signup'])) {
    include 'db.php';

    $fullname         = trim($_POST['fullname'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validation
    if (empty($fullname) || empty($email) || empty($password) || empty($confirm_password)) {
        header("Location: index.php?signup_error=" . urlencode("All fields are required.") . "&open=signup");
        exit();
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header("Location: index.php?signup_error=" . urlencode("Please enter a valid email address.") . "&open=signup");
        exit();
    }
    if (strlen($password) < 6) {
        header("Location: index.php?signup_error=" . urlencode("Password must be at least 6 characters.") . "&open=signup");
        exit();
    }

    // ✅ Check duplicate email — prepared statement
    $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->close();
        header("Location: index.php?signup_error=" . urlencode("Email is already registered.") . "&open=signup");
        exit();
    }
    $stmt->close();

    // ✅ Insert — prepared statement, no manual ID
    $hashed = password_hash($password, PASSWORD_DEFAULT);
    $role   = 'member';

    $stmt = $conn->prepare(
        "INSERT INTO users (fullname, email, password, role, is_on_hold, hold_until) VALUES (?, ?, ?, ?, 0, NULL)"
    );
    $stmt->bind_param("ssss", $fullname, $email, $hashed, $role);

    if ($stmt->execute()) {
        $stmt->close();
        header("Location: index.php?signup_success=" . urlencode("Account created! You can now log in.") . "&open=login");
        exit();
    } else {
        $stmt->close();
        header("Location: index.php?signup_error=" . urlencode("Something went wrong. Please try again.") . "&open=signup");
        exit();
    }
}

header("Location: index.php");
exit();
?>
