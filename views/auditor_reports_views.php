<?php
$username          = $username          ?? 'auditor_gov';
$user_role         = $user_role         ?? 'auditor';
$login_time        = $login_time        ?? time();
$ingredients       = $ingredients       ?? [];
$salesSummary      = $salesSummary      ?? [];
$invoices          = $invoices          ?? [];
$dailyTaxLedger    = $dailyTaxLedger    ?? [];
$dailyTaxChartData = $dailyTaxChartData ?? [];

$totalSales        = (float)($salesSummary['total_sales'] ?? 0);
$totalSst          = (float)($salesSummary['total_sst'] ?? 0);
$totalTransactions = (int)($salesSummary['total_transactions'] ?? 0);
$duitnowSales      = (float)($salesSummary['duitnow_sales'] ?? 0);
$cashSales         = (float)($salesSummary['cash_sales'] ?? 0);

$todayStr = date('Y-m-d');
$todayTs  = strtotime($todayStr);

// Compute Halal Certificate Compliance Counts
$cntAll      = count($ingredients);
$cntValid    = 0;
$cntExpiring = 0;
$cntExpired  = 0;

foreach ($ingredients as $ing) {
    $exp      = $ing['cert_expiry_date'] ?: $ing['expiry_date'];
    $daysLeft = floor((strtotime($exp) - $todayTs) / 86400);
    if ($daysLeft < 0) {
        $cntExpired++;
    } elseif ($daysLeft <= 30) {
        $cntExpiring++;
    } else {
        $cntValid++;
    }
}

// Compute LHDN e-Invoice Validation Counts
$validInvCount   = 0;
$pendingInvCount = 0;
$b2cCount        = 0;
$b2bCount        = 0;

foreach ($invoices as $inv) {
    if ($inv['status_clean'] === 'valid') {
        $validInvCount++;
    } else {
        $pendingInvCount++;
    }
    if (($inv['tin_clean'] ?? '') === 'EI00000000010') {
        $b2cCount++;
    } else {
        $b2bCount++;
    }
}

