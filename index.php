<?php
session_start();
require 'db.php';

if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT role, identity_verified FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user_row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user_row) {
        $_SESSION['role'] = $user_row['role'];
        $_SESSION['identity_verified'] = (bool)$user_row['identity_verified'];
    }
}

$stmt = $pdo->query("SELECT p.*, u.username as seller_name FROM products p JOIN users u ON p.seller_id = u.id LEFT JOIN transactions t ON p.id = t.product_id WHERE t.id IS NULL ORDER BY p.id DESC");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

function shippingRateForPrice($price) {
    $price = (float) $price;

    if ($price < 100) {
        return 15.00;
    }

    if ($price < 500) {
        return 25.00;
    }

    return 35.00;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <title>C2C Marketplace</title>
</head>
<body>

    <div class="nav-bar">
        <div class="nav-brand">
            <a href="index.php">LocalMarket</a>
        </div>
        
        <div class="nav-links">
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ((isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || !empty($_SESSION['identity_verified'])): ?>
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
        <div class="page-header">
            <h1>Marketplace</h1>
            <p><?= count($products) ?> items available</p>
        </div>
        
        <div class="product-grid">
            <?php foreach ($products as $product): ?>
                <div class="product-card">
                    <h3><?= htmlspecialchars($product['title']) ?></h3>
                    <p><?= htmlspecialchars($product['description']) ?></p>
                    <div class="price">R<?= htmlspecialchars($product['price']) ?></div>
                    <?php
                    $shipping = shippingRateForPrice($product['price']);
                    $total = (float) $product['price'] + $shipping;
                    ?>
                    <div class="seller">Shipping: R<?= number_format($shipping, 2) ?> • Total: R<?= number_format($total, 2) ?></div>
                    <div class="seller">Listed by: <?= htmlspecialchars($product['seller_name']) ?></div>
                    
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php if ($_SESSION['user_id'] == $product['seller_id']): ?>
                            <button class="btn" disabled>Your Listing</button>
                        <?php else: ?>
                            <form action="account.php" method="POST">
                                <input type="hidden" name="product_id" value="<?= $product['id'] ?>">
                                <input type="hidden" name="seller_id" value="<?= $product['seller_id'] ?>">
                                <input type="hidden" name="amount" value="<?= number_format($total, 2, '.', '') ?>">
                                <div class="form-group">
                                    <label for="contextual_address">Address and Landmark</label>
                                    <input type="text" id="contextual_address" name="contextual_address" required placeholder="Address and Landmark (e.g., Red gate)">
                                </div>
                                <button type="submit" name="buy_product" class="btn btn-success">Buy Securely</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="login-prompt">
                            <a href="auth.php">Log in to purchase</a>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php if (empty($products)): ?>
            <div class="empty-state">
                <h3>The market is empty.</h3>
                <p>Be the first to list an item today!</p>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>