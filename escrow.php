<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id'])) {
    die("Please log in.");
}

$buyer_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['release_funds'])) {
    $transaction_id = $_POST['transaction_id'];
    
    $sql = "UPDATE transactions SET escrow_status = 'released' WHERE id = ? AND buyer_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$transaction_id, $buyer_id]);
    
    echo "<p>Funds released to the seller successfully.</p>";
}

$sql = "SELECT t.*, p.title FROM transactions t JOIN products p ON t.product_id = p.id WHERE t.buyer_id = ? AND t.escrow_status = 'held'";
$stmt = $pdo->prepare($sql);
$stmt->execute([$buyer_id]);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>