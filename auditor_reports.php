<?php
session_start();

// Strict RBAC check: Only 'auditor' role allowed
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'auditor') {
    header("Location: login.php");
    exit();
}

require_once __DIR__ . '/config/db.php';

$username   = $_SESSION['username'] ?? 'auditor_gov';
$user_role  = $_SESSION['role'] ?? 'auditor';
$login_time = $_SESSION['login_time'] ?? time();

// 1. Fetch All Ingredients & JAKIM Halal Certificates (Read-Only)
$stmtIng = $pdo->query("SELECT * FROM ingredients ORDER BY cert_expiry_date ASC, expiry_date ASC");
$ingredients = $stmtIng->fetchAll(PDO::FETCH_ASSOC);

// 2. Fetch Overall Sales & SST Compliance Summary
$stmtSummary = $pdo->query("
    SELECT 
        COUNT(*) AS total_transactions,
        COALESCE(SUM(total_amount), 0) AS total_sales,
        COALESCE(SUM(sst_amount), 0) AS total_sst,
        COALESCE(SUM(CASE WHEN payment_method = 'duitnow_qr' THEN total_amount ELSE 0 END), 0) AS duitnow_sales,
        COALESCE(SUM(CASE WHEN payment_method = 'cash' THEN total_amount ELSE 0 END), 0) AS cash_sales,
        COALESCE(SUM(CASE WHEN payment_method = 'card' THEN total_amount ELSE 0 END), 0) AS card_sales
    FROM transactions
");
$salesSummary = $stmtSummary->fetch(PDO::FETCH_ASSOC) ?: [];

// 3. Fetch All Transactions / Simulated LHDN e-Invoices with Line Items
$stmtInv = $pdo->query("
    SELECT t.*, u.username AS cashier_name
    FROM transactions t
    LEFT JOIN users u ON t.user_id = u.user_id
    ORDER BY t.created_at DESC
");
$rawInvoices = $stmtInv->fetchAll(PDO::FETCH_ASSOC);

$stmtItems = $pdo->prepare("
    SELECT ti.quantity, ti.subtotal, p.product_name
    FROM transaction_items ti
    LEFT JOIN products p ON ti.product_id = p.product_id
    WHERE ti.transaction_id = ?
");

$invoices = [];
foreach ($rawInvoices as $row) {
 $invoices = [];
foreach ($rawInvoices as $row) {
    $stmtItems->execute([$row['transaction_id']]);
    $row['items']        = $stmtItems->fetchAll(PDO::FETCH_ASSOC);
    $row['ref_no']       = !empty($row['receipt_ref']) ? $row['receipt_ref'] : ('#INV-' . (1000 + (int)$row['transaction_id']));
    $row['status_clean'] = strtolower($row['invoice_status'] ?? 'pending');
    $row['tin_clean']    = !empty($row['buyer_tin']) ? $row['buyer_tin'] : 'EI00000000010';
    $row['buyer_clean']  = !empty($row['buyer_name']) ? $row['buyer_name'] : 'Walk-in Customer (General Public)';
    $invoices[] = $row;
}
}

// 4. Fetch Daily Tax & SST Ledger
$stmtDaily = $pdo->query("
    SELECT 
        DATE(created_at) AS sale_date,
        COUNT(*) AS total_receipts,
        COALESCE(SUM(total_amount), 0) AS gross_sales,
        COALESCE(SUM(sst_amount), 0) AS sst_total
    FROM transactions
    GROUP BY DATE(created_at)
    ORDER BY sale_date DESC
");
$dailyTaxLedger = $stmtDaily->fetchAll(PDO::FETCH_ASSOC);

// Prepare chronological chart data (last 7 active days)
$dailyTaxChartData = array_reverse(array_slice($dailyTaxLedger, 0, 7));
foreach ($dailyTaxChartData as &$d) {
    $d['day_short']  = date('d M', strtotime($d['sale_date']));
    $d['sst_amount'] = $d['sst_total'];
}
unset($d);

// Load the Auditor presentation view
require_once __DIR__ . '/views/auditor_reports_views.php';