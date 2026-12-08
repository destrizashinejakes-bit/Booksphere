<?php
session_start();
include '../db.php';
include '../send_reminder.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'librarian') {
    header("Location: ../login.php");
    exit();
}

$email_results = [];

// ── Send reminder to a single member ─────────────────────────────
if (isset($_POST['send_reminder'])) {
    $to_email   = $_POST['to_email'];
    $to_name    = $_POST['to_name'];
    $book_title = $_POST['book_title'];
    $due_date   = $_POST['due_date'];
    $is_overdue = $_POST['is_overdue'] == '1';

    $result = sendOverdueReminder($to_email, $to_name, $book_title, $due_date, $is_overdue);
    $email_results[] = [
        'name'    => $to_name,
        'success' => $result['success'],
        'message' => $result['message'],
    ];
}

// ── Send reminders to ALL overdue members ────────────────────────
if (isset($_POST['send_all_overdue'])) {
    $all = $conn->query("SELECT t.*, u.fullname, u.email, b.title
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        JOIN books b ON t.book_id = b.book_id
        WHERE t.return_date IS NULL AND t.due_date < CURDATE()");
    while ($r = $all->fetch_assoc()) {
        $result = sendOverdueReminder($r['email'], $r['fullname'], $r['title'], $r['due_date'], true);
        $email_results[] = [
            'name'    => $r['fullname'],
            'success' => $result['success'],
            'message' => $result['message'],
        ];
    }
}

// ── Send reminders to ALL due-tomorrow members ───────────────────
if (isset($_POST['send_all_due_soon'])) {
    $all = $conn->query("SELECT t.*, u.fullname, u.email, b.title
        FROM transactions t
        JOIN users u ON t.user_id = u.user_id
        JOIN books b ON t.book_id = b.book_id
        WHERE t.return_date IS NULL AND t.due_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)");
    while ($r = $all->fetch_assoc()) {
        $result = sendOverdueReminder($r['email'], $r['fullname'], $r['title'], $r['due_date'], false);
        $email_results[] = [
            'name'    => $r['fullname'],
            'success' => $result['success'],
            'message' => $result['message'],
        ];
    }
}

// ── Pagination setup ─────────────────────────────────────────────
$items_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page);
$offset = ($current_page - 1) * $items_per_page;

// Count total overdue
$count_result = $conn->query("SELECT COUNT(*) as total FROM transactions t 
    JOIN users u ON t.user_id = u.user_id 
    JOIN books b ON t.book_id = b.book_id 
    WHERE t.return_date IS NULL AND t.due_date < CURDATE()");
$total_items = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_items / $items_per_page);

