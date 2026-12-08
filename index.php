<?php
session_start();

// Already logged in → redirect
if (isset($_SESSION['user_id'])) {
    header("Location: " . ($_SESSION['role'] === 'librarian' ? 'librarian/dashboard.php' : 'member/dashboard.php'));
    exit();
}

// ── Inline login handler (from modal form) ──────────────────────────
$login_error = '';
if (isset($_POST['login'])) {
    include 'db.php';
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $login_error = "Please fill in all fields.";
    } else {
        // ✅ Prepared statement — SQL injection safe
        $stmt = $conn->prepare("SELECT user_id, fullname, role, password FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']  = $user['user_id'];
            $_SESSION['fullname'] = $user['fullname'];
            $_SESSION['role']     = $user['role'];
            header("Location: " . ($user['role'] === 'librarian' ? 'librarian/dashboard.php' : 'member/dashboard.php'));
            exit();
        } else {
            $login_error = "Invalid email or password.";
        }
    }
}

// ── Inline signup handler ────────────────────────────────────────────
$signup_error   = '';
$signup_success = '';
$reg_fullname   = '';
$reg_email      = '';

if (isset($_POST['signup'])) {
    include_once 'db.php';
    $reg_fullname         = trim($_POST['fullname'] ?? '');
    $reg_email            = trim($_POST['email'] ?? '');
    $password             = $_POST['password'] ?? '';
    $confirm_password     = $_POST['confirm_password'] ?? '';

    if (empty($reg_fullname) || empty($reg_email) || empty($password) || empty($confirm_password)) {
        $signup_error = "All fields are required.";
    } elseif (!filter_var($reg_email, FILTER_VALIDATE_EMAIL)) {
        $signup_error = "Please enter a valid email address.";
    } elseif (strlen($password) < 6) {
        $signup_error = "Password must be at least 6 characters.";
    } else {
        // ✅ Check duplicate — prepared statement
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $reg_email);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();

        if ($exists) {
            $signup_error = "Email is already registered.";
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $role   = 'member';
            // ✅ Insert — prepared statement
            $stmt = $conn->prepare(
                "INSERT INTO users (fullname, email, password, role, is_on_hold, hold_until) VALUES (?, ?, ?, ?, 0, NULL)"
            );
            $stmt->bind_param("ssss", $reg_fullname, $reg_email, $hashed, $role);
            if ($stmt->execute()) {
                $signup_success = "Account created! You can now log in.";
                $reg_fullname = $reg_email = '';
            } else {
                $signup_error = "Something went wrong. Please try again.";
            }
            $stmt->close();
        }
    }
}

// ── Flash messages from GET (redirects from login.php / signup.php) ──
if (!$login_error  && isset($_GET['login_error']))   $login_error   = htmlspecialchars($_GET['login_error']);
if (!$signup_error && isset($_GET['signup_error']))  $signup_error  = htmlspecialchars($_GET['signup_error']);
if (!$signup_success && isset($_GET['signup_success'])) $signup_success = htmlspecialchars($_GET['signup_success']);

