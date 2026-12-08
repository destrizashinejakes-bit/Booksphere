<?php
session_start();
include '../db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'librarian') {
    header("Location: ../login.php");
    exit();
}

if (isset($_POST['borrow_book'])) {
    $user_id = $_POST['user_id'];
    $book_id = $_POST['book_id'];
    $borrow_date = $_POST['borrow_date'];
    $due_date = $_POST['due_date'];

    $user = $conn->query("SELECT * FROM users WHERE user_id='$user_id'")->fetch_assoc();
    if ($user['is_on_hold'] == 1 && strtotime(date('Y-m-d')) <= strtotime($user['hold_until'])) {
        $borrow_error = "Account is on hold until " . $user['hold_until'];
    } else {
        // Add current time to borrow_date
        $borrow_datetime = $borrow_date . ' ' . date('H:i:s');
        $conn->query("INSERT INTO transactions (user_id, book_id, borrow_date, due_date) 
                      VALUES ('$user_id', '$book_id', '$borrow_datetime', '$due_date')");
        $conn->query("UPDATE books SET status='borrowed' WHERE book_id='$book_id'");
    }
}

if (isset($_POST['return_book'])) {
    $transaction_id = $_POST['transaction_id'];
    $user_id = $_POST['user_id'];
    $book_id = $_POST['book_id'];
    $return_datetime = date('Y-m-d H:i:s');

    $trans = $conn->query("SELECT * FROM transactions WHERE transaction_id='$transaction_id'")->fetch_assoc();
    $conn->query("UPDATE transactions SET return_date='$return_datetime' WHERE transaction_id='$transaction_id'");
    $conn->query("UPDATE books SET status='available' WHERE book_id='$book_id'");

    if (strtotime($return_datetime) > strtotime($trans['due_date'])) {
        $hold_until = date('Y-m-d', strtotime('+1 week'));
        $conn->query("UPDATE users SET is_on_hold=1, hold_until='$hold_until' WHERE user_id='$user_id'");
    }
}

$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';

// Pagination setup
$items_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page);
$offset = ($current_page - 1) * $items_per_page;

// Build base WHERE clause
$where = "WHERE 1=1";
if (!empty($search)) $where .= " AND (u.fullname LIKE '%$search%' OR b.title LIKE '%$search%')";
if ($filter_status == 'active')    $where .= " AND t.return_date IS NULL AND t.due_date >= CURDATE()";
elseif ($filter_status == 'returned') $where .= " AND t.return_date IS NOT NULL";
elseif ($filter_status == 'overdue')  $where .= " AND t.return_date IS NULL AND t.due_date < CURDATE()";

// Count total
$count_result = $conn->query("SELECT COUNT(*) as total FROM transactions t 
    JOIN users u ON t.user_id = u.user_id 
    JOIN books b ON t.book_id = b.book_id $where");
$total_items = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_items / $items_per_page);