$overdue = $conn->query("SELECT t.*, u.fullname, u.user_id, u.email, u.is_on_hold, u.hold_until, b.title 
    FROM transactions t 
    JOIN users u ON t.user_id = u.user_id 
    JOIN books b ON t.book_id = b.book_id 
    WHERE t.return_date IS NULL AND t.due_date < CURDATE()
    ORDER BY t.due_date ASC
    LIMIT $items_per_page OFFSET $offset");

// Due tomorrow
$due_soon = $conn->query("SELECT t.*, u.fullname, u.user_id, u.email, b.title
    FROM transactions t
    JOIN users u ON t.user_id = u.user_id
    JOIN books b ON t.book_id = b.book_id
    WHERE t.return_date IS NULL AND t.due_date = DATE_ADD(CURDATE(), INTERVAL 1 DAY)
    ORDER BY u.fullname ASC");
$due_soon_count = $due_soon->num_rows;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Overdue Books - BooksPhere</title>
    <link rel="stylesheet" href="../librarian/style.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" />
    <style>
        .btn-email {
            background: #4e6ef2;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: background .2s;
        }
        .btn-email:hover { background: #3a55d4; }
        .btn-email-warn {
            background: #f59e0b;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: background .2s;
        }
        .btn-email-warn:hover { background: #d97706; }
        .btn-email-all {
            background: #c62828;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background .2s;
        }
        .btn-email-all:hover { background: #b71c1c; }
        .btn-email-all-warn {
            background: #f59e0b;
            color: #fff;
            border: none;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background .2s;
        }
        .btn-email-all-warn:hover { background: #d97706; }
        .section-label {
            font-size: 13px;
            font-weight: 700;
            color: #64748b;
            margin: 24px 0 10px;
            text-transform: uppercase;
            letter-spacing: .5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .email-result-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 18px;
            margin-bottom: 18px;
            font-size: 13px;
        }
        .email-result-box .result-row {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 0;
        }
        .result-ok  { color: #15803d; font-weight: 600; }
        .result-err { color: #be123c; font-weight: 600; }
    </style>
</head>
<body class="dashboard-page">

    <div class="titlebar">
        <div class="dots">
            <span class="dot-red"></span>
            <span class="dot-yellow"></span>
            <span class="dot-green"></span>
        </div>
        <span class="title"> BooksPhere Library System</span>
    </div>

    <div class="app-shell">

        <div class="sidebar">
            <div class="logo"><span class="material-symbols-outlined">menu_book</span> BooksPhere</div>
            <nav>
                <a href="dashboard.php"><span class="material-symbols-outlined">dashboard</span> Dashboard</a>
                <a href="books.php"><span class="material-symbols-outlined">book</span> Books</a>
                <a href="transactions.php"><span class="material-symbols-outlined">sync_alt</span> Transactions</a>
                <a href="overdue.php" class="active"><span class="material-symbols-outlined">warning</span> Overdue</a>
                <a href="maintenance.php"><span class="material-symbols-outlined">build</span> Maintenance</a>
            </nav>
            <div class="sidebar-footer">
                <div class="sidebar-user"><span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;">person</span> <?= $_SESSION['fullname'] ?></div>
                <form method="POST" action="../logout.php">
                    <button type="submit"><span class="material-symbols-outlined">logout</span> Logout</button>
                </form>
            </div>
        </div>

        <div class="main-content">
            <div class="page-header">
                <div>
                    <div class="page-title">Overdue Books</div>
                    <div class="page-subtitle">Members with unreturned books past their due date.</div>
                </div>
            </div>

            <?php if (!empty($email_results)): ?>
            <div class="email-result-box">
                <strong style="display:block;margin-bottom:8px;">
                    <span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;">mail</span>
                    Email Reminder Results
                </strong>
                <?php foreach ($email_results as $r): ?>
                    <div class="result-row">
                        <?php if ($r['success']): ?>
                            <span class="material-symbols-outlined" style="font-size:16px;color:#15803d;">check_circle</span>
                            <span class="result-ok"><?= htmlspecialchars($r['name']) ?></span>
                            <span style="color:#64748b;">— Email sent successfully.</span>
                        <?php else: ?>
                            <span class="material-symbols-outlined" style="font-size:16px;color:#be123c;">error</span>
                            <span class="result-err"><?= htmlspecialchars($r['name']) ?></span>
                            <span style="color:#be123c;">— Failed: <?= htmlspecialchars($r['message']) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- ── DUE TOMORROW SECTION ───────────────────────────── -->
            <?php if ($due_soon_count > 0): ?>
            <div class="section-label">
                <span class="material-symbols-outlined" style="color:#f59e0b;">schedule</span>
                Due Tomorrow — <?= $due_soon_count ?> member(s)
                <form method="POST" style="margin-left:auto;">
                    <button type="submit" name="send_all_due_soon" class="btn-email-all-warn">
                        <span class="material-symbols-outlined" style="font-size:16px;">mail</span>
                        Send All Reminders
                    </button>
                </form>
            </div>
            <div class="table-wrapper" style="margin-bottom:28px;">
                <table>
                    <thead>
                        <tr>
                            <th>Member</th><th>Book</th><th>Due Date</th><th>Email</th><th>Remind</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $due_soon->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['fullname']) ?></td>
                            <td><?= htmlspecialchars($row['title']) ?></td>
                            <td><span class="badge" style="background:#fef3c7;color:#d97706;border:1px solid #fde68a;"><?= $row['due_date'] ?></span></td>
                            <td style="font-size:12px;color:#64748b;"><?= htmlspecialchars($row['email']) ?></td>
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="to_email"   value="<?= htmlspecialchars($row['email']) ?>">
                                    <input type="hidden" name="to_name"    value="<?= htmlspecialchars($row['fullname']) ?>">
                                    <input type="hidden" name="book_title" value="<?= htmlspecialchars($row['title']) ?>">
                                    <input type="hidden" name="due_date"   value="<?= $row['due_date'] ?>">
                                    <input type="hidden" name="is_overdue" value="0">
                                    <button type="submit" name="send_reminder" class="btn-email-warn">
                                        <span class="material-symbols-outlined" style="font-size:14px;">mail</span> Remind
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <!-- ── OVERDUE SECTION ────────────────────────────────── -->
            <div class="section-label">
                <span class="material-symbols-outlined" style="color:#c62828;">warning</span>
                Overdue — <?= $total_items ?> record(s)
                <?php if ($total_items > 0): ?>
                <form method="POST" style="margin-left:auto;">
                    <button type="submit" name="send_all_overdue" class="btn-email-all">
                        <span class="material-symbols-outlined" style="font-size:16px;">mail</span>
                        Send All Overdue Notices
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Member</th><th>Book</th><th>Borrow Date</th>
                            <th>Due Date</th><th>Days Overdue</th>
                            <th>Account Status</th><th>Notify</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($overdue->num_rows == 0): ?>
                            <tr><td colspan="7"><div class="empty-state"><div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;color:#4caf50;">check_circle</span></div><p>No overdue books!</p></div></td></tr>
                        <?php else: ?>
                        <?php while ($row = $overdue->fetch_assoc()):
                            $days = (strtotime(date('Y-m-d')) - strtotime($row['due_date'])) / (60*60*24);
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($row['fullname']) ?></td>
                            <td><?= htmlspecialchars($row['title']) ?></td>
                            <td><?= $row['borrow_date'] ?></td>
                            <td><span class="badge badge-overdue"><?= $row['due_date'] ?></span></td>
                            <td><strong style="color:#c62828;"><?= (int)$days ?> days</strong></td>
                            <td>
                                <?php if ($row['is_on_hold'] == 1): ?>
                                    <span class="badge badge-hold">On Hold until <?= $row['hold_until'] ?></span>
                                <?php else: ?>
                                    <span class="badge badge-available">Active</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="to_email"   value="<?= htmlspecialchars($row['email']) ?>">
                                    <input type="hidden" name="to_name"    value="<?= htmlspecialchars($row['fullname']) ?>">
                                    <input type="hidden" name="book_title" value="<?= htmlspecialchars($row['title']) ?>">
                                    <input type="hidden" name="due_date"   value="<?= $row['due_date'] ?>">
                                    <input type="hidden" name="is_overdue" value="1">
                                    <button type="submit" name="send_reminder" class="btn-email">
                                        <span class="material-symbols-outlined" style="font-size:14px;">mail</span> Notify
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                    <a href="?page=<?= $current_page - 1 ?>" class="page-btn"><span class="page-arrow">&#8249;</span></a>
                <?php else: ?>
                    <span class="page-btn disabled"><span class="page-arrow">&#8249;</span></span>
                <?php endif; ?>

                <div class="page-numbers">
                    <?php
                    $range = 2;
                    for ($i = 1; $i <= $total_pages; $i++) {
                        if ($i == 1 || $i == $total_pages || ($i >= $current_page - $range && $i <= $current_page + $range)) {
                            if ($i == $current_page) echo '<span class="page-number active">' . $i . '</span>';
                            else echo '<a href="?page=' . $i . '" class="page-number">' . $i . '</a>';
                        } elseif ($i == $current_page - $range - 1 || $i == $current_page + $range + 1) {
                            echo '<span class="page-ellipsis">...</span>';
                        }
                    }
                    ?>
                </div>

                <?php if ($current_page < $total_pages): ?>
                    <a href="?page=<?= $current_page + 1 ?>" class="page-btn"><span class="page-arrow">&#8250;</span></a>
                <?php else: ?>
                    <span class="page-btn disabled"><span class="page-arrow">&#8250;</span></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        window.onclick=function(e){if(e.target.classList.contains('modal'))e.target.style.display='none';}
    </script>
</body>
</html>
