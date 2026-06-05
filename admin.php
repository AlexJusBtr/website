<?php
session_start();
require 'db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die("HTTP 403 Forbidden: Administrative access required.");
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['verify_user'])) {
        $user_id = $_POST['user_id'];
        $stmt = $pdo->prepare("UPDATE users SET role = 'seller', identity_verified = TRUE WHERE id = ?");
        $stmt->execute([$user_id]);
    }
    if (isset($_POST['promote_admin'])) {
        $user_id = $_POST['user_id'];
        $stmt = $pdo->prepare("UPDATE users SET role = 'admin', identity_verified = TRUE WHERE id = ?");
        $stmt->execute([$user_id]);
    }
    if (isset($_POST['delete_account'])) {
        $user_id = $_POST['user_id'];
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
    }
    if (isset($_POST['delete_product'])) {
        $product_id = $_POST['product_id'];
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$product_id]);
    }
}

$stmt = $pdo->query("SELECT id, username, role, identity_verified, created_at FROM users ORDER BY created_at DESC");
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT * FROM admin_pings ORDER BY created_at DESC");
$admin_pings = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT p.id, p.title, p.price, u.username AS seller_name FROM products p JOIN users u ON p.seller_id = u.id LEFT JOIN transactions t ON p.id = t.product_id WHERE t.id IS NULL ORDER BY p.id DESC");
$all_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT t.*, p.title AS product_name, buyer.username AS buyer_name, seller.username AS seller_name FROM transactions t JOIN products p ON t.product_id = p.id JOIN users buyer ON t.buyer_id = buyer.id JOIN users seller ON t.seller_id = seller.id ORDER BY t.created_at DESC");
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="nav-bar">
        <div class="nav-brand">
            <a href="index.php">LocalMarket</a>
        </div>
        
        <div class="nav-links">
            <?php if (isset($_SESSION['user_id'])): ?>
                
                <span class="admin-badge">ADMIN MODE</span>
                
                <div class="dropdown">
                    <button class="dropbtn">
                        Hello, <?= htmlspecialchars($_SESSION['username']) ?> ▼
                    </button>
                    <div class="dropdown-content">
                        <a href="account.php">Account</a>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <a href="admin.php" class="admin-badge">Admin Panel</a>
                        <?php endif; ?>
                        <a href="auth.php?action=logout">Log Out</a>
                    </div>
                </div>

            <?php else: ?>
                <a href="auth.php" class="btn">Login / Register</a>
            <?php endif; ?>
        </div>
    </div>


    <div class="container">
        <h1>Control Panel</h1>

        <div class="admin-panel-nav">
            <label for="admin-view-select">View</label>
            <select id="admin-view-select" aria-label="Admin section selector">
                <option value="users">Users</option>
                <option value="requests">Requests</option>
                <option value="listings">Listings</option>
                <option value="transactions">Transactions</option>
            </select>
        </div>

        <div class="admin-grid">
            <section class="dashboard-panel" data-admin-section="users">
                <h2 class="section-title">Registered Users</h2>
                <div class="table-scroll">
                    <table class="admin-table compact-table">
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    <?php foreach ($users as $user): ?>
                        <?php
                            $status = $user['identity_verified'] ? 'Verified' : 'Pending';
                            if ($user['role'] === 'admin') {
                                $status = 'Admin';
                            } elseif ($user['role'] === 'seller' && $user['identity_verified']) {
                                $status = 'Verified Seller';
                            }
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($user['username']) ?></td>
                            <td><?= htmlspecialchars(ucfirst($user['role'])) ?></td>
                            <td><?= htmlspecialchars($status) ?></td>
                            <td>
                                <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                                    <div class="action-row">
                                        <?php if ($user['role'] !== 'admin'): ?>
                                            <?php if (!$user['identity_verified']): ?>
                                                <form method="POST" class="inline-form">
                                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                    <button type="submit" name="verify_user" class="btn btn-success">Verify Seller</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="POST" class="inline-form">
                                                <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                                <button type="submit" name="promote_admin" class="btn btn-light">Promote to Admin</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" class="inline-form">
                                            <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                            <button type="submit" name="delete_account" class="btn btn-danger">Delete Account</button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <span class="muted-text">Admin</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </table>
                </div>
            </section>

            <section class="dashboard-panel full-width" data-admin-section="requests">
                <h2 class="section-title">Verification Requests</h2>
                <?php if (empty($admin_pings)): ?>
                    <p>No admin notifications yet.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="admin-table compact-table">
                            <tr>
                                <th>User</th>
                                <th>Message</th>
                                <th>When</th>
                            </tr>
                        <?php foreach ($admin_pings as $ping): ?>
                            <tr>
                                <td><?= htmlspecialchars($ping['username']) ?> (#<?= htmlspecialchars($ping['user_id']) ?>)</td>
                                <td><?= nl2br(htmlspecialchars($ping['message'])) ?></td>
                                <td><?= htmlspecialchars($ping['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>

            <section class="dashboard-panel" data-admin-section="listings">
                <h2 class="section-title">Marketplace Listings</h2>
                <?php if (empty($all_products)): ?>
                    <p>No products are listed right now.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="admin-table compact-table">
                            <tr>
                                <th>Product</th>
                                <th>Seller</th>
                                <th>Price</th>
                                <th>Action</th>
                            </tr>
                        <?php foreach ($all_products as $product): ?>
                            <tr>
                                <td><?= htmlspecialchars($product['title']) ?></td>
                                <td><?= htmlspecialchars($product['seller_name']) ?></td>
                                <td>R<?= htmlspecialchars($product['price']) ?></td>
                                <td>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                        <button type="submit" name="delete_product" class="btn btn-light">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>

            <section class="dashboard-panel full-width" data-admin-section="transactions">
                <h2 class="section-title">Recent Transactions</h2>
                <?php if (empty($transactions)): ?>
                    <p>No transactions have been recorded yet.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="admin-table compact-table">
                            <tr>
                                <th>Product</th>
                                <th>Seller</th>
                                <th>Buyer</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>When</th>
                            </tr>
                        <?php foreach ($transactions as $txn): ?>
                            <tr>
                                <td><?= htmlspecialchars($txn['product_name']) ?></td>
                                <td><?= htmlspecialchars($txn['seller_name']) ?></td>
                                <td><?= htmlspecialchars($txn['buyer_name']) ?></td>
                                <td>R<?= htmlspecialchars($txn['amount']) ?></td>
                                <td>
                                    <?php if ($txn['escrow_status'] === 'held'): ?>
                                        <span class="status-held">Held</span>
                                    <?php else: ?>
                                        <span class="status-sold">Sold</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($txn['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </section>
        </div>
    </div>

    <script>
        const adminSelect = document.getElementById('admin-view-select');
        const adminSections = document.querySelectorAll('[data-admin-section]');

        function updateAdminSection() {
            const selected = adminSelect.value;
            adminSections.forEach(section => {
                section.style.display = section.dataset.adminSection === selected ? 'block' : 'none';
            });
        }

        adminSelect.addEventListener('change', updateAdminSection);
        updateAdminSection();
    </script>
</body>
</html>