<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT role, identity_verified FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user_row = $stmt->fetch(PDO::FETCH_ASSOC);
$identity_verified = false;

if ($user_row) {
    $_SESSION['role'] = $user_row['role'];
    $_SESSION['identity_verified'] = (bool)$user_row['identity_verified'];
    $identity_verified = (bool)$user_row['identity_verified'];
}
if (!isset($_SESSION['role']) || (!($_SESSION['role'] === 'admin') && !$identity_verified)) {
    header("Location: account.php");
    exit();
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['post_item'])) {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $price = $_POST['price'];
    $seller_id = $_SESSION['user_id'];

    $sql = "INSERT INTO products (seller_id, title, description, price) VALUES (?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    
    if ($stmt->execute([$seller_id, $title, $description, $price])) {
        $message = "Item posted successfully!";
    } else {
        $message = "Failed to post item.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sell an Item</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <div class="nav-bar">
        <div class="nav-brand">
            <a href="index.php">LocalMarket</a>
        </div>
        
        <div class="nav-links">
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php if ((isset($_SESSION['role']) && $_SESSION['role'] === 'admin') || (isset($_SESSION['role']) && $_SESSION['role'] === 'seller' && !empty($_SESSION['identity_verified']))): ?>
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
        <div class="form-container form-panel">
            <h2>List a New Item</h2>
            <?php if ($message): ?>
                <div class="message-box success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="form-group">
                    <label>Product Title</label>
                    <input type="text" name="title" required placeholder="What are you selling?">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" rows="4" required placeholder="Describe the condition, specs, etc."></textarea>
                </div>
                <div class="form-group">
                    <label>Price (R)</label>
                    <input type="number" step="0.01" name="price" required placeholder="0.00">
                </div>
                <button type="submit" name="post_item" class="btn btn-success">Post to Marketplace</button>
            </form>
        </div>
    </div>

</body>
</html>