$transactions = $conn->query("SELECT t.*, u.fullname, u.user_id as uid, u.is_on_hold, u.hold_until, b.title 
    FROM transactions t 
    JOIN users u ON t.user_id = u.user_id 
    JOIN books b ON t.book_id = b.book_id 
    $where
    ORDER BY t.borrow_date DESC
    LIMIT $items_per_page OFFSET $offset");

$available_books = $conn->query("SELECT * FROM books WHERE status='available'");
$members = $conn->query("SELECT * FROM users WHERE role='member'");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"> BooksPhere
    <title>Transactions -  BooksPhere</title>
    <link rel="stylesheet" href="../librarian/style.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" />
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
                <a href="transactions.php" class="active"><span class="material-symbols-outlined">sync_alt</span> Transactions</a>
                <a href="overdue.php"><span class="material-symbols-outlined">warning</span> Overdue</a>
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
                    <div class="page-title">Transactions</div>
                    <div class="page-subtitle">Manage book borrowing and return records.</div>
                </div>
                <button class="btn-add" onclick="document.getElementById('borrowModal').style.display='block'"><span class="material-symbols-outlined">add</span></button>
            </div>

            <?php if (isset($borrow_error)): ?>
                <div class="alert alert-error"><?= $borrow_error ?></div>
            <?php endif; ?>

            <form method="GET" class="filter-bar">
                <input type="text" name="search" placeholder="Search by member or book..." value="<?= htmlspecialchars($search) ?>">
                <select name="filter_status">
                    <option value="">-- All Status --</option>
                    <option value="active"    <?= $filter_status=='active'   ?'selected':'' ?>>Active</option>
                    <option value="returned"  <?= $filter_status=='returned' ?'selected':'' ?>>Returned</option>
                    <option value="overdue"   <?= $filter_status=='overdue'  ?'selected':'' ?>>Overdue</option>
                </select>
                <button type="submit" class="btn-search">Search</button>
                <a href="transactions.php"><button type="button" class="btn-reset">Reset</button></a>
            </form>

            <p class="total-results">Total Results: <strong><?= $total_items ?></strong> | Showing <strong><?= $total_items > 0 ? min($offset + 1, $total_items) : 0 ?>-<?= min($offset + $items_per_page, $total_items) ?></strong></p>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Trans ID</th><th>Member</th><th>Book</th>
                            <th>Borrow Date</th><th>Due Date</th><th>Return Date</th>
                            <th>Status</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($transactions->num_rows == 0): ?>
                            <tr><td colspan="8"><div class="empty-state"><div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;color:#ccc;">receipt_long</span></div><p>No transactions found.</p></div></td></tr>
                        <?php else: ?>
                        <?php while ($row = $transactions->fetch_assoc()):
                            $today = date('Y-m-d');
                            $is_returned = $row['return_date'] != null;
                            $is_overdue = !$is_returned && $today > $row['due_date'];
                            $status_class = $is_returned ? 'returned' : ($is_overdue ? 'overdue' : 'active');
                            $status_text  = $is_returned ? 'Returned' : ($is_overdue ? 'Overdue' : 'Active');
                        ?>
                        <tr>
                            <td><?= $row['transaction_id'] ?></td>
                            <td><?= $row['fullname'] ?></td>
                            <td><?= $row['title'] ?></td>
                            <td><?= $row['borrow_date'] ?></td>
                            <td><?= $row['due_date'] ?></td>
                            <td><?= $row['return_date'] ?? '—' ?></td>
                            <td><span class="badge badge-<?= $status_class ?>"><?= $status_text ?></span></td>
                            <td>
                                <?php if (!$is_returned): ?>
                                    <button class="btn-edit" onclick="openReturn('<?= $row['transaction_id'] ?>','<?= $row['user_id'] ?>','<?= $row['book_id'] ?>','<?= addslashes($row['title']) ?>','<?= addslashes($row['fullname']) ?>')">Return</button>
                                <?php else: ?>
                                    &mdash;
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php
                $query_params = [];
                if (!empty($search)) $query_params[] = 'search=' . urlencode($search);
                if (!empty($filter_status)) $query_params[] = 'filter_status=' . urlencode($filter_status);
                $qs = !empty($query_params) ? '&' . implode('&', $query_params) : '';
                ?>

                <?php if ($current_page > 1): ?>
                    <a href="?page=<?= $current_page - 1 ?><?= $qs ?>" class="page-btn"><span class="page-arrow">&#8249;</span></a>
                <?php else: ?>
                    <span class="page-btn disabled"><span class="page-arrow">&#8249;</span></span>
                <?php endif; ?>

                <div class="page-numbers">
                    <?php
                    $range = 2;
                    for ($i = 1; $i <= $total_pages; $i++) {
                        if ($i == 1 || $i == $total_pages || ($i >= $current_page - $range && $i <= $current_page + $range)) {
                            if ($i == $current_page) echo '<span class="page-number active">' . $i . '</span>';
                            else echo '<a href="?page=' . $i . $qs . '" class="page-number">' . $i . '</a>';
                        } elseif ($i == $current_page - $range - 1 || $i == $current_page + $range + 1) {
                            echo '<span class="page-ellipsis">...</span>';
                        }
                    }
                    ?>
                </div>

                <?php if ($current_page < $total_pages): ?>
                    <a href="?page=<?= $current_page + 1 ?><?= $qs ?>" class="page-btn"><span class="page-arrow">&#8250;</span></a>
                <?php else: ?>
                    <span class="page-btn disabled"><span class="page-arrow">&#8250;</span></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- BORROW MODAL -->
    <div id="borrowModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="document.getElementById('borrowModal').style.display='none'"><span class="material-symbols-outlined">close</span></button>
            <h3>Borrow Book</h3>
            <form method="POST">
                <div class="form-group">
                    <label>Member</label>
                    <select name="user_id" required>
                        <option value="">-- Select Member --</option>
                        <?php while ($m = $members->fetch_assoc()): ?>
                            <option value="<?= $m['user_id'] ?>"><?= $m['fullname'] ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Book</label>
                    <select name="book_id" required>
                        <option value="">-- Select Book --</option>
                        <?php while ($b = $available_books->fetch_assoc()): ?>
                            <option value="<?= $b['book_id'] ?>"><?= $b['title'] ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group"><label>Borrow Date</label><input type="date" name="borrow_date" required></div>
                <div class="form-group"><label>Due Date</label><input type="date" name="due_date" required></div>
                <button type="submit" name="borrow_book" class="btn-save">Confirm Borrow</button>
                <button type="button" class="btn-cancel" onclick="document.getElementById('borrowModal').style.display='none'">Cancel</button>
            </form>
        </div>
    </div>

    <!-- RETURN MODAL -->
    <div id="returnModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="document.getElementById('returnModal').style.display='none'"><span class="material-symbols-outlined">close</span></button>
            <h3>Return Book</h3>
            <p style="margin-bottom:8px;">Member: <strong><span id="return_member"></span></strong></p>
            <p style="margin-bottom:8px;">Book: <strong><span id="return_book_title"></span></strong></p>
            <p style="margin-bottom:20px;">Return Date: <strong><?= date('Y-m-d') ?></strong></p>
            <form method="POST">
                <input type="hidden" name="transaction_id" id="return_transaction_id">
                <input type="hidden" name="user_id" id="return_user_id">
                <input type="hidden" name="book_id" id="return_book_id">
                <button type="submit" name="return_book" class="btn-save">Confirm Return</button>
                <button type="button" class="btn-cancel" onclick="document.getElementById('returnModal').style.display='none'">Cancel</button>
            </form>
        </div>
    </div>

    <script>
        function openReturn(tid,uid,bid,title,member){
            document.getElementById('return_transaction_id').value=tid;
            document.getElementById('return_user_id').value=uid;
            document.getElementById('return_book_id').value=bid;
            document.getElementById('return_book_title').innerText=title;
            document.getElementById('return_member').innerText=member;
            document.getElementById('returnModal').style.display='block';
        }
        window.onclick=function(e){if(e.target.classList.contains('modal'))e.target.style.display='none';}
    </script>
</body>
</html>