$halalCompliancePct = $cntAll > 0 ? round(($cntValid / $cntAll) * 100) : 100;
$lhdnCompliancePct  = $totalTransactions > 0 ? round(($validInvCount / $totalTransactions) * 100) : 100;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HalalInvois - Government &amp; Compliance Auditor Portal</title>
    <!-- Bootstrap 5 CSS & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { min-height: 100vh; display: flex; flex-direction: column; overflow-x: hidden; }
        .dashboard-container { display: flex; flex: 1; }

        /* Left Collapsible Sidebar (Matches Owner Dashboard) */
        #sidebar {
            width: 260px;
            min-height: calc(100vh - 56px);
            background-color: #1e293b;
            color: #fff;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 1000;
        }
        #sidebar.collapsed { width: 75px; }
        #sidebar .nav-link {
            color: #94a3b8;
            font-size: 0.9rem;
            padding: 10px 16px;
            display: flex;
            align-items: center;
            border-radius: 6px;
            margin: 3px 8px;
            white-space: nowrap;
        }
        #sidebar .nav-link:hover, #sidebar .nav-link.active {
            color: #fff;
            background-color: #059669;
        }
        #sidebar .nav-link i {
            font-size: 1.2rem;
            min-width: 32px;
        }
        #sidebar.collapsed .link-text,
        #sidebar.collapsed .sidebar-badge {
            display: none !important;
        }
        .main-content {
            flex: 1;
            padding: 24px;
            background-color: #f8fafc;
        }
        @media print {
            #sidebar, .navbar, .no-print { display: none !important; }
            .main-content { padding: 0 !important; background: #fff !important; }
        }
    </style>
</head>
<body class="bg-light">

    <!-- Top Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-success shadow-sm sticky-top">
        <div class="container-fluid">
            <button class="btn btn-sm btn-outline-light me-2" id="sidebarToggle" title="Toggle Sidebar">
                <i class="bi bi-list fs-5"></i>
            </button>
            <a class="navbar-brand mb-0 h1 d-flex align-items-center gap-2" href="auditor_reports.php">
                <i class="bi bi-shield-check"></i>
                <span>HalalInvois Audit Portal</span>
                <span class="badge bg-white text-success" style="font-size: 0.68rem;">READ-ONLY ACCESS</span>
            </a>

            <div class="d-flex align-items-center gap-3 text-white small ms-auto flex-wrap">
                <div><i class="bi bi-calendar3"></i> <span id="live-day-date">--</span></div>
                <div><i class="bi bi-clock"></i> <span id="live-clock" class="fw-bold">--:--:--</span></div>
                <div class="badge bg-white text-success px-2 py-1 shadow-sm">
                    <i class="bi bi-hourglass-split"></i> Audit Session: <span id="live-session-duration">00h 00m 00s</span>
                </div>
                <div class="border-start ps-3">
                    <i class="bi bi-person-badge"></i> <strong><?= htmlspecialchars($username); ?></strong>
                    <span class="badge bg-light text-success ms-1 text-uppercase"><?= htmlspecialchars($user_role); ?></span>
                </div>
                <a href="login.php?logout=1" class="btn btn-sm btn-outline-light">Logout</a>
            </div>
        </div>
    </nav>

    <!-- App Body -->
    <div class="dashboard-container">

        <!-- Left Sidebar -->
        <aside id="sidebar">
            <div class="py-3">
                <div class="px-3 mb-2 text-uppercase text-secondary fw-bold link-text" style="font-size: 0.7rem; letter-spacing: 0.8px;">
                    Compliance Inspection
                </div>
                <ul class="nav flex-column" id="auditorNav">
                    <li class="nav-item">
                        <a href="#" class="nav-link active" onclick="switchSection('sec-audit-halal', this)">
                            <i class="bi bi-patch-check"></i>
                            <span class="link-text">JAKIM Halal Audit</span>
                            <?php if ($cntExpired > 0): ?>
                                <span class="badge bg-danger ms-auto sidebar-badge"><?= $cntExpired; ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link" onclick="switchSection('sec-audit-lhdn', this)">
                            <i class="bi bi-upc-scan"></i>
                            <span class="link-text">LHDN e-Invoice Trail</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="#" class="nav-link" onclick="switchSection('sec-audit-sst', this)">
                            <i class="bi bi-file-earmark-spreadsheet"></i>
                            <span class="link-text">SST &amp; Tax Verification</span>
                        </a>
                    </li>
                </ul>

                <hr class="border-secondary mx-3 my-3">
                <div class="px-3 link-text">
                    <div class="p-3 rounded-3" style="background-color: rgba(255,255,255,0.05); font-size: 0.78rem;">
                        <div class="text-success fw-bold mb-1"><i class="bi bi-lock-fill"></i> Governance Mode</div>
                        <div class="text-secondary">Records are tamper-protected. Write and edit operations are restricted to Store Owner.</div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">

            <!-- Top Compliance KPI Cards -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card border-0 shadow-sm h-100 border-start border-4 border-success">
                        <div class="card-body">
                            <div class="text-muted small fw-bold text-uppercase">JAKIM Cert Validity</div>
                            <div class="fs-4 fw-bold text-success"><?= $cntValid; ?> / <?= $cntAll; ?> Valid</div>
                            <div class="small text-muted"><?= $halalCompliancePct; ?>% compliant raw materials</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-0 shadow-sm h-100 border-start border-4 <?= $cntExpired > 0 ? 'border-danger' : 'border-warning'; ?>">
                        <div class="card-body">
                            <div class="text-muted small fw-bold text-uppercase">Halal Compliance Alerts</div>
                            <div class="fs-4 fw-bold <?= $cntExpired > 0 ? 'text-danger' : 'text-warning'; ?>">
                                <?= $cntExpired; ?> Expired &bull; <?= $cntExpiring; ?> Expiring
                            </div>
                            <div class="small text-muted">Requires supplier cert renewal</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-0 shadow-sm h-100 border-start border-4 border-primary">
                        <div class="card-body">
                            <div class="text-muted small fw-bold text-uppercase">LHDN UBL 2.1 Validated</div>
                            <div class="fs-4 fw-bold text-primary"><?= $validInvCount; ?> / <?= $totalTransactions; ?></div>
                            <div class="small text-muted"><?= $lhdnCompliancePct; ?>% receipts digitally signed</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-0 shadow-sm h-100 border-start border-4 border-info">
                        <div class="card-body">
                            <div class="text-muted small fw-bold text-uppercase">Total Audited SST (6%)</div>
                            <div class="fs-4 fw-bold text-dark">RM <?= number_format($totalSst, 2); ?></div>
                            <div class="small text-muted">Across RM <?= number_format($totalSales, 2); ?> gross sales</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ===================================================================== -->
            <!-- SECTION 1: JAKIM HALAL CERTIFICATE AUDIT LEDGER                       -->
            <!-- ===================================================================== -->
            <div id="sec-audit-halal" class="content-section">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h4 class="fw-bold text-dark mb-1">JAKIM Halal Certificate &amp; Ingredient Audit</h4>
                        <p class="text-muted small mb-0">Verify supplier Halal certificate authenticity, batch traceability, and expiry compliance</p>
                    </div>
                    <button type="button" class="btn btn-outline-success fw-semibold px-3 py-2 rounded-3 no-print" onclick="exportHalalAuditCSV()">
                        <i class="bi bi-download me-1"></i> Export Halal Audit CSV
                    </button>
                </div>

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-header bg-white border-bottom p-3 no-print">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div class="input-group" style="max-width: 340px;">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" id="auditHalalSearch" class="form-control border-start-0 ps-0" placeholder="Search ingredient, supplier, JAKIM cert..." onkeyup="applyHalalFilters()">
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-success rounded-pill px-3 halal-pill active" onclick="setHalalStatus('all', this)">
                                    All Batches (<?= $cntAll; ?>)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 halal-pill" onclick="setHalalStatus('valid', this)">
                                    Valid (<?= $cntValid; ?>)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 halal-pill" onclick="setHalalStatus('expiring', this)">
                                    Expiring Soon (<?= $cntExpiring; ?>)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 halal-pill" onclick="setHalalStatus('expired', this)">
                                    Expired (<?= $cntExpired; ?>)
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover align-middle mb-0" id="auditHalalTable">
                            <thead class="table-light text-uppercase text-muted" style="font-size: 11px; letter-spacing: 0.5px;">
                                <tr>
                                    <th class="ps-4 py-3">Ingredient &amp; Stock</th>
                                    <th>Supplier Name</th>
                                    <th>JAKIM Cert No.</th>
                                    <th>Item Expiry</th>
                                    <th>Cert Expiry</th>
                                    <th class="text-center">Compliance Status</th>
                                    <th class="text-end pe-4 no-print">Audit Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($ingredients)): ?>
                                    <?php foreach ($ingredients as $ing): ?>
                                        <?php
                                            $certExp  = $ing['cert_expiry_date'] ?: $ing['expiry_date'];
                                            $expTs    = strtotime($certExp);
                                            $daysLeft = floor(($expTs - $todayTs) / 86400);

                                            if ($daysLeft < 0) {
                                                $statusKey   = 'expired';
                                                $statusLabel = 'Non-Compliant (Expired)';
                                                $badgeStyle  = 'background-color: #fee2e2; color: #dc2626; border: 1px solid #fecaca;';
                                                $timeNotice  = 'Expired ' . abs($daysLeft) . ' days ago';
                                            } elseif ($daysLeft <= 30) {
                                                $statusKey   = 'expiring';
                                                $statusLabel = 'Expiring Soon';
                                                $badgeStyle  = 'background-color: #fef3c7; color: #d97706; border: 1px solid #fde68a;';
                                                $timeNotice  = 'Expires in ' . $daysLeft . ' days';
                                            } else {
                                                $statusKey   = 'valid';
                                                $statusLabel = 'JAKIM Valid';
                                                $badgeStyle  = 'background-color: #dcfce7; color: #16a34a; border: 1px solid #bbf7d0;';
                                                $timeNotice  = $daysLeft . ' days remaining';
                                            }

                                            $certPayload = htmlspecialchars(json_encode([
                                                'ingredient_name'  => $ing['ingredient_name'],
                                                'supplier_name'    => $ing['supplier_name'],
                                                'halal_cert_no'    => $ing['halal_cert_no'] ?: 'N/A',
                                                'cert_expiry_date' => date('d M Y', $expTs),
                                                'item_expiry_date' => date('d M Y', strtotime($ing['expiry_date'])),
                                                'stock'            => number_format((float)$ing['current_stock'], 2) . ' ' . $ing['unit'],
                                                'status_label'     => $statusLabel,
                                                'status_key'       => $statusKey,
                                                'time_notice'      => $timeNotice
                                            ]), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <tr class="halal-audit-row"
                                            data-status="<?= $statusKey; ?>"
                                            data-search="<?= strtolower(htmlspecialchars($ing['ingredient_name'] . ' ' . $ing['supplier_name'] . ' ' . ($ing['halal_cert_no'] ?? ''))); ?>">
                                            <td class="ps-4">
                                                <div class="fw-bold text-dark"><?= htmlspecialchars($ing['ingredient_name']); ?></div>
                                                <small class="text-muted"><?= number_format((float)$ing['current_stock'], 2); ?> <?= htmlspecialchars($ing['unit']); ?> in storage</small>
                                            </td>
                                            <td class="fw-semibold small text-dark"><?= htmlspecialchars($ing['supplier_name']); ?></td>
                                            <td class="font-monospace small text-dark"><?= htmlspecialchars($ing['halal_cert_no'] ?: 'Not Recorded'); ?></td>
                                            <td class="small text-muted"><?= date('d M Y', strtotime($ing['expiry_date'])); ?></td>
                                            <td>
                                                <div class="fw-semibold small text-dark"><?= date('d M Y', $expTs); ?></div>
                                                <small class="<?= $statusKey === 'expired' ? 'text-danger fw-semibold' : 'text-muted'; ?>" style="font-size: 11px;">
                                                    <?= $timeNotice; ?>
                                                </small>
                                            </td>
                                            <td class="text-center">
                                                <span class="rounded-pill px-3 py-1 fw-semibold small" style="<?= $badgeStyle; ?>">
                                                    <?= $statusLabel; ?>
                                                </span>
                                            </td>
                                            <td class="text-end pe-4 no-print">
                                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 text-dark shadow-sm"
                                                        onclick='openHalalCertModal(<?= $certPayload; ?>)'>
                                                    <i class="bi bi-file-earmark-check text-success me-1"></i> Verify Cert
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" class="text-center text-muted py-5">No ingredient compliance records available.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ===================================================================== -->
            <!-- SECTION 2: LHDN E-INVOICE & UBL 2.1 AUDIT TRAIL                       -->
            <!-- ===================================================================== -->
            <div id="sec-audit-lhdn" class="content-section d-none">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h4 class="fw-bold text-dark mb-1">LHDN MyInvois UBL 2.1 Audit Trail</h4>
                        <p class="text-muted small mb-0">Inspect digital UUID tokens, buyer TIN classifications (B2C/B2B), and line-item tax accuracy</p>
                    </div>
                    <button type="button" class="btn btn-outline-success fw-semibold px-3 py-2 rounded-3 no-print" onclick="window.print()">
                        <i class="bi bi-printer me-1"></i> Print Audit Trail
                    </button>
                </div>

                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-header bg-white border-bottom p-3 no-print">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div class="input-group" style="max-width: 380px;">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="bi bi-search"></i></span>
                                <input type="text" id="auditInvoiceSearch" class="form-control border-start-0 ps-0" placeholder="Search Receipt Ref, UUID, Buyer TIN..." onkeyup="applyAuditInvoiceFilters()">
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-sm btn-success rounded-pill px-3 inv-audit-pill active" onclick="setAuditInvoiceStatus('all', this)">
                                    All Transactions (<?= count($invoices); ?>)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 inv-audit-pill" onclick="setAuditInvoiceStatus('valid', this)">
                                    Validated UBL 2.1 (<?= $validInvCount; ?>)
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 inv-audit-pill" onclick="setAuditInvoiceStatus('pending', this)">
                                    Unconverted / Pending (<?= $pendingInvCount; ?>)
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover align-middle mb-0" id="auditInvoiceTable">
                            <thead class="table-light text-uppercase text-muted" style="font-size: 11px; letter-spacing: 0.5px;">
                                <tr>
                                    <th class="ps-4 py-3">Receipt Ref</th>
                                    <th>LHDN UUID Token</th>
                                    <th>Timestamp</th>
                                    <th>Buyer TIN &amp; Type</th>
                                    <th>Payment</th>
                                    <th>Total (RM)</th>
                                    <th>SST 6% (RM)</th>
                                    <th class="text-end pe-4">Status &amp; Inspection</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($invoices)): ?>
                                    <?php foreach ($invoices as $inv): ?>
                                        <?php
                                            $isValid          = ($inv['status_clean'] === 'valid');
                                            $createdFormatted = date('d M Y, h:i A', strtotime($inv['created_at']));
                                            $jsonEncodedInv   = htmlspecialchars(json_encode($inv), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <tr class="inv-audit-row"
                                            data-status="<?= $inv['status_clean']; ?>"
                                            data-search="<?= strtolower(htmlspecialchars($inv['ref_no'] . ' ' . ($inv['lhdn_uuid'] ?? '') . ' ' . $inv['tin_clean'] . ' ' . $inv['buyer_clean'])); ?>">
                                            <td class="ps-4 fw-bold text-dark"><?= htmlspecialchars($inv['ref_no']); ?></td>
                                            <td>
                                                <?php if (!empty($inv['lhdn_uuid'])): ?>
                                                    <code class="text-dark small font-monospace"><?= htmlspecialchars($inv['lhdn_uuid']); ?></code>
                                                <?php else: ?>
                                                    <span class="text-muted small fst-italic">No UUID assigned</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="small text-muted"><?= $createdFormatted; ?></td>
                                            <td>
                                                <div class="fw-semibold small text-dark"><?= htmlspecialchars($inv['tin_clean']); ?></div>
                                                <small class="text-muted" style="font-size: 11px;"><?= htmlspecialchars($inv['buyer_clean']); ?></small>
                                            </td>
                                            <td><span class="badge bg-light text-dark border text-uppercase"><?= htmlspecialchars($inv['payment_method']); ?></span></td>
                                            <td class="fw-bold text-dark"><?= number_format((float)$inv['total_amount'], 2); ?></td>
                                            <td class="small text-primary fw-semibold"><?= number_format((float)$inv['sst_amount'], 2); ?></td>
                                            <td class="text-end pe-4">
                                                <?php if ($isValid): ?>
                                                    <span class="text-success fw-bold small me-2"><i class="bi bi-check-circle-fill"></i> Valid</span>
                                                <?php else: ?>
                                                    <span class="text-warning fw-bold small me-2"><i class="bi bi-clock-history"></i> Pending</span>
                                                <?php endif; ?>
                                                <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-0 text-dark shadow-sm no-print"
                                                        onclick='openInspectModal(<?= $jsonEncodedInv; ?>)'>
                                                    Inspect
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="8" class="text-center text-muted py-5">No transaction records found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ===================================================================== -->
            <!-- SECTION 3: SST & TAX COMPLIANCE VERIFICATION                          -->
            <!-- ===================================================================== -->
            <div id="sec-audit-sst" class="content-section d-none">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <h4 class="fw-bold text-dark mb-1">SST-02 &amp; Tax Reconciliation Audit</h4>
                        <p class="text-muted small mb-0">Cross-verify POS gross revenue against 6% Service Tax declarations and payment channels</p>
                    </div>
                    <div class="d-flex gap-2 no-print">
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-3 px-3 shadow-sm" onclick="exportAuditTaxCSV()">
                            <i class="bi bi-download me-1"></i> Export Tax Ledger CSV
                        </button>
                        <button type="button" class="btn btn-sm btn-success rounded-3 px-3 shadow-sm fw-semibold" onclick="window.print()">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Print Audit Statement
                        </button>
                    </div>
                </div>

                <!-- Chart + Reconciliation Summary -->
                <div class="row g-4 mb-4">
                    <div class="col-lg-7">
                        <div class="card border-0 shadow-sm rounded-4 p-3 h-100 bg-white">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="fw-bold text-dark mb-0">Daily Gross Sales vs. Audited 6% SST</h6>
                                <div class="d-flex align-items-center gap-3 small">
                                    <span><span class="d-inline-block rounded-circle me-1" style="width: 10px; height: 10px; background-color: #059669;"></span> Gross Sales</span>
                                    <span><span class="d-inline-block rounded-circle me-1" style="width: 10px; height: 10px; background-color: #64748b;"></span> 6% SST</span>
                                </div>
                            </div>
                            <div style="height: 240px;">
                                <canvas id="auditSstChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5">
                        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
                            <h6 class="fw-bold text-dark mb-3">Tax &amp; Channel Audit Summary</h6>
                            <ul class="list-unstyled small mb-0">
                                <li class="d-flex justify-content-between py-2 border-bottom">
                                    <span class="text-muted">Total Gross Sales</span>
                                    <strong class="text-dark">RM <?= number_format($totalSales, 2); ?></strong>
                                </li>
                                <li class="d-flex justify-content-between py-2 border-bottom">
                                    <span class="text-muted">Net Taxable Sales (Excl. SST)</span>
                                    <strong class="text-success">RM <?= number_format(max(0, $totalSales - $totalSst), 2); ?></strong>
                                </li>
                                <li class="d-flex justify-content-between py-2 border-bottom">
                                    <span class="text-muted">Total 6% SST Payable</span>
                                    <strong class="text-primary">RM <?= number_format($totalSst, 2); ?></strong>
                                </li>
                                <li class="d-flex justify-content-between py-2 border-bottom">
                                    <span class="text-muted">DuitNow QR / Cash Split</span>
                                    <span class="fw-semibold text-dark">RM <?= number_format($duitnowSales, 2); ?> / RM <?= number_format($cashSales, 2); ?></span>
                                </li>
                                <li class="d-flex justify-content-between py-2">
                                    <span class="text-muted">B2C vs. B2B Receipts</span>
                                    <span class="fw-semibold text-dark"><?= $b2cCount; ?> B2C &bull; <?= $b2bCount; ?> B2B</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Daily Tax Breakdown Table -->
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
                    <div class="card-header bg-white border-bottom p-3">
                        <h6 class="fw-bold text-dark mb-0">Daily SST Breakdown Ledger</h6>
                    </div>
                    <div class="card-body p-0 table-responsive">
                        <table class="table table-hover align-middle mb-0" id="auditTaxTable">
                            <thead class="table-light text-uppercase text-muted" style="font-size: 11px; letter-spacing: 0.5px;">
                                <tr>
                                    <th class="ps-4 py-3">Date</th>
                                    <th class="text-center">Receipts</th>
                                    <th>Gross Sales (RM)</th>
                                    <th>Net Sales (RM)</th>
                                    <th>SST 6% (RM)</th>
                                    <th class="text-center">Audit Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($dailyTaxLedger)): ?>
                                    <?php foreach ($dailyTaxLedger as $row): ?>
                                        <?php
                                            $gross = (float)$row['gross_sales'];
                                            $sst   = (float)$row['sst_total'];
                                            $net   = max(0, $gross - $sst);
                                        ?>
                                        <tr class="audit-tax-row">
                                            <td class="ps-4 fw-bold text-dark"><?= date('d M Y', strtotime($row['sale_date'])); ?></td>
                                            <td class="text-center fw-semibold"><?= (int)$row['total_receipts']; ?></td>
                                            <td>RM <?= number_format($gross, 2); ?></td>
                                            <td>RM <?= number_format($net, 2); ?></td>
                                            <td class="fw-bold text-primary">RM <?= number_format($sst, 2); ?></td>
                                            <td class="text-center">
                                                <span class="rounded-pill px-3 py-1 fw-semibold small" style="background-color: #dcfce7; color: #16a34a;">
                                                    Verified
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="6" class="text-center text-muted py-5">No tax records found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </main>
    </div>

    <!-- MODAL A: JAKIM Certificate Verification Modal (Read-Only) -->
    <div class="modal fade" id="halalCertModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4 p-4">
                <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-patch-check-fill text-success fs-4"></i>
                        <h5 class="fw-bold text-dark mb-0">JAKIM Certificate Inspection</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="border rounded-3 p-3 bg-light mb-3" style="font-size: 0.9rem;">
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Raw Material:</span>
                        <strong class="text-dark" id="cert_ing_name">--</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Supplier:</span>
                        <strong class="text-dark" id="cert_supplier">--</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">JAKIM Reference No:</span>
                        <span class="font-monospace fw-bold text-dark" id="cert_number">--</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Current Stock:</span>
                        <span class="text-dark" id="cert_stock">--</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Ingredient Expiry:</span>
                        <span class="text-dark" id="cert_item_exp">--</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom">
                        <span class="text-muted">Halal Cert Valid Until:</span>
                        <strong id="cert_exp_date">--</strong>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2">
                        <span class="text-muted">Audit Determination:</span>
                        <span id="cert_status_badge">--</span>
                    </div>
                </div>

                <div class="small text-muted mb-3">
                    <i class="bi bi-info-circle me-1"></i> Inspected by <strong><?= htmlspecialchars($username); ?></strong> (Read-only government verification view).
                </div>

                <button type="button" class="btn btn-success w-100 rounded-3 fw-semibold" data-bs-dismiss="modal">Close Inspection</button>
            </div>
        </div>
    </div>

    <!-- MODAL B: LHDN e-Invoice Inspection Modal (Matches Owner View) -->
    <div class="modal fade" id="inspectInvoiceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg rounded-4 p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-dark">
                        <i class="bi bi-shield-check text-success me-1"></i> e-Invoice Audit Inspection &bull; <span id="insp_header_ref">#INV-1000</span>
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="border rounded-4 p-4 bg-white">
                    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <h4 class="fw-bold text-success mb-0"><i class="bi bi-shield-check"></i> HalalInvois</h4>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">E-INVOICE (01)</span>
                            </div>
                            <div class="fw-bold text-dark">D'Melaka Food &amp; Supplies Sdn Bhd</div>
                            <small class="text-muted">Lot 14, Kawasan Perindustrian Durian Tunggal, 76100 Melaka</small>
                            <div class="small text-muted mt-1">
                                <strong>TIN:</strong> C25881029010 &nbsp;|&nbsp; <strong>SST Reg:</strong> W10-2601-32000145
                            </div>
                        </div>
                        <div class="text-end">
                            <h4 class="fw-bold text-dark mb-0" id="insp_receipt_ref">#INV-1000</h4>
                            <div class="small text-muted" id="insp_datetime">--</div>
                            <div class="mt-2" id="insp_status_badge"></div>
                        </div>
                    </div>

                    <div class="row g-3 bg-light rounded-3 p-3 mb-3">
                        <div class="col-md-6 border-end">
                            <div class="text-uppercase text-muted fw-bold" style="font-size: 11px;">BUYER DETAILS</div>
                            <div class="fw-bold text-dark mt-1" id="insp_buyer_name">--</div>
                            <div class="small text-muted">Buyer TIN: <span class="font-monospace fw-bold" id="insp_buyer_tin">--</span></div>
                        </div>
                        <div class="col-md-6 ps-md-4">
                            <div class="text-uppercase text-muted fw-bold" style="font-size: 11px;">LHDN VALIDATION TOKEN</div>
                            <div class="fw-bold text-dark font-monospace small mt-1 text-truncate" id="insp_lhdn_token">--</div>
                            <div class="small text-muted" id="insp_validated_node">--</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="text-uppercase text-muted fw-bold mb-2" style="font-size: 11px;">LINE ITEMS</div>
                        <table class="table table-sm table-borderless align-middle small mb-0">
                            <thead class="border-bottom text-muted">
                                <tr>
                                    <th>Description</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Amount (RM)</th>
                                </tr>
                            </thead>
                            <tbody id="insp_items_tbody"></tbody>
                        </table>
                    </div>

                    <div class="row align-items-center border-top pt-3">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-3 p-2 border rounded-3 bg-light">
                                <img id="insp_qr_img" src="" alt="LHDN QR" style="width: 80px; height: 80px;" class="border bg-white p-1 rounded">
                                <div style="font-size: 11px;">
                                    <div class="fw-bold text-dark">LHDN Verification QR</div>
                                    <div class="text-muted">UBL 2.1 digital signature &amp; UUID</div>
                                    <div class="font-monospace text-success mt-1 text-truncate" style="max-width: 220px;" id="insp_qr_ref">--</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-5 text-end">
                            <div class="d-flex justify-content-between text-muted small mb-1">
                                <span>Subtotal:</span>
                                <span id="insp_subtotal">RM 0.00</span>
                            </div>
                            <div class="d-flex justify-content-between text-muted small mb-1">
                                <span>SST (6%):</span>
                                <span id="insp_sst">RM 0.00</span>
                            </div>
                            <div class="d-flex justify-content-between fs-5 fw-bold text-dark border-top pt-1">
                                <span>Grand Total:</span>
                                <span id="insp_grand_total">RM 0.00</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mt-3 pt-2">
                    <button type="button" class="btn btn-secondary px-4 rounded-3" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const loginTimestamp = <?= (int)$login_time ?> * 1000;

        // Sidebar Toggle
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('collapsed');
        });

        // Section Switcher
        function switchSection(sectionId, linkEl) {
            document.querySelectorAll('.content-section').forEach(sec => sec.classList.add('d-none'));
            const target = document.getElementById(sectionId);
            if (target) target.classList.remove('d-none');

            document.querySelectorAll('#sidebar .nav-link').forEach(link => link.classList.remove('active'));
            if (linkEl) linkEl.classList.add('active');
        }

        // Live Clock & Session Duration
        function updateDateTimeAndDuration() {
            const now = new Date();
            const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            const dateFormatted = now.toLocaleDateString('en-MY', { day: '2-digit', month: 'short', year: 'numeric' });
            document.getElementById('live-day-date').innerText = `${days[now.getDay()]}, ${dateFormatted}`;
            document.getElementById('live-clock').innerText = now.toLocaleTimeString('en-MY', { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });

            const elapsed = Math.max(0, Math.floor((now.getTime() - loginTimestamp) / 1000));
            const pad = (n) => String(n).padStart(2, '0');
            document.getElementById('live-session-duration').innerText =
                `${pad(Math.floor(elapsed / 3600))}h ${pad(Math.floor((elapsed % 3600) / 60))}m ${pad(elapsed % 60)}s`;
        }
        updateDateTimeAndDuration();
        setInterval(updateDateTimeAndDuration, 1000);

        // Halal Audit Filtering
        let activeHalalStatus = 'all';
        function setHalalStatus(status, btnEl) {
            activeHalalStatus = status;
            document.querySelectorAll('.halal-pill').forEach(b => {
                b.classList.remove('btn-success', 'active');
                b.classList.add('btn-outline-secondary');
            });
            btnEl.classList.remove('btn-outline-secondary');
            btnEl.classList.add('btn-success', 'active');
            applyHalalFilters();
        }

        function applyHalalFilters() {
            const q = (document.getElementById('auditHalalSearch')?.value || '').toLowerCase().trim();
            document.querySelectorAll('.halal-audit-row').forEach(row => {
                const matchStatus = activeHalalStatus === 'all' || row.dataset.status === activeHalalStatus;
                const matchText   = q === '' || (row.dataset.search || '').includes(q);
                row.style.display = (matchStatus && matchText) ? '' : 'none';
            });
        }

        // Open Halal Cert Verification Modal
        function openHalalCertModal(cert) {
            document.getElementById('cert_ing_name').innerText = cert.ingredient_name;
            document.getElementById('cert_supplier').innerText = cert.supplier_name;
            document.getElementById('cert_number').innerText   = cert.halal_cert_no;
            document.getElementById('cert_stock').innerText    = cert.stock;
            document.getElementById('cert_item_exp').innerText = cert.item_expiry_date;
            document.getElementById('cert_exp_date').innerText = `${cert.cert_expiry_date} (${cert.time_notice})`;

            const badgeEl = document.getElementById('cert_status_badge');
            if (cert.status_key === 'expired') {
                badgeEl.innerHTML = `<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1">${cert.status_label}</span>`;
            } else if (cert.status_key === 'expiring') {
                badgeEl.innerHTML = `<span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-1">${cert.status_label}</span>`;
            } else {
                badgeEl.innerHTML = `<span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1">${cert.status_label}</span>`;
            }
            new bootstrap.Modal(document.getElementById('halalCertModal')).show();
        }

        // LHDN Invoice Filtering
        let activeAuditInvStatus = 'all';
        function setAuditInvoiceStatus(status, btnEl) {
            activeAuditInvStatus = status;
            document.querySelectorAll('.inv-audit-pill').forEach(b => {
                b.classList.remove('btn-success', 'active');
                b.classList.add('btn-outline-secondary');
            });
            btnEl.classList.remove('btn-outline-secondary');
            btnEl.classList.add('btn-success', 'active');
            applyAuditInvoiceFilters();
        }

        function applyAuditInvoiceFilters() {
            const q = (document.getElementById('auditInvoiceSearch')?.value || '').toLowerCase().trim();
            document.querySelectorAll('.inv-audit-row').forEach(row => {
                const matchStatus = activeAuditInvStatus === 'all' || row.dataset.status === activeAuditInvStatus;
                const matchText   = q === '' || (row.dataset.search || '').includes(q);
                row.style.display = (matchStatus && matchText) ? '' : 'none';
            });
        }

        // LHDN Invoice Inspection Modal
        function openInspectModal(inv) {
            const isValid  = (inv.status_clean === 'valid');
            const total    = parseFloat(inv.total_amount) || 0;
            const sst      = parseFloat(inv.sst_amount) || 0;
            const subtotal = Math.max(0, total - sst);

            document.getElementById('insp_header_ref').innerText  = inv.ref_no;
            document.getElementById('insp_receipt_ref').innerText = inv.ref_no;
            document.getElementById('insp_datetime').innerText    = new Date(inv.created_at).toLocaleString('en-MY', {
                day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true
            });
            document.getElementById('insp_buyer_name').innerText  = inv.buyer_clean;
            document.getElementById('insp_buyer_tin').innerText   = inv.tin_clean;

            const badgeEl = document.getElementById('insp_status_badge');
            const tokenEl = document.getElementById('insp_lhdn_token');
            if (isValid && inv.lhdn_uuid) {
                badgeEl.innerHTML = '<span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-1">Valid Simulated</span>';
                tokenEl.innerText = inv.lhdn_uuid;
                document.getElementById('insp_validated_node').innerText = 'Validated: ' + (inv.validated_at || inv.created_at) + ' • Sandbox Node MY-02';
                document.getElementById('insp_qr_ref').innerText = 'UUID: ' + inv.lhdn_uuid.substring(0, 18) + '...';
                document.getElementById('insp_qr_img').src = `https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=https://myinvois.hasil.gov.my/uuid/${inv.lhdn_uuid}`;
            } else {
                badgeEl.innerHTML = '<span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-1">Pending Conversion</span>';
                tokenEl.innerText = 'Awaiting UBL 2.1 Conversion';
                document.getElementById('insp_validated_node').innerText = 'Not yet submitted to MyInvois';
                document.getElementById('insp_qr_ref').innerText = 'REF: PENDING';
                document.getElementById('insp_qr_img').src = `https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=PENDING-${inv.ref_no}`;
            }

            document.getElementById('insp_subtotal').innerText    = 'RM ' + subtotal.toFixed(2);
            document.getElementById('insp_sst').innerText         = 'RM ' + sst.toFixed(2);
            document.getElementById('insp_grand_total').innerText = 'RM ' + total.toFixed(2);

            const tbody = document.getElementById('insp_items_tbody');
            tbody.innerHTML = '';
            if (inv.items && inv.items.length > 0) {
                inv.items.forEach(it => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td class="fw-semibold text-dark">${it.product_name || 'Menu Item'}</td>
                        <td class="text-center">${it.quantity}</td>
                        <td class="text-end">RM ${parseFloat(it.subtotal).toFixed(2)}</td>
                    `;
                    tbody.appendChild(tr);
                });
            } else {
                tbody.innerHTML = `<tr><td colspan="3" class="text-muted">POS Order Summary</td></tr>`;
            }
            new bootstrap.Modal(document.getElementById('inspectInvoiceModal')).show();
        }

        // SST Dual-Bar Chart
        const sstChartData = <?= json_encode($dailyTaxChartData); ?>;
        new Chart(document.getElementById('auditSstChart'), {
            type: 'bar',
            data: {
                labels: sstChartData.map(d => d.day_short || d.sale_date),
                datasets: [
                    {
                        label: 'Gross Sales (RM)',
                        data: sstChartData.map(d => d.gross_sales),
                        backgroundColor: '#059669',
                        borderRadius: 4
                    },
                    {
                        label: '6% SST (RM)',
                        data: sstChartData.map(d => d.sst_amount),
                        backgroundColor: '#64748b',
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: (v) => 'RM ' + v }
                    }
                }
            }
        });

        // CSV Export Helpers
        function exportHalalAuditCSV() {
            let csv = "Ingredient,Supplier,JAKIM Cert No,Item Expiry,Cert Expiry,Compliance Status\n";
            document.querySelectorAll('#auditHalalTable tbody tr.halal-audit-row').forEach(row => {
                const cols = row.querySelectorAll('td');
                if (cols.length >= 6) {
                    const ing      = cols[0].querySelector('div').innerText.trim();
                    const supplier = cols[1].innerText.trim();
                    const cert     = cols[2].innerText.trim();
                    const itemExp  = cols[3].innerText.trim();
                    const certExp  = cols[4].querySelector('div').innerText.trim();
                    const status   = cols[5].innerText.trim();
                    csv += `"${ing}","${supplier}","${cert}","${itemExp}","${certExp}","${status}"\n`;
                }
            });
            downloadCSV(csv, `HalalInvois_JAKIM_Audit_${new Date().toISOString().slice(0, 10)}.csv`);
        }

        function exportAuditTaxCSV() {
            let csv = "Date,Receipts,Gross Sales (RM),Net Sales (RM),SST 6% (RM),Status\n";
            document.querySelectorAll('#auditTaxTable tbody tr.audit-tax-row').forEach(row => {
                const cols = row.querySelectorAll('td');
                if (cols.length >= 6) {
                    csv += `"${cols[0].innerText.trim()}",${cols[1].innerText.trim()},${cols[2].innerText.replace('RM','').trim()},${cols[3].innerText.replace('RM','').trim()},${cols[4].innerText.replace('RM','').trim()},"${cols[5].innerText.trim()}"\n`;
                }
            });
            downloadCSV(csv, `HalalInvois_SST_Audit_${new Date().toISOString().slice(0, 10)}.csv`);
        }

        function downloadCSV(content, filename) {
            const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
            const url  = URL.createObjectURL(blob);
            const a    = document.createElement('a');
            a.href     = url;
            a.download = filename;
            a.click();
        }
    </script>
</body>
</html>