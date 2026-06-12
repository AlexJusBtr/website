<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth.php");
    exit();
}
$user_id = $_SESSION['user_id'];
$message = '';

$stmt = $pdo->prepare("SELECT role, identity_verified FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user_row = $stmt->fetch(PDO::FETCH_ASSOC);
$identity_verified = false;

if ($user_row) {
    $_SESSION['role'] = $user_row['role'];
    $_SESSION['identity_verified'] = (bool)$user_row['identity_verified'];
    $identity_verified = (bool)$user_row['identity_verified'];
}

$canSell = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || ($identity_verified);

$editing_listing = null;
$ping_sent = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['delete_listing'])) {
        $listing_id = $_POST['listing_id'];
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ? AND seller_id = ?");
        $stmt->execute([$listing_id, $user_id]);
        $message = "Listing deleted successfully.";
    }

    if (isset($_POST['update_listing'])) {
        $listing_id = $_POST['listing_id'];
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $price = $_POST['price'];
        $stmt = $pdo->prepare("UPDATE products SET title = ?, description = ?, price = ? WHERE id = ? AND seller_id = ?");
        if ($stmt->execute([$title, $description, $price, $listing_id, $user_id])) {
            $message = "Listing updated successfully.";
        } else {
            $message = "Unable to update listing.";
        }
    }

    if (isset($_POST['ping_admin'])) {
        $note = trim($_POST['ping_note']);
        if ($note === '') {
            $note = 'Please verify my account to sell.';
        }
        $stmt = $pdo->prepare("INSERT INTO admin_pings (user_id, username, message) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $_SESSION['username'], $note]);
        $message = "Admin ping sent. An admin will review your verification request.";
        $ping_sent = true;
    }
}

if (isset($_GET['edit_listing'])) {
    $edit_id = intval($_GET['edit_listing']);
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND seller_id = ?");
    $stmt->execute([$edit_id, $user_id]);
    $editing_listing = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['buy_product'])) {
    $product_id = $_POST['product_id'];
    $seller_id = $_POST['seller_id'];
    $amount = $_POST['amount'];
    $contextual_address = htmlspecialchars($_POST['contextual_address']);

    $sql = "INSERT INTO transactions (product_id, buyer_id, seller_id, amount, contextual_address, escrow_status) VALUES (?, ?, ?, ?, ?, 'held')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$product_id, $user_id, $seller_id, $amount, $contextual_address]);
    $message = "Purchase initiated! Funds are held in escrow until you confirm delivery.";
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['release_funds'])) {
    $transaction_id = $_POST['transaction_id'];
    $sql = "UPDATE transactions SET escrow_status = 'released' WHERE id = ? AND buyer_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$transaction_id, $user_id]);
    $message = "Funds released to the seller successfully.";
}

$stmt = $pdo->prepare("SELECT p.* FROM products p LEFT JOIN transactions t ON p.id = t.product_id WHERE p.seller_id = ? AND t.id IS NULL");
$stmt->execute([$user_id]);
$my_listings = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT t.*, p.title, u.username as seller_name FROM transactions t JOIN products p ON t.product_id = p.id JOIN users u ON t.seller_id = u.id WHERE t.buyer_id = ? ORDER BY t.created_at DESC");
$stmt->execute([$user_id]);
$my_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT t.*, p.title, u.username as buyer_name FROM transactions t JOIN products p ON t.product_id = p.id JOIN users u ON t.buyer_id = u.id WHERE t.seller_id = ? ORDER BY t.created_at DESC");
$stmt->execute([$user_id]);
$my_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);

