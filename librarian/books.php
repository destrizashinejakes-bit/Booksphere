<?php
session_start();
include '../db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'librarian') {
    header("Location: ../login.php");
    exit();
}

$success_msg = "";
$error_msg = "";

if (isset($_POST['add_book'])) {
    $book_id = $_POST['book_id'];
    $title = $_POST['title'];
    $author = $_POST['author'];
    $category = $_POST['category'];
    $stock = (int)$_POST['stock'];
    
    // Check if book_id already exists
    $check = $conn->query("SELECT book_id FROM books WHERE book_id='$book_id'");
    if ($check->num_rows > 0) {
        $error_msg = "Book ID already exists!";
    } else {
        if ($conn->query("INSERT INTO books (book_id, title, author, category, status, stock) 
                      VALUES ('$book_id', '$title', '$author', '$category', 'available', '$stock')")) {
            $success_msg = "Book added successfully!";
        } else {
            $error_msg = "Error adding book: " . $conn->error;
        }
    }
}

if (isset($_POST['update_book'])) {
    $book_id = $_POST['book_id'];
    $title = $_POST['title'];
    $author = $_POST['author'];
    $category = $_POST['category'];
    $stock = (int)$_POST['stock'];
    
    if ($conn->query("UPDATE books SET title='$title', author='$author', 
                  category='$category', stock='$stock' 
                  WHERE book_id='$book_id'")) {
        $success_msg = "Book updated successfully!";
    } else {
        $error_msg = "Error updating book: " . $conn->error;
    }
}

if (isset($_POST['delete_book'])) {
    $book_id = $_POST['book_id'];
    $conn->query("SET FOREIGN_KEY_CHECKS=0");
    $conn->query("DELETE FROM maintenance_log WHERE book_id='$book_id'");
    $conn->query("DELETE FROM transactions WHERE book_id='$book_id'");
    
    if ($conn->query("DELETE FROM books WHERE book_id='$book_id'")) {
        $success_msg = "Book deleted successfully!";
    } else {
        $error_msg = "Error deleting book: " . $conn->error;
    }
    $conn->query("SET FOREIGN_KEY_CHECKS=1");
}

$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_category = isset($_GET['filter_category']) ? $_GET['filter_category'] : '';

// Pagination setup
$items_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page); // Ensure page is at least 1
$offset = ($current_page - 1) * $items_per_page;

// Build query
$query = "SELECT b.*,
            b.stock,
            (b.stock - IFNULL(
                (SELECT COUNT(*) FROM transactions t 
                 WHERE t.book_id = b.book_id AND t.return_date IS NULL), 0
            )) AS available_stock
          FROM books b WHERE 1=1";

if (!empty($search)) $query .= " AND (b.title LIKE '%$search%' OR b.author LIKE '%$search%')";
if (!empty($filter_category)) $query .= " AND b.category LIKE '%$filter_category%'";

// Get total count for pagination
$count_query = "SELECT COUNT(*) as total FROM books b WHERE 1=1";
if (!empty($search)) $count_query .= " AND (b.title LIKE '%$search%' OR b.author LIKE '%$search%')";
if (!empty($filter_category)) $count_query .= " AND b.category LIKE '%$filter_category%'";

$count_result = $conn->query($count_query);
$total_items = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_items / $items_per_page);

// Add limit and offset to main query
$query .= " ORDER BY b.book_id DESC LIMIT $items_per_page OFFSET $offset";

