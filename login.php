<?php
session_start();

// Already logged in → redirect
if (isset($_SESSION['user_id'])) {
    header("Location: " . ($_SESSION['role'] === 'librarian' ? 'librarian/dashboard.php' : 'member/dashboard.php'));
    exit();
}

// Process login POST (from index.php form)
if (isset($_POST['login'])) {
    include 'db.php';

    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        header("Location: index.php?login_error=" . urlencode("Please fill in all fields."));
        exit();
    }

    // ✅ Prepared statement — no SQL injection
    $stmt = $conn->prepare("SELECT user_id, fullname, role, password FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user   = $result->fetch_assoc();
    $stmt->close();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true); // prevent session fixation
        $_SESSION['user_id']  = $user['user_id'];
        $_SESSION['fullname'] = $user['fullname'];
        $_SESSION['role']     = $user['role'];

        header("Location: " . ($user['role'] === 'librarian' ? 'librarian/dashboard.php' : 'member/dashboard.php'));
        exit();
    } else {
        header("Location: index.php?login_error=" . urlencode("Invalid email or password."));
        exit();
    }
}

header("Location: index.php");
exit();
?>
