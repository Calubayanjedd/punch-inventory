<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
define('PAGE_TITLE', 'Reports');

$db = getDB();

// ── Summary stats ──
$totalItems   = $db->query("SELECT COUNT(*) FROM punch_items")->fetchColumn();
$totalQty     = $db->query("SELECT COALESCE(SUM(quantity),0) FROM punch_items")->fetchColumn();
$totalValue   = $db->query("SELECT COALESCE(SUM(quantity * unit_price),0) FROM punch_items")->fetchColumn();
$outOfStock   = $db->query("SELECT COUNT(*) FROM punch_items WHERE quantity = 0")->fetchColumn();
$lowStock     = $db->query("SELECT COUNT(*) FROM punch_items WHERE quantity > 0 AND quantity <= min_stock")->fetchColumn();

// ── Movement by material ──
$allItems = $db->query("
    SELECT pi.*, (SELECT MAX(t.transaction_date) FROM transactions t WHERE t.punch_item_id = pi.id) AS last_tx
    FROM punch_items pi
")->fetchAll();

$byMaterial = []; $byType = [];
$mvCount = ['moving'=>0,'slow-moving'=>0,'non-moving'=>0];
foreach ($allItems as $it) {
    $mv = getMovementStatus($it['last_tx']);
    $mvCount[$mv]++;
    $mat = $it['material'] ?: 'Unknown';
    $typ = $it['punch_type'] ?: 'Unknown';
    if (!isset($byMaterial[$mat])) $byMaterial[$mat] = ['qty'=>0,'value'=>0,'items'=>0];
    $byMaterial[$mat]['qty']   += $it['quantity'];
    $byMaterial[$mat]['value'] += $it['quantity'] * $it['unit_price'];
    $byMaterial[$mat]['items']++;
    if (!isset($byType[$typ])) $byType[$typ] = ['qty'=>0,'value'=>0,'items'=>0];
    $byType[$typ]['qty']   += $it['quantity'];
    $byType[$typ]['value'] += $it['quantity'] * $it['unit_price'];
    $byType[$typ]['items']++;
}

// ── Monthly IN/OUT for the year ──
$monthly = $db->query("
    SELECT MONTH(transaction_date) AS m, transaction_type, SUM(quantity) AS total
    FROM transactions
    WHERE YEAR(transaction_date) = YEAR(CURDATE())
    GROUP BY m, transaction_type ORDER BY m
")->fetchAll();

$months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$monthIn = array_fill(0, 12, 0);
$monthOut = array_fill(0, 12, 0);
foreach ($monthly as $r) {
    $idx = $r['m'] - 1;
    if ($r['transaction_type'] === 'IN')  $monthIn[$idx]  = (int)$r['total'];
    if ($r['transaction_type'] === 'OUT') $monthOut[$idx] = (int)$r['total'];
}

// ── Low stock items ──
$lowStockItems = $db->query("
    SELECT *, (quantity / NULLIF(min_stock,0) * 100) AS pct
    FROM punch_items WHERE quantity <= min_stock ORDER BY quantity ASC LIMIT 20
")->fetchAll();

// ── Top moving items ──
$topMoving = $db->query("
    SELECT pi.code_no, pi.material, pi.quantity,
           COALESCE(SUM(t.quantity),0) AS total_out,
           MAX(t.transaction_date) AS last_tx
    FROM punch_items pi
    LEFT JOIN transactions t ON t.punch_item_id = pi.id AND t.transaction_type = 'OUT'
    GROUP BY pi.id ORDER BY total_out DESC LIMIT 10
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<!-- Summary row -->
<div class="row g-3 mb-4">
    <?php
    $summCards = [
        ['Total Items', $totalItems, 'bi-box-seam', '#1a3a5c'],
        ['Total Qty (pcs)', formatNumber($totalQty), 'bi-layers', '#1a7a4a'],
        ['Inventory Value', formatMoney($totalValue), 'bi-currency-dollar', '#b87000'],
        ['Out of Stock', $outOfStock, 'bi-exclamation-triangle', '#c0392b'],
        ['Low Stock', $lowStock, 'bi-arrow-down-circle', '#e05c1a'],
    ];
    foreach ($summCards as [$lbl, $val, $ico, $clr]):
    ?>
    <div class="col-6 col-xl">
        <div class="card stat-card" style="background:#fff;border-top:3px solid <?= $clr ?>;">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <div class="stat-value" style="color:<?= $clr ?>;font-size:1.4rem;"><?= $val ?></div>
                    <div class="stat-label"><?= $lbl ?></div>
                </div>
                <div class="stat-icon" style="background:<?= $clr ?>22;color:<?= $clr ?>;"><i class="bi <?= $ico ?>"></i></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Charts -->
<div class="row g-3 mb-4">
    <div class="col-xl-8">
        <div class="card">
            <div class="card-header py-3 px-4">
                <div class="fw-700" style="font-weight:700;">Monthly Stock Movement — <?= date('Y') ?></div>
                <small class="text-muted">Total IN vs OUT per month</small>
            </div>
            <div class="card-body px-4" style="height:260px;">
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card">
            <div class="card-header py-3 px-4">
                <div class="fw-700" style="font-weight:700;">By Punch Type</div>
            </div>
            <div class="card-body px-4" style="height:260px;">
                <canvas id="typeChart"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Tables -->
<div class="row g-3 mb-4">
    <!-- By Material -->
    <div class="col-xl-6">
        <div class="card">
            <div class="card-header py-3 px-4 fw-700" style="font-weight:700;">Stock by Material</div>
            <div class="table-responsive">
            <table class="table table-custom mb-0">
            <thead><tr><th>Material</th><th class="text-center">SKUs</th><th class="text-center">Total Qty</th><th class="text-end">Value</th></tr></thead>
            <tbody>
            <?php foreach ($byMaterial as $mat => $d): ?>
            <tr>
                <td><span class="badge bg-primary bg-opacity-15 text-primary"><?= sanitize($mat) ?></span></td>
                <td class="text-center"><?= $d['items'] ?></td>
                <td class="text-center fw-bold"><?= formatNumber($d['qty']) ?></td>
                <td class="text-end"><?= formatMoney($d['value']) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
            </table>
            </div>
        </div>
    </div>

    <!-- Low Stock Alert -->
    <div class="col-xl-6">
        <div class="card">
            <div class="card-header py-3 px-4 d-flex justify-content-between">
                <span class="fw-700" style="font-weight:700;">⚠️ Low / Out of Stock Alert</span>
                <span class="badge bg-danger"><?= count($lowStockItems) ?></span>
            </div>
            <div class="table-responsive">
            <table class="table table-custom mb-0">
            <thead><tr><th>Code No.</th><th class="text-center">Qty</th><th>Min Level</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($lowStockItems as $it): ?>
            <tr>
                <td><code style="font-size:.78rem;"><?= sanitize($it['code_no']) ?></code></td>
                <td class="text-center fw-bold <?= $it['quantity']==0?'text-danger':'text-warning' ?>"><?= $it['quantity'] ?></td>
                <td class="text-muted"><?= $it['min_stock'] ?></td>
                <td><?= $it['quantity']==0 ? '<span class="badge bg-danger">Out of Stock</span>' : '<span class="badge bg-warning text-dark">Low Stock</span>' ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$lowStockItems): ?>
            <tr><td colspan="4" class="text-center text-muted py-3"><i class="bi bi-check-circle text-success me-1"></i>All items are well stocked!</td></tr>
            <?php endif; ?>
            </tbody>
            </table>
            </div>
        </div>
    </div>
</div>

<!-- Top Moving Items -->
<div class="card mb-4">
    <div class="card-header py-3 px-4 fw-700" style="font-weight:700;">Top 10 Most Dispatched Items (All Time)</div>
    <div class="table-responsive">
    <table class="table table-custom mb-0">
    <thead><tr><th>#</th><th>Code No.</th><th>Material</th><th class="text-center">Total Dispatched</th><th class="text-center">Current Stock</th><th>Last Transaction</th><th>Movement</th></tr></thead>
    <tbody>
    <?php foreach ($topMoving as $i => $it): ?>
    <tr>
        <td class="text-muted fw-semibold"><?= $i+1 ?></td>
        <td><code><?= sanitize($it['code_no']) ?></code></td>
        <td><span class="badge bg-primary bg-opacity-15 text-primary"><?= sanitize($it['material']) ?></span></td>
        <td class="text-center fw-bold"><?= formatNumber($it['total_out']) ?> pcs</td>
        <td class="text-center"><?= formatNumber($it['quantity']) ?></td>
        <td><small class="text-muted"><?= $it['last_tx'] ? date('M j, Y', strtotime($it['last_tx'])) : '—' ?></small></td>
        <td><?= getMovementBadge(getMovementStatus($it['last_tx'])) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
    </table>
    </div>
</div>

<?php
$typeLabels = json_encode(array_keys($byType));
$typeQtys   = json_encode(array_column(array_values($byType), 'qty'));

$extraJS = '<script>
// Monthly Chart
new Chart(document.getElementById("monthlyChart").getContext("2d"), {
    type: "line",
    data: {
        labels: ' . json_encode($months) . ',
        datasets: [{
            label: "IN",
            data: ' . json_encode($monthIn) . ',
            borderColor: "#1a7a4a", backgroundColor: "rgba(26,122,74,.1)",
            borderWidth: 2, tension: .4, fill: true, pointRadius: 4,
        },{
            label: "OUT",
            data: ' . json_encode($monthOut) . ',
            borderColor: "#c0392b", backgroundColor: "rgba(192,57,43,.1)",
            borderWidth: 2, tension: .4, fill: true, pointRadius: 4,
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: "top", labels: { font: { family: "Sora", size: 11 } } } },
        scales: {
            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
            y: { beginAtZero: true, grid: { color: "#f0f3f9" }, ticks: { font: { size: 10 } } }
        }
    }
});

// Type Chart
new Chart(document.getElementById("typeChart").getContext("2d"), {
    type: "pie",
    data: {
        labels: ' . $typeLabels . ',
        datasets: [{
            data: ' . $typeQtys . ',
            backgroundColor: ["#1a3a5c","#1a7a4a","#e05c1a","#b87000","#c0392b","#6c757d"],
            borderWidth: 2, borderColor: "#fff",
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: "bottom", labels: { font: { family: "Sora", size: 10 }, boxWidth: 12 } } }
    }
});
</script>';

require_once __DIR__ . '/../includes/footer.php';
?>