// Which modal to open on page load
$open_modal = $_GET['open'] ?? ($login_error ? 'login' : ($signup_error || $signup_success ? 'signup' : ''));
if ($login_error)   $open_modal = 'login';
if ($signup_error || $signup_success) $open_modal = 'signup';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BookSphere — Library Management System</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
    <style>
        /* ── Modal Improvements ─────────────────────────────── */
        .modal-content {
            padding: 0;
            overflow: hidden;
        }

        .modal-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #4e6ef2 100%);
            padding: 28px 36px 22px;
            text-align: center;
            position: relative;
        }

        .modal-header .modal-icon {
            width: 52px; height: 52px;
            background: rgba(255,255,255,0.15);
            border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 14px;
            backdrop-filter: blur(8px);
        }

        .modal-header .modal-icon .material-icons {
            font-size: 28px; color: #fff;
        }

        .modal-header h2 {
            font-size: 22px;
            font-weight: 800;
            color: #fff;
            margin-bottom: 4px;
        }

        .modal-header p {
            font-size: 13px;
            color: rgba(255,255,255,0.65);
            margin: 0;
        }

        .modal-header .close {
            position: absolute;
            top: 14px; right: 18px;
            color: rgba(255,255,255,0.6);
            font-size: 22px;
        }

        .modal-header .close:hover { color: #fff; }

        .modal-body {
            padding: 24px 36px 28px;
        }

        /* Form groups with labels */
        .modal-body .form-group {
            margin-bottom: 14px;
        }

        .modal-body .form-group label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: #64748b;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap .material-icons {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 18px;
            color: #cbd5e1;
            pointer-events: none;
        }

        .input-wrap input {
            padding-left: 40px !important;
        }

        /* Password toggle */
        .input-wrap .toggle-pw {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 18px;
            color: #94a3b8;
            cursor: pointer;
            pointer-events: all;
            user-select: none;
            transition: color 0.2s;
        }

        .input-wrap .toggle-pw:hover { color: #4e6ef2; }

        /* Password strength bar */
        .pw-strength-bar {
            height: 3px;
            background: #e2e8f0;
            border-radius: 2px;
            margin-top: 6px;
            overflow: hidden;
        }

        .pw-strength-fill {
            height: 100%;
            width: 0%;
            border-radius: 2px;
            transition: width 0.3s, background 0.3s;
        }

        .pw-strength-label {
            font-size: 10px;
            color: #94a3b8;
            margin-top: 3px;
        }

        /* Submit button */
        .modal-body .btn-submit {
            border-radius: 10px;
            background: linear-gradient(135deg, #1a1a2e, #4e6ef2);
            font-size: 14px;
            letter-spacing: 0.3px;
            padding: 13px;
            margin-top: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.25s;
        }

        .modal-body .btn-submit:hover {
            background: linear-gradient(135deg, #4e6ef2, #1a1a2e);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(78,110,242,0.4);
        }

        .modal-body .btn-submit:active { transform: translateY(0); }

        /* Divider */
        .modal-divider {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 16px 0 14px;
            color: #cbd5e1;
            font-size: 11px;
        }

        .modal-divider::before,
        .modal-divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }

        /* Alert banners */
        .alert {
            display: flex;
            align-items: flex-start;
            gap: 9px;
            padding: 11px 14px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.45;
            margin-bottom: 14px;
            font-weight: 500;
        }

        .alert .material-icons { font-size: 18px; flex-shrink: 0; margin-top: 1px; }
        .alert-error   { background: #fff1f2; color: #be123c; border: 1.5px solid #fecdd3; }
        .alert-success { background: #f0fdf4; color: #15803d; border: 1.5px solid #bbf7d0; }

        .modal-footer {
            text-align: center;
            padding: 0 36px 22px;
            font-size: 13px;
            color: #94a3b8;
        }

        /* Hint text */
        .field-hint {
            font-size: 11px;
            color: #4e6ef2;
            margin-top: 4px;
            display: none;
        }

        .field-hint.show { display: block; }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <nav>
        <a href="index.php" class="logo">
            <div class="logo-icon">
                <span class="material-icons">menu_book</span>
            </div>
            <span class="logo-text">Book<span>Sphere</span></span>
        </a>
        <ul class="nav-links">
            <li><a href="#features">Features</a></li>
            <li><a href="#about">About</a></li>
            <li><a href="#contact">Contact</a></li>
        </ul>
        <div class="nav-actions">
            <button class="btn-login" onclick="openModal('loginModal')">Login</button>
            <button class="btn-signup" onclick="openModal('signupModal')">Sign Up</button>
        </div>
    </nav>

    <!-- HERO -->
    <section class="hero">
        <div class="hero-content">
            <h1>Smart Library<br><span>Management</span></h1>
            <p>BookSphere makes borrowing, returning, and managing library books easier than ever — for members and librarians alike.</p>
            <div class="hero-btns">
                <button class="btn-primary" onclick="openModal('loginModal')">
                    <span class="material-icons" style="vertical-align:middle;font-size:18px;margin-right:6px;">login</span>Get Started
                </button>
                <button class="btn-secondary" onclick="document.getElementById('about').scrollIntoView({behavior:'smooth'})">Learn More</button>
            </div>
        </div>

        <!-- BOOKSHELF -->
        <div class="hero-shelf">
            <div class="books-row">
                <div class="bk" style="width:18px;height:72px;background:#1a1a2e;"></div>
                <div class="bk" style="width:14px;height:55px;background:#4e6ef2;"></div>
                <div class="bk" style="width:22px;height:80px;background:#3a55d4;"></div>
                <div class="bk" style="width:16px;height:62px;background:#64748b;"></div>
                <div class="bk" style="width:26px;height:88px;background:#1a1a2e;"></div>
                <div class="bk" style="width:13px;height:50px;background:#7b93f5;"></div>
                <div class="bk" style="width:20px;height:75px;background:#4e6ef2;"></div>
                <div class="bk" style="width:15px;height:58px;background:#2a2a48;"></div>
                <div class="bk" style="width:24px;height:84px;background:#3a55d4;"></div>
                <div class="bk" style="width:17px;height:65px;background:#94a3b8;"></div>
                <div class="bk" style="width:19px;height:70px;background:#1a1a2e;"></div>
                <div class="bk" style="width:12px;height:48px;background:#5b7cf5;"></div>
                <div class="bk" style="width:28px;height:92px;background:#4e6ef2;"></div>
                <div class="bk" style="width:15px;height:56px;background:#334155;"></div>
                <div class="bk" style="width:21px;height:77px;background:#1a1a2e;"></div>
                <div class="bk" style="width:14px;height:52px;background:#6b85f0;"></div>
                <div class="bk" style="width:23px;height:82px;background:#3a55d4;"></div>
                <div class="bk" style="width:16px;height:60px;background:#475569;"></div>
                <div class="bk" style="width:19px;height:73px;background:#4e6ef2;"></div>
                <div class="bk" style="width:25px;height:86px;background:#1a1a2e;"></div>
                <div class="bk" style="width:13px;height:49px;background:#7b93f5;"></div>
                <div class="bk" style="width:20px;height:74px;background:#3a55d4;"></div>
                <div class="bk" style="width:17px;height:63px;background:#64748b;"></div>
                <div class="bk" style="width:22px;height:79px;background:#4e6ef2;"></div>
                <div class="bk" style="width:14px;height:53px;background:#2a2a48;"></div>
                <div class="bk" style="width:27px;height:90px;background:#1a1a2e;"></div>
                <div class="bk" style="width:15px;height:57px;background:#5b7cf5;"></div>
                <div class="bk" style="width:20px;height:76px;background:#3a55d4;"></div>
                <div class="bk" style="width:18px;height:68px;background:#4e6ef2;"></div>
                <div class="bk" style="width:12px;height:46px;background:#94a3b8;"></div>
                <div class="bk" style="width:24px;height:83px;background:#1a1a2e;"></div>
                <div class="bk" style="width:16px;height:61px;background:#6b85f0;"></div>
                <div class="bk" style="width:21px;height:78px;background:#3a55d4;"></div>
                <div class="bk" style="width:13px;height:51px;background:#475569;"></div>
                <div class="bk" style="width:19px;height:71px;background:#4e6ef2;"></div>
            </div>
            <div class="shelf-plank"></div>
        </div>
    </section>

    <!-- APP PREVIEW -->
    <div class="preview">
        <div class="preview-bar">
            <div class="dot" style="background:#ff5f57;"></div>
            <div class="dot" style="background:#febc2e;"></div>
            <div class="dot" style="background:#28c840;"></div>
            <span>BookSphere Library System</span>
        </div>
        <div class="preview-content">
            <div class="preview-sidebar">
                <div style="font-weight:700;color:#1a1a2e;margin-bottom:12px;font-size:15px;">
                    <span class="material-icons" style="vertical-align:middle;font-size:18px;">menu_book</span> BookSphere
                </div>
                <div class="menu-item active"><span class="material-icons" style="vertical-align:middle;font-size:16px;">book</span> Browse Books</div>
                <div class="menu-item"><span class="material-icons" style="vertical-align:middle;font-size:16px;">schedule</span> My Borrows</div>
                <div class="menu-item"><span class="material-icons" style="vertical-align:middle;font-size:16px;">history</span> History</div>
                <div class="menu-item"><span class="material-icons" style="vertical-align:middle;font-size:16px;">person</span> My Profile</div>
            </div>
            <div class="preview-main">
                <div style="font-weight:700;font-size:16px;color:#1a1a2e;">
                    Available Books <span style="background:#4e6ef2;color:#fff;padding:2px 10px;border-radius:10px;font-size:12px;">24</span>
                </div>
                <div class="book-grid">
                    <div class="book-card"><span class="material-icons book-icon" style="font-size:32px;color:#4e6ef2;">menu_book</span>Science Fiction</div>
                    <div class="book-card"><span class="material-icons book-icon" style="font-size:32px;color:#5b7cde;">import_contacts</span>History</div>
                    <div class="book-card"><span class="material-icons book-icon" style="font-size:32px;color:#7b9fe8;">auto_stories</span>Technology</div>
                    <div class="book-card"><span class="material-icons book-icon" style="font-size:32px;color:#8b9dc3;">book</span>Philosophy</div>
                </div>
            </div>
        </div>
    </div>

    <!-- FEATURES -->
    <section class="features" id="features">
        <h2>Everything You Need</h2>
        <p class="sub">Designed for both members and librarians</p>
        <div class="feature-grid">
            <div class="feature-card">
                <div class="icon"><span class="material-icons" style="font-size:48px;color:#4e6ef2;">auto_stories</span></div>
                <h3>Easy Borrowing</h3>
                <p>Members can browse, search, and borrow available books with just a few clicks.</p>
            </div>
            <div class="feature-card">
                <div class="icon"><span class="material-icons" style="font-size:48px;color:#4e6ef2;">notifications_active</span></div>
                <h3>Overdue Tracking</h3>
                <p>Automatic overdue detection with account hold system to manage late returns.</p>
            </div>
            <div class="feature-card">
                <div class="icon"><span class="material-icons" style="font-size:48px;color:#4e6ef2;">build</span></div>
                <h3>Maintenance Logs</h3>
                <p>Track damaged books and log maintenance status from pending to resolved.</p>
            </div>
            <div class="feature-card">
                <div class="icon"><span class="material-icons" style="font-size:48px;color:#4e6ef2;">dashboard</span></div>
                <h3>Librarian Dashboard</h3>
                <p>Full control over books, members, transactions, and overdue records.</p>
            </div>
            <div class="feature-card">
                <div class="icon"><span class="material-icons" style="font-size:48px;color:#4e6ef2;">history</span></div>
                <h3>Borrow History</h3>
                <p>Members can view their complete borrowing history with status tracking.</p>
            </div>
            <div class="feature-card">
                <div class="icon"><span class="material-icons" style="font-size:48px;color:#4e6ef2;">lock</span></div>
                <h3>Role-Based Access</h3>
                <p>Separate portals for Members and Librarians with secure login system.</p>
            </div>
        </div>
    </section>

    <!-- ABOUT -->
    <section id="about" class="about-section">
        <h2>About BookSphere</h2>
        <p>
            BookSphere is a web-based Library Management System built to simplify the borrowing and
            returning of library books. It features a dual-role system — <strong>Members</strong>
            can browse and borrow books, while <strong>Librarians</strong> have full control over
            the library's inventory, transactions, overdue tracking, and maintenance records.
        </p>
    </section>

    <!-- CONTACT -->
    <section id="contact" class="contact-section">
        <h2>Need Help?</h2>
        <p>Contact your librarian for account setup and assistance.</p>
    </section>

    <!-- FOOTER -->
    <footer>
        &copy; <?= date('Y') ?> BookSphere Library Management System. All rights reserved.
    </footer>

    <!-- ══════════════════════════════════════════
         LOGIN MODAL
    ══════════════════════════════════════════ -->
    <div id="loginModal" class="modal">
        <div class="modal-content">

            <div class="modal-header">
                <span class="close" onclick="closeModal('loginModal')">&times;</span>
                <div class="modal-icon">
                    <span class="material-icons">login</span>
                </div>
                <h2>Welcome Back</h2>
                <p>Sign in to your BookSphere account</p>
            </div>

            <div class="modal-body">

                <?php if ($login_error): ?>
                <div class="alert alert-error">
                    <span class="material-icons">error_outline</span>
                    <?= htmlspecialchars($login_error) ?>
                </div>
                <?php endif; ?>

                <!-- Step 2 — message area (handler shows errors / validating here) -->
                <div id="loginMsg" class="alert" style="display:none;"></div>

                <div id="loginFormContainer">
                <form method="POST" action="index.php" id="loginForm" novalidate autocomplete="off">

                    <div class="form-group">
                        <label for="loginEmail">Email Address</label>
                        <div class="input-wrap">
                            <span class="material-icons">mail_outline</span>
                            <input
                                type="email"
                                name="email"
                                id="loginEmail"
                                placeholder="you@example.com"
                                autocomplete="off"
                                value=""
                                required
                            >
                        </div>
                        <div class="field-hint" id="emailHint">Enter the email you registered with.</div>
                    </div>

                    <div class="form-group">
                        <label for="loginPass">Password</label>
                        <div class="input-wrap">
                            <span class="material-icons">lock_outline</span>
                            <input
                                type="password"
                                name="password"
                                id="loginPass"
                                placeholder="Your password"
                                autocomplete="new-password"
                                value=""
                                required
                            >
                            <span class="material-icons toggle-pw" onclick="togglePassword('loginPass', this)" title="Show/hide password">visibility</span>
                        </div>

                    </div>

                    <input type="hidden" name="login" value="1">
                    <!-- Step 2 — Event Source: Login button -->
                    <button type="button" class="btn-submit" id="loginBtn">
                        <span class="material-icons" style="font-size:18px;">login</span>
                        Sign In
                    </button>
                </form>
                </div>

                <div class="modal-divider">or</div>
                <p style="text-align:center;font-size:13px;color:#64748b;">
                    Don't have an account?
                    <a href="javascript:void(0);" onclick="switchModal('loginModal','signupModal')"
                       style="color:#4e6ef2;font-weight:700;text-decoration:none;">Create one here</a>
                </p>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════
         SIGNUP MODAL
    ══════════════════════════════════════════ -->
    <div id="signupModal" class="modal">
        <div class="modal-content">

            <div class="modal-header">
                <span class="close" onclick="closeModal('signupModal')">&times;</span>
                <div class="modal-icon">
                    <span class="material-icons">person_add</span>
                </div>
                <h2>Create Account</h2>
                <p>Join BookSphere and start borrowing books</p>
            </div>

            <div class="modal-body">

                <?php if ($signup_error): ?>
                <div class="alert alert-error">
                    <span class="material-icons">error_outline</span>
                    <?= htmlspecialchars($signup_error) ?>
                </div>
                <?php endif; ?>

                <?php if ($signup_success): ?>
                <div class="alert alert-success">
                    <span class="material-icons">check_circle_outline</span>
                    <?= htmlspecialchars($signup_success) ?>
                </div>
                <?php endif; ?>

                <?php if (!$signup_success): ?>
                <form method="POST" action="index.php" id="signupForm" novalidate>

                    <div class="form-group">
                        <label for="regFullname">Full Name</label>
                        <div class="input-wrap">
                            <span class="material-icons">person_outline</span>
                            <input
                                type="text"
                                name="fullname"
                                id="regFullname"
                                placeholder="Juan dela Cruz"
                                autocomplete="name"
                                value="<?= htmlspecialchars($reg_fullname) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="regEmail">Email Address</label>
                        <div class="input-wrap">
                            <span class="material-icons">mail_outline</span>
                            <input
                                type="email"
                                name="email"
                                id="regEmail"
                                placeholder="you@example.com"
                                autocomplete="email"
                                value="<?= htmlspecialchars($reg_email) ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="regPass">Password</label>
                        <div class="input-wrap">
                            <span class="material-icons">lock_outline</span>
                            <input
                                type="password"
                                name="password"
                                id="regPass"
                                placeholder="Min. 6 characters"
                                autocomplete="new-password"
                                required
                                minlength="6"
                            >
                            <span class="material-icons toggle-pw" onclick="togglePassword('regPass', this)" title="Show/hide">visibility</span>
                        </div>
                        <div class="pw-strength-bar"><div class="pw-strength-fill" id="pwFill"></div></div>
                        <div class="pw-strength-label" id="pwStrLabel"></div>
                    </div>

                    <div class="form-group">
                        <label for="regConfirm">Confirm Password</label>
                        <div class="input-wrap">
                            <span class="material-icons">lock_outline</span>
                            <input
                                type="password"
                                name="confirm_password"
                                id="regConfirm"
                                placeholder="Repeat your password"
                                autocomplete="new-password"
                                required
                                minlength="6"
                            >
                            <span class="material-icons toggle-pw" onclick="togglePassword('regConfirm', this)" title="Show/hide">visibility</span>
                        </div>
                    </div>

                    <input type="hidden" name="signup" value="1">
                    <button type="submit" class="btn-submit" id="signupBtn">
                        <span class="material-icons" style="font-size:18px;">person_add</span>
                        Create My Account
                    </button>
                </form>
                <?php else: ?>
                <p style="text-align:center;font-size:14px;color:#15803d;font-weight:600;margin-bottom:8px;">
                    Redirecting to login…
                </p>
                <?php endif; ?>

            </div>

            <div class="modal-footer">
                Already have an account?
                <a href="javascript:void(0);" onclick="switchModal('signupModal','loginModal')">Sign in here</a>
            </div>
        </div>
    </div>

    <script>
    /* ── Modal helpers ──────────────────────────────────────── */
    function openModal(id) {
        document.getElementById(id).style.display = 'block';
        document.body.style.overflow = 'hidden';

        // Clear login fields so browser autofill doesn't show saved email/password
        if (id === 'loginModal') {
            const email = document.getElementById('loginEmail');
            const pass  = document.getElementById('loginPass');
            const msg   = document.getElementById('loginMsg');
            if (email) email.value = '';
            if (pass)  pass.value  = '';
            if (msg) {
                msg.style.display = 'none';
                msg.className = 'alert';
                msg.innerHTML = '';
            }
            // Clear again shortly after — browsers often autofill after the modal opens
            setTimeout(function() {
                if (email) email.value = '';
                if (pass)  pass.value  = '';
            }, 50);
        }
    }
    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
        document.body.style.overflow = '';
    }
    function switchModal(from, to) {
        closeModal(from);
        openModal(to);
    }

    // Close on backdrop click
    window.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal')) {
            closeModal(e.target.id);
        }
    });

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal').forEach(m => {
                if (m.style.display === 'block') closeModal(m.id);
            });
        }
    });

    /* ── Auto-open modal from PHP ──────────────────────────── */
    <?php if ($open_modal === 'login'): ?>
    openModal('loginModal');
    <?php elseif ($open_modal === 'signup'): ?>
    openModal('signupModal');
    <?php endif; ?>

    <?php if ($signup_success): ?>
    // Auto-switch to login after success
    setTimeout(function() {
        switchModal('signupModal', 'loginModal');
    }, 2200);
    <?php endif; ?>

    /* ── Password show/hide toggle ─────────────────────────── */
    function togglePassword(inputId, icon) {
        const input = document.getElementById(inputId);
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        icon.textContent = isHidden ? 'visibility_off' : 'visibility';
    }

    /* ── Password strength meter ───────────────────────────── */
    const regPass = document.getElementById('regPass');
    if (regPass) {
        regPass.addEventListener('input', function() {
            const v = this.value;
            const fill  = document.getElementById('pwFill');
            const label = document.getElementById('pwStrLabel');
            let score = 0;
            if (v.length >= 6)  score++;
            if (v.length >= 10) score++;
            if (/[A-Z]/.test(v)) score++;
            if (/[0-9]/.test(v)) score++;
            if (/[^A-Za-z0-9]/.test(v)) score++;

            const levels = [
                { w: '0%',   bg: '#e2e8f0', text: '' },
                { w: '25%',  bg: '#ef4444', text: 'Weak' },
                { w: '50%',  bg: '#f59e0b', text: 'Fair' },
                { w: '75%',  bg: '#3b82f6', text: 'Good' },
                { w: '100%', bg: '#22c55e', text: 'Strong' },
            ];
            const lvl = v.length === 0 ? levels[0] : levels[Math.min(score, 4)];
            fill.style.width      = lvl.w;
            fill.style.background = lvl.bg;
            label.textContent     = lvl.text;
            label.style.color     = lvl.bg;
        });
    }

    /* ── Login form: Enter key on email jumps to password ──── */
    const loginEmailInput = document.getElementById('loginEmail');
    if (loginEmailInput) {
        loginEmailInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                document.getElementById('loginPass').focus();
            }
        });
    }

    /* ══════════════════════════════════════════════════════════
       STEP 2 — Event Sources, Listeners, and Handlers
       Event Source  → Login button (#loginBtn)
       Event Listener → click
       Event Handler → validate inputs & show message in #loginMsg
    ══════════════════════════════════════════════════════════ */
    function showLoginMsg(type, text) {
        const msg = document.getElementById('loginMsg');
        if (!msg) return;
        msg.style.display = 'flex';
        msg.className = 'alert ' + (type === 'error' ? 'alert-error' : 'alert-success');
        if (type === 'info') {
            msg.className = 'alert';
            msg.style.background = '#eff6ff';
            msg.style.color = '#1a1a2e';
            msg.style.border = '1.5px solid #bfdbfe';
        }
        const icon = type === 'error' ? 'error_outline' : (type === 'info' ? 'hourglass_empty' : 'check_circle');
        msg.innerHTML = '<span class="material-icons">' + icon + '</span>' + text;
    }

    /* Step 2 — Event Handler */
    function handleLoginClick() {
        const email = document.getElementById('loginEmail').value.trim();
        const pass  = document.getElementById('loginPass').value.trim();

        // Empty → display error message
        if (!email || !pass) {
            showLoginMsg('error', 'Email and password cannot be empty.');
            return;
        }

        // Filled → display “Validating credentials…” in the message area
        showLoginMsg('info', 'Validating credentials…');

        // Then submit the form so PHP can check the real credentials
        setTimeout(function() {
            document.getElementById('loginForm').submit();
        }, 800);
    }

    /* Step 2 — Event Source + Listener (click on Login button) */
    const loginBtn = document.getElementById('loginBtn');
    const loginFormContainer = document.getElementById('loginFormContainer');
    if (loginBtn) {
        loginBtn.addEventListener('click', handleLoginClick);
    }

    if (loginFormContainer) {
        // Capturing runs on the way down to the clicked button.
        loginFormContainer.addEventListener('click', function() {
            console.log('Login container: capturing handler');
        }, true);

        // Bubbling runs after the clicked button handler.
        loginFormContainer.addEventListener('click', function() {
            console.log('Login container: bubbling handler');
        });
    }

    /* Enter on password also runs the same handler */
    const loginPassInput = document.getElementById('loginPass');
    if (loginPassInput) {
        loginPassInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                handleLoginClick();
            }
        });
    }

    </script>
</body>
</html>