$books = $conn->query($query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Books - BooksPhere</title>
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
                <a href="books.php" class="active"><span class="material-symbols-outlined">book</span> Books</a>
                <a href="transactions.php"><span class="material-symbols-outlined">sync_alt</span> Transactions</a>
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
                    <div class="page-title">Manage Books</div>
                    <div class="page-subtitle">Add, edit, or remove books from the library collection.</div>
                </div>
                <button class="btn-add" onclick="document.getElementById('addModal').style.display='block'"><span class="material-symbols-outlined">add</span></button>
            </div>

            <?php if ($success_msg): ?>
                <div class="alert alert-success">
                    <span class="material-symbols-outlined">check_circle</span>
                    <span><?= htmlspecialchars($success_msg) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error_msg): ?>
                <div class="alert alert-error">
                    <span class="material-symbols-outlined">error</span>
                    <span><?= htmlspecialchars($error_msg) ?></span>
                </div>
            <?php endif; ?>

            <form method="GET" class="filter-bar">
                <input type="text" name="search" placeholder="Search by title or author..." value="<?= htmlspecialchars($search) ?>">
                <select name="filter_category">
                    <option value="">-- All Categories --</option>
                    <?php 
                    $cats = $conn->query("SELECT DISTINCT category FROM books WHERE category IS NOT NULL AND category != ''");
                    while ($cat = $cats->fetch_assoc()): ?>
                        <option value="<?= $cat['category'] ?>" <?= $filter_category==$cat['category']?'selected':'' ?>><?= $cat['category'] ?></option>
                    <?php endwhile; ?>
                </select>
                <button type="submit" class="btn-search">Search</button>
                <a href="books.php"><button type="button" class="btn-reset">Reset</button></a>
            </form>

            <p class="total-results">Total Results: <strong><?= $total_items ?></strong> | Showing <strong><?= min($offset + 1, $total_items) ?>-<?= min($offset + $items_per_page, $total_items) ?></strong></p>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Book ID</th><th>Title</th><th>Author</th><th>Category</th>
                            <th>Stock</th><th>Available</th><th>Notes</th><th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($books->num_rows == 0): ?>
                            <tr><td colspan="8"><div class="empty-state"><div class="empty-icon"><span class="material-symbols-outlined" style="font-size:48px;color:#ccc;">inbox</span></div><p>No books found.</p></div></td></tr>
                        <?php else: ?>
                        <?php while ($row = $books->fetch_assoc()):
                            $avail = max(0, (int)$row['available_stock']);
                            $stock = (int)$row['stock'];
                            if ($avail == 0) { $sc = 'stock-out'; $sl = 'Out of Stock'; }
                            elseif ($avail <= 2) { $sc = 'stock-low'; $sl = $avail.' left'; }
                            else { $sc = 'stock-ok'; $sl = $avail.' available'; }
                        ?>
                        <tr>
                            <td><?= $row['book_id'] ?></td>
                            <td><?= $row['title'] ?></td>
                            <td><?= $row['author'] ?></td>
                            <td><?= $row['category'] ?></td>
                            <td style="text-align:center;font-weight:600;"><?= $stock ?></td>
                            <td><span class="stock-badge <?= $sc ?>"><?= $sl ?></span></td>
                            <td>
                                <?php
                                $borrowed_count = $stock - $avail;
                                if ($borrowed_count > 0):
                                ?>
                                    <span style="color:#c47f00;font-size:13px;">
                                        <span class="material-symbols-outlined" style="font-size:14px;vertical-align:middle;">book</span>
                                        <?= $borrowed_count ?> cop<?= $borrowed_count == 1 ? 'y' : 'ies' ?> borrowed
                                    </span>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:13px;">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn-edit" onclick="openEdit('<?= $row['book_id'] ?>','<?= addslashes($row['title']) ?>','<?= addslashes($row['author']) ?>','<?= addslashes($row['category']) ?>','<?= $stock ?>')"><span class="material-symbols-outlined">edit</span></button>
                                <button class="btn-delete" onclick="openDelete('<?= $row['book_id'] ?>','<?= addslashes($row['title']) ?>')"><span class="material-symbols-outlined">delete</span></button>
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
                if (!empty($filter_category)) $query_params[] = 'filter_category=' . urlencode($filter_category);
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
                            if ($i == $current_page) {
                                echo '<span class="page-number active">' . $i . '</span>';
                            } else {
                                echo '<a href="?page=' . $i . $qs . '" class="page-number">' . $i . '</a>';
                            }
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

    <!-- ADD MODAL -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="document.getElementById('addModal').style.display='none'"><span class="material-symbols-outlined">close</span></button>
            <h3>Add Book</h3>
            <form method="POST" id="addBookForm">
                <div class="form-group"><label>Book ID</label><input type="number" name="book_id" required></div>
                <div class="form-group"><label>Title</label><input type="text" name="title" required></div>
                <div class="form-group"><label>Author</label><input type="text" name="author" required></div>
                <div class="form-group"><label>Category</label><input type="text" name="category"></div>
                <div class="form-group"><label>Total Stock (copies)</label><input type="number" name="stock" min="1" value="1" required></div>
                <button type="submit" name="add_book" class="btn-save">Save Book</button>
                <button type="button" class="btn-cancel" onclick="document.getElementById('addModal').style.display='none'">Cancel</button>
            </form>

            <!-- Activity 3 Event Flow Panel — appears after Save Book is clicked -->
            <div id="act3-panel" style="display:none;margin-top:16px;border:1.5px solid #6366f1;border-radius:12px;overflow:hidden;font-size:12px;background:#f8f9ff;">
                <div style="background:linear-gradient(135deg,#1a1a2e,#4e6ef2);color:#fff;padding:10px 16px;font-weight:700;font-size:12px;letter-spacing:.5px;">
                    ⚡ Activity 3 — Event Flow: book:added → Multiple Handlers
                </div>
                <div id="act3-event-data" style="padding:8px 14px;background:#eef0ff;border-bottom:1px solid #c7d2fe;font-size:11px;color:#3730a3;line-height:1.7;">
                    Waiting for event data...
                </div>
                <div class="act3-row" id="act3-h1" style="display:flex;align-items:center;gap:10px;padding:8px 14px;border-bottom:1px solid #e8ecff;">
                    <div style="width:24px;height:24px;border-radius:50%;background:#22c55e;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;flex-shrink:0;">1</div>
                    <div style="flex:1;">
                        <div style="font-weight:600;color:#1e293b;">handleSaveConfirmation</div>
                        <div style="color:#64748b;font-size:11px;">Confirms book was saved to database</div>
                    </div>
                    <div class="act3-status" style="font-size:11px;font-weight:700;color:#94a3b8;min-width:80px;text-align:right;">Pending...</div>
                </div>
                <div class="act3-row" id="act3-h2" style="display:flex;align-items:center;gap:10px;padding:8px 14px;border-bottom:1px solid #e8ecff;">
                    <div style="width:24px;height:24px;border-radius:50%;background:#3b82f6;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;flex-shrink:0;">2</div>
                    <div style="flex:1;">
                        <div style="font-weight:600;color:#1e293b;">handleUpdateBookTable</div>
                        <div style="color:#64748b;font-size:11px;">Refreshes the books table UI</div>
                    </div>
                    <div class="act3-status" style="font-size:11px;font-weight:700;color:#94a3b8;min-width:80px;text-align:right;">Pending...</div>
                </div>
                <div class="act3-row" id="act3-h3" style="display:flex;align-items:center;gap:10px;padding:8px 14px;border-bottom:1px solid #e8ecff;">
                    <div style="width:24px;height:24px;border-radius:50%;background:#f59e0b;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#fff;flex-shrink:0;">3</div>
                    <div style="flex:1;">
                        <div style="font-weight:600;color:#1e293b;">handleAuditLog</div>
                        <div style="color:#64748b;font-size:11px;">Records who added the book &amp; timestamp</div>
                    </div>
                    <div class="act3-status" style="font-size:11px;font-weight:700;color:#94a3b8;min-width:80px;text-align:right;">Pending...</div>
                </div>
                <div class="act3-row" id="act3-lambda" style="display:flex;align-items:center;gap:10px;padding:8px 14px;">
                    <div style="width:24px;height:24px;border-radius:50%;background:#a855f7;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;color:#fff;flex-shrink:0;">λ</div>
                    <div style="flex:1;">
                        <div style="font-weight:600;color:#1e293b;">(data) =&gt; { ... } <span style="font-size:10px;background:#e9d5ff;color:#7c3aed;padding:1px 6px;border-radius:4px;margin-left:4px;">Lambda</span></div>
                        <div style="color:#64748b;font-size:11px;">Anonymous arrow function — detects new book</div>
                    </div>
                    <div class="act3-status" style="font-size:11px;font-weight:700;color:#94a3b8;min-width:80px;text-align:right;">Pending...</div>
                </div>
            </div>

        </div>
    </div>

    <!-- EDIT MODAL -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="document.getElementById('editModal').style.display='none'"><span class="material-symbols-outlined">close</span></button>
            <h3>Edit Book</h3>
            <form method="POST">
                <input type="hidden" name="book_id" id="edit_book_id">
                <div class="form-group"><label>Title</label><input type="text" name="title" id="edit_title" required></div>
                <div class="form-group"><label>Author</label><input type="text" name="author" id="edit_author" required></div>
                <div class="form-group"><label>Category</label><input type="text" name="category" id="edit_category"></div>
                <div class="form-group"><label>Total Stock (copies)</label><input type="number" name="stock" id="edit_stock" min="1" required></div>
                <button type="submit" name="update_book" class="btn-save">Update Book</button>
                <button type="button" class="btn-cancel" onclick="document.getElementById('editModal').style.display='none'">Cancel</button>
            </form>
        </div>
    </div>

    <!-- DELETE MODAL -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <button class="modal-close" onclick="document.getElementById('deleteModal').style.display='none'"><span class="material-symbols-outlined">close</span></button>
            <h3>Delete Book</h3>
            <p class="delete-warning">Are you sure you want to delete "<span id="delete_title"></span>"?</p>
            <p style="color:#888;font-size:13px;margin-bottom:15px;"><span class="material-symbols-outlined" style="font-size:16px;vertical-align:middle;color:#c62828;">warning</span> This will also delete all related transaction and maintenance records.</p>
            <form method="POST">
                <input type="hidden" name="book_id" id="delete_book_id">
                <button type="submit" name="delete_book" class="btn-save" style="background:#c62828;">Confirm Delete</button>
                <button type="button" class="btn-cancel" onclick="document.getElementById('deleteModal').style.display='none'">Cancel</button>
            </form>
        </div>
    </div>

    <script>
        function openEdit(id,title,author,category,stock){
            document.getElementById('edit_book_id').value=id;
            document.getElementById('edit_title').value=title;
            document.getElementById('edit_author').value=author;
            document.getElementById('edit_category').value=category;
            document.getElementById('edit_stock').value=stock;
            document.getElementById('editModal').style.display='block';
        }
        function openDelete(id,title){
            document.getElementById('delete_book_id').value=id;
            document.getElementById('delete_title').innerText=title;
            document.getElementById('deleteModal').style.display='block';
        }
        window.onclick=function(e){if(e.target.classList.contains('modal'))e.target.style.display='none';}

        // Auto-hide alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(function(alert) {
                setTimeout(function() {
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(function() { alert.style.display = 'none'; }, 300);
                }, 5000);
            });
        });

        /* ================================================================
           ACTIVITY 3 — DELEGATES & EVENTS
           BookSphere Library Management System
           Event:   book:added  (triggered when librarian adds a new book)
           Action:  Librarian clicks "Save Book" in the Add Book form
        ================================================================ */

        /* ── DELEGATE ──────────────────────────────────────────────────
           A delegate is a reference that holds a list of handlers.
           When the event fires, ALL registered handlers are called.
           In JavaScript, we use an array as our delegate container.
        ──────────────────────────────────────────────────────────────── */
        const BookEventDelegate = []; // ← the delegate (handler list)

        /* ── HANDLER 1: Validate & Confirm Save ──────────────────────
           Named function — shows success confirmation in the UI
        ──────────────────────────────────────────────────────────────── */
        function handleSaveConfirmation(data) {
            console.log('%cHandler 1: Book Save Confirmation', 'color:#22c55e;font-weight:bold;font-size:12px;');
            console.log('  ✔ Book record saved to database — books table');
            console.log('  ✔ Title  : ' + data.title);
            console.log('  ✔ BookID : ' + data.bookId + ' | Stock: ' + data.stock + ' copies');
            console.log('');

            // Update the event flow panel — Handler 1 row
            const row = document.getElementById('act3-h1');
            if (row) {
                row.classList.add('handler-done');
                row.querySelector('.act3-status').textContent = '✔ Executed';
            }
        }

        /* ── HANDLER 2: Update Book Table UI ─────────────────────────
           Named function — logs the UI table refresh action
        ──────────────────────────────────────────────────────────────── */
        function handleUpdateBookTable(data) {
            console.log('%cHandler 2: Book Table UI Updated', 'color:#3b82f6;font-weight:bold;font-size:12px;');
            console.log('  ✔ Books list refreshed with new entry');
            console.log('  ✔ Title    : ' + data.title + ' by ' + data.author);
            console.log('  ✔ Category : ' + data.category + ' | Status: ' + data.status);
            console.log('');

            const row = document.getElementById('act3-h2');
            if (row) {
                row.classList.add('handler-done');
                row.querySelector('.act3-status').textContent = '✔ Executed';
            }
        }

        /* ── HANDLER 3: Audit Log ────────────────────────────────────
           Named function — logs who added the book and when
        ──────────────────────────────────────────────────────────────── */
        function handleAuditLog(data) {
            console.log('%cHandler 3: Audit Log Recorded', 'color:#f59e0b;font-weight:bold;font-size:12px;');
            console.log('  ✔ Action     : ADD BOOK');
            console.log('  ✔ Performed  : ' + data.addedBy);
            console.log('  ✔ Timestamp  : ' + data.timestamp);
            console.log('  ✔ Book ID    : ' + data.bookId + ' — "' + data.title + '"');
            console.log('');

            const row = document.getElementById('act3-h3');
            if (row) {
                row.classList.add('handler-done');
                row.querySelector('.act3-status').textContent = '✔ Executed';
            }
        }

        /* ── Register named handlers into the delegate ────────────── */
        BookEventDelegate.push(handleSaveConfirmation);
        BookEventDelegate.push(handleUpdateBookTable);
        BookEventDelegate.push(handleAuditLog);

        /* ── ANONYMOUS / LAMBDA HANDLER ──────────────────────────────
           Arrow function (lambda) — no name, registered directly.
           Demonstrates Objective 4: anonymous/lambda handler.
        ──────────────────────────────────────────────────────────────── */
        BookEventDelegate.push((data) => {
            console.log('%cLambda: New Book Detected! (Anonymous Arrow Function)', 'color:#a855f7;font-weight:bold;font-size:12px;');
            console.log('  ✔ New book added to library catalog');
            console.log('  ✔ Title    : ' + data.title);
            console.log('  ✔ Stock    : ' + data.stock + ' | Category: ' + data.category);
            console.log('');

            const row = document.getElementById('act3-lambda');
            if (row) {
                row.classList.add('handler-done');
                row.querySelector('.act3-status').textContent = '✔ Executed';
            }
        });

        /* ── EVENT TRIGGER FUNCTION ──────────────────────────────────
           This function fires the event and calls ALL handlers
           in the delegate, passing the event data to each one.
        ──────────────────────────────────────────────────────────────── */
        function triggerBookAddedEvent(eventData) {
            // ── Header ──
            console.log('%c━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━', 'color:#6366f1;');
            console.log('%c  ACTIVITY 3 — DELEGATES & EVENTS', 'color:#6366f1;font-weight:bold;font-size:13px;');
            console.log('%c  BookSphere Library Management System', 'color:#94a3b8;font-size:11px;');
            console.log('%c━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━', 'color:#6366f1;');
            console.log('');

            // ── Event ──
            console.log('%cEvent: Librarian added a new book', 'color:#1d4ed8;font-weight:bold;font-size:12px;');
            console.log('%c  Action  → Librarian clicked "Save Book"', 'color:#64748b;');
            console.log('%c  Event   → book:added', 'color:#64748b;');
            console.log('%c  System  → BookSphere — Books Management', 'color:#64748b;');
            console.log('');

            // ── Event Data ──
            console.log('%c[Event Data]', 'color:#0f766e;font-weight:bold;');
            console.log('  Book ID   : ' + eventData.bookId);
            console.log('  Title     : ' + eventData.title);
            console.log('  Author    : ' + eventData.author);
            console.log('  Category  : ' + eventData.category);
            console.log('  Stock     : ' + eventData.stock + ' copies');
            console.log('  Added by  : ' + eventData.addedBy);
            console.log('  Timestamp : ' + eventData.timestamp);
            console.log('');

            // Show the event flow panel
            const panel = document.getElementById('act3-panel');
            if (panel) panel.style.display = 'block';

            // Update event data display in panel
            const dataEl = document.getElementById('act3-event-data');
            if (dataEl) {
                dataEl.innerHTML =
                    '<b>Book ID:</b> '    + eventData.bookId    + ' &nbsp;|&nbsp; ' +
                    '<b>Title:</b> '      + eventData.title     + ' &nbsp;|&nbsp; ' +
                    '<b>Author:</b> '     + eventData.author    + '<br>' +
                    '<b>Category:</b> '   + eventData.category  + ' &nbsp;|&nbsp; ' +
                    '<b>Stock:</b> '      + eventData.stock     + ' &nbsp;|&nbsp; ' +
                    '<b>Added by:</b> '   + eventData.addedBy   + ' &nbsp;|&nbsp; ' +
                    '<b>Time:</b> '       + eventData.timestamp;
            }

            // Fire ALL handlers in the delegate with a staggered delay
            // so the execution is visually clear
            BookEventDelegate.forEach(function(handler, index) {
                setTimeout(function() {
                    handler(eventData);
                }, index * 600);
            });

            // Final summary log after all handlers
            setTimeout(function() {
                console.log('');
                console.log('%c[Summary] ONE EVENT → ' + BookEventDelegate.length + ' HANDLERS EXECUTED', 'color:#22c55e;font-weight:bold;font-size:12px;');
                console.log('%c  book:added → Handler1 | Handler2 | Handler3 | Lambda', 'color:#94a3b8;');
            }, BookEventDelegate.length * 600 + 200);
        }

        /* ── INTERCEPT THE ADD BOOK FORM SUBMIT ──────────────────────
           When the form is submitted, collect the event data
           and fire the delegate before the form posts to PHP.
        ──────────────────────────────────────────────────────────────── */
        document.addEventListener('DOMContentLoaded', function() {
            const addForm = document.getElementById('addBookForm');
            if (!addForm) return;

            addForm.addEventListener('submit', function(e) {
                e.preventDefault();

                const now = new Date();
                const pad = n => String(n).padStart(2, '0');
                const ts  = now.getFullYear() + '-' +
                            pad(now.getMonth()+1) + '-' +
                            pad(now.getDate()) + ' ' +
                            pad(now.getHours()) + ':' +
                            pad(now.getMinutes()) + ':' +
                            pad(now.getSeconds());

                const eventData = {
                    bookId:   document.querySelector('#addModal [name="book_id"]').value  || 'N/A',
                    title:    document.querySelector('#addModal [name="title"]').value    || 'N/A',
                    author:   document.querySelector('#addModal [name="author"]').value   || 'N/A',
                    category: document.querySelector('#addModal [name="category"]').value || 'General',
                    status:   'available',
                    stock:    document.querySelector('#addModal [name="stock"]').value    || '1',
                    addedBy:  '<?= htmlspecialchars($_SESSION['fullname']) ?>',
                    timestamp: ts
                };

                // Fire the event → show console output
                triggerBookAddedEvent(eventData);

                // Show countdown on button
                const btn = document.querySelector('#addModal .btn-save');
                if (btn) { btn.disabled = true; btn.textContent = 'Saving in 3s...'; }

                let countdown = 3;
                const timer = setInterval(function() {
                    countdown--;
                    if (btn) btn.textContent = 'Saving in ' + countdown + 's...';
                    if (countdown <= 0) {
                        clearInterval(timer);
                        // Add hidden input so PHP detects add_book
                        const hidden = document.createElement('input');
                        hidden.type  = 'hidden';
                        hidden.name  = 'add_book';
                        hidden.value = '1';
                        addForm.appendChild(hidden);
                        // Submit to PHP — saves to database
                        addForm.submit();
                    }
                }, 1000);
            });
        });
    </script>
<style>
    .act3-row.handler-done { background: #f0fdf4 !important; transition: background 0.4s; }
    .act3-row.handler-done .act3-status { color: #22c55e !important; }
</style>
</body>
</html>