$account_view = 'purchases';
if (isset($_GET['view']) && in_array($_GET['view'], ['purchases', 'sales', 'listings'], true)) {
    $account_view = $_GET['view'];
} elseif (!empty($my_listings)) {
    $account_view = 'listings';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Account Dashboard</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <div class="nav-bar">
        <div class="nav-brand">
            <a href="index.php">LocalMarket</a>
        </div>
        
        <div class="nav-links">
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ($canSell): ?>
                    <a href="sell.php" class="btn">Sell Item</a>
                <?php endif; ?>
                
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
        <h1>Welcome, <?= htmlspecialchars($_SESSION['username']) ?></h1>
        <div class="account-header-meta">
            <p>Manage your listings and transactions below.</p>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <span class="verified-badge">Admin Access</span>
            <?php elseif ($identity_verified): ?>
                <span class="verified-badge">Verified Seller</span>
            <?php else: ?>
                <span class="pending-badge">Verification Pending</span>
            <?php endif; ?>
        </div>
        <?php if (!$canSell): ?>
            <div class="message-box">
                Your account is not verified. You can still buy items, but to sell items, an admin has to verify you.
            </div>
        <?php endif; ?>

        <?php if (!$ping_sent && !$canSell && $_SESSION['role'] !== 'admin'): ?>
            <div class="form-container ping-panel">
                <h3>Request verification</h3>
                <form method="POST">
                    <div class="form-group">
                        <label>Message for admin</label>
                        <textarea name="ping_note" rows="3" placeholder="Optional note for the admin..."></textarea>
                    </div>
                    <button type="submit" name="ping_admin" class="btn btn-success">Ping Admin for Verification</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="message-box success">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="account-panel-nav">
            <label for="account-view-select">View</label>
            <select id="account-view-select" aria-label="Account panel selector" onchange="window.location.href='account.php?view=' + this.value">
                <option value="purchases" <?= $account_view === 'purchases' ? 'selected' : '' ?>>Purchases</option>
                <option value="sales" <?= $account_view === 'sales' ? 'selected' : '' ?>>My Sales</option>
                <option value="listings" <?= $account_view === 'listings' ? 'selected' : '' ?>>My Active Listings</option>
            </select>
        </div>

        <?php if ($editing_listing): ?>
            <div class="form-container form-panel">
                <h2>Edit Listing</h2>
                <form method="POST">
                    <input type="hidden" name="listing_id" value="<?= htmlspecialchars($editing_listing['id']) ?>">
                    <div class="form-group">
                        <label>Product Title</label>
                        <input type="text" name="title" value="<?= htmlspecialchars($editing_listing['title']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Description</label>
                        <textarea name="description" rows="4" required><?= htmlspecialchars($editing_listing['description']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label>Price (R)</label>
                        <input type="number" step="0.01" name="price" value="<?= htmlspecialchars($editing_listing['price']) ?>" required>
                    </div>
                    <button type="submit" name="update_listing" class="btn btn-success">Save Changes</button>
                    <a href="account.php" class="btn btn-light">Cancel</a>
                </form>
            </div>
        <?php endif; ?>

        <div class="account-layout">
            <div class="dashboard-grid">
                <div class="dashboard-panel" data-account-section="purchases">
                <h2 class="section-title">My Purchases</h2>
                <?php if (empty($my_purchases)): ?>
                    <p>You haven't bought anything yet.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="admin-table compact-table history-table">
                            <tr>
                                <th>Product</th>
                                <th>Seller</th>
                                <th>Deliver To</th>
                                <th>Paid</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        <?php foreach ($my_purchases as $purchase): ?>
                            <tr>
                                <td><?= htmlspecialchars($purchase['title']) ?></td>
                                <td><?= htmlspecialchars($purchase['seller_name']) ?></td>
                                <td><?= htmlspecialchars($purchase['contextual_address']) ?></td>
                                <td>R<?= htmlspecialchars($purchase['amount']) ?></td>
                                <td>
                                    <?php if ($purchase['escrow_status'] === 'held'): ?>
                                        <span class="status-held">Held</span>
                                    <?php else: ?>
                                        <span class="status-completed">Completed</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($purchase['escrow_status'] === 'held'): ?>
                                        <form method="POST">
                                            <input type="hidden" name="transaction_id" value="<?= $purchase['id'] ?>">
                                            <button type="submit" name="release_funds" class="btn btn-success">Release</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="status-sold">Sold</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-panel" data-account-section="sales">
                <h2 class="section-title">My Sales</h2>
                <?php if (empty($my_sales)): ?>
                    <p>You haven't sold anything yet.</p>
                <?php else: ?>
                    <div class="table-scroll">
                        <table class="admin-table compact-table history-table">
                            <tr>
                                <th>Product</th>
                                <th>Buyer</th>
                                <th>Deliver To</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        <?php foreach ($my_sales as $sale): ?>
                            <tr>
                                <td><?= htmlspecialchars($sale['title']) ?></td>
                                <td><?= htmlspecialchars($sale['buyer_name']) ?></td>
                                <td><?= htmlspecialchars($sale['contextual_address']) ?></td>
                                <td>R<?= htmlspecialchars($sale['amount']) ?></td>
                                <td>
                                    <?php if ($sale['escrow_status'] === 'held'): ?>
                                        <span class="status-held">Held</span>
                                    <?php else: ?>
                                        <span class="status-sold">Sold</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dashboard-panel" data-account-section="listings">
                <h2 class="section-title">My Active Listings</h2>
                <?php if (empty($my_listings)): ?>
                    <p>You aren't selling anything.</p>
                <?php else: ?>
                    <div class="panel-list">
                        <?php foreach ($my_listings as $listing): ?>
                            <div class="product-card stacked-card">
                                <div class="listing-header">
                                    <h4><?= htmlspecialchars($listing['title']) ?></h4>
                                    <div class="listing-actions">
                                        <a href="account.php?edit_listing=<?= htmlspecialchars($listing['id']) ?>" class="btn btn-light">Edit</a>
                                        <form method="POST" class="inline-form">
                                            <input type="hidden" name="listing_id" value="<?= htmlspecialchars($listing['id']) ?>">
                                            <button type="submit" name="delete_listing" class="btn btn-light">Delete</button>
                                        </form>
                                    </div>
                                </div>
                                <div class="price">R<?= htmlspecialchars($listing['price']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            </div>

            <aside class="delivery-notice-card form-container">
                <h3>Delivery notices</h3>
                <p class="muted-text">Quick reminders for recent sales and where to deliver each order.</p>
                <?php if (empty($my_sales)): ?>
                    <p>No delivery notices yet.</p>
                <?php else: ?>
                    <ul class="delivery-notice-list">
                        <?php foreach (array_slice($my_sales, 0, 5) as $sale): ?>
                            <li class="delivery-notice-item">
                                <strong><?= htmlspecialchars($sale['buyer_name']) ?></strong> bought <?= htmlspecialchars($sale['title']) ?>.
                                <span class="delivery-address">Deliver to: <?= htmlspecialchars($sale['contextual_address']) ?></span>
                                <span class="delivery-status">Status: <?= htmlspecialchars(ucfirst($sale['escrow_status'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </aside>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const accountSelect = document.getElementById('account-view-select');
            const accountSections = document.querySelectorAll('[data-account-section]');

            if (!accountSelect) {
                return;
            }

            const restoreView = new URLSearchParams(window.location.search).get('view');
            if (restoreView && ['purchases', 'sales', 'listings'].includes(restoreView)) {
                accountSelect.value = restoreView;
            }

            function updateAccountSection() {
                const selected = accountSelect.value;
                accountSections.forEach(section => {
                    section.style.display = section.dataset.accountSection === selected ? 'block' : 'none';
                });
            }

            accountSelect.addEventListener('change', updateAccountSection);
            updateAccountSection();
        });
    </script>
</body>
</html>