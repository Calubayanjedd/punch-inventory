<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
define('PAGE_TITLE', 'Dashboard');

$db = getDB();

// ── Stat totals ──
$totalItems    = $db->query("SELECT COUNT(*) FROM punch_items")->fetchColumn();
$totalQty      = $db->query("SELECT SUM(quantity) FROM punch_items")->fetchColumn() ?: 0;
$lowStock      = $db->query("SELECT COUNT(*) FROM punch_items WHERE quantity <= min_stock AND quantity > 0")->fetchColumn();
$outOfStock    = $db->query("SELECT COUNT(*) FROM punch_items WHERE quantity = 0")->fetchColumn();
$totalValue    = $db->query("SELECT SUM(quantity * unit_price) FROM punch_items")->fetchColumn() ?: 0;

// ── Deliveries ──
$pendingDel   = $db->query("SELECT COUNT(*) FROM deliveries WHERE status='Pending'")->fetchColumn();
$inTransitDel = $db->query("SELECT COUNT(*) FROM deliveries WHERE status='In Transit'")->fetchColumn();
$deliveredDel = $db->query("SELECT COUNT(*) FROM deliveries WHERE status='Delivered'")->fetchColumn();

// ── Movement classification ──
$movingQ = $db->query("
    SELECT pi.id,
        (SELECT MAX(t.transaction_date) FROM transactions t WHERE t.punch_item_id = pi.id) AS last_tx
    FROM punch_items pi
");
$moving = $slow = $nonmoving = 0;
foreach ($movingQ->fetchAll() as $row) {
    $s = getMovementStatus($row['last_tx']);
    if ($s === 'moving')      $moving++;
    elseif ($s === 'slow-moving') $slow++;
    else $nonmoving++;
}

// ── Transactions last 30 days (daily IN/OUT) ──
$dailyStats = $db->query("
    SELECT DATE(transaction_date) AS day,
           transaction_type,
           SUM(ABS(quantity)) AS total
    FROM transactions
    WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
    GROUP BY day, transaction_type
    ORDER BY day
")->fetchAll();

$days = []; $inData = []; $outData = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $days[] = date('M j', strtotime($d));
    $inData[$d]  = 0;
    $outData[$d] = 0;
}
foreach ($dailyStats as $r) {
    if (isset($inData[$r['day']]))  { if ($r['transaction_type'] === 'IN')  $inData[$r['day']]  = (int)$r['total']; }
    if (isset($outData[$r['day']])) { if ($r['transaction_type'] === 'OUT') $outData[$r['day']] = (int)$r['total']; }
}

// ── Material breakdown ──
$matBreakdown = $db->query("SELECT material, COUNT(*) AS cnt FROM punch_items GROUP BY material ORDER BY cnt DESC")->fetchAll();

// ── Recent transactions ──
$recentTx = $db->query("
    SELECT t.*, pi.code_no, pi.material, a.full_name AS admin_name
    FROM transactions t
    JOIN punch_items pi ON t.punch_item_id = pi.id
    LEFT JOIN admins a ON t.admin_id = a.id
    ORDER BY t.transaction_date DESC LIMIT 8
")->fetchAll();

// ── Recent deliveries ──
$recentDel = $db->query("
    SELECT * FROM deliveries ORDER BY created_at DESC LIMIT 5
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<!-- Stat Cards Row 1 -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="card stat-card" style="background:linear-gradient(135deg,#1a3a5c,#224e7a);color:#fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-value"><?= formatNumber($totalItems) ?></div>
                    <div class="stat-label" style="color:rgba(255,255,255,.65);">Total SKU Items</div>
                </div>
                <div class="stat-icon" style="background:rgba(255,255,255,.15);color:#fff;"><i class="bi bi-box-seam"></i></div>
            </div>
            <div class="mt-3 pt-2" style="border-top:1px solid rgba(255,255,255,.15);">
                <span class="stat-change" style="color:rgba(255,255,255,.8);">
                    <i class="bi bi-layers me-1"></i>Total Qty: <?= formatNumber($totalQty) ?> pcs
                </span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card" style="background:linear-gradient(135deg,#1a7a4a,#239c5e);color:#fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-value"><?= $moving ?></div>
                    <div class="stat-label" style="color:rgba(255,255,255,.65);">Moving Items</div>
                </div>
                <div class="stat-icon" style="background:rgba(255,255,255,.15);color:#fff;"><i class="bi bi-arrow-up-circle"></i></div>
            </div>
            <div class="mt-3 pt-2" style="border-top:1px solid rgba(255,255,255,.15);">
                <span class="stat-change" style="color:rgba(255,255,255,.8);">
                    <i class="bi bi-clock me-1"></i>Transacted within 30 days
                </span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card" style="background:linear-gradient(135deg,#b87000,#d4900a);color:#fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-value"><?= $slow ?></div>
                    <div class="stat-label" style="color:rgba(255,255,255,.65);">Slow Moving</div>
                </div>
                <div class="stat-icon" style="background:rgba(255,255,255,.15);color:#fff;"><i class="bi bi-dash-circle"></i></div>
            </div>
            <div class="mt-3 pt-2" style="border-top:1px solid rgba(255,255,255,.15);">
                <span class="stat-change" style="color:rgba(255,255,255,.8);">
                    <i class="bi bi-clock-history me-1"></i>31–90 days no movement
                </span>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card" style="background:linear-gradient(135deg,#c0392b,#e44d3a);color:#fff;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="stat-value"><?= $nonmoving ?></div>
                    <div class="stat-label" style="color:rgba(255,255,255,.65);">Non-Moving</div>
                </div>
                <div class="stat-icon" style="background:rgba(255,255,255,.15);color:#fff;"><i class="bi bi-x-circle"></i></div>
            </div>
            <div class="mt-3 pt-2" style="border-top:1px solid rgba(255,255,255,.15);">
                <span class="stat-change" style="color:rgba(255,255,255,.8);">
                    <i class="bi bi-exclamation-circle me-1"></i>>90 days or never moved
                </span>
            </div>
        </div>
    </div>
</div>

<!-- Stat Cards Row 2 -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card" style="background:#fff;border-left:4px solid #e05c1a;">
            <div class="d-flex justify-content-between">
                <div>
                    <div class="stat-value text-primary" style="font-size:1.6rem;"><?= formatMoney($totalValue) ?></div>
                    <div class="stat-label">Total Inventory Value</div>
                </div>
                <div class="stat-icon bg-warning bg-opacity-15 text-warning"><i class="bi bi-currency-dollar"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card" style="background:#fff;border-left:4px solid #e05c1a;">
            <div class="d-flex justify-content-between">
                <div>
                    <div class="stat-value" style="font-size:1.6rem;color:#c0392b;"><?= formatNumber($outOfStock) ?></div>
                    <div class="stat-label">Out of Stock Items</div>
                </div>
                <div class="stat-icon" style="background:#fde8e8;color:#c0392b;"><i class="bi bi-exclamation-triangle"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card" style="background:#fff;border-left:4px solid #1a7a4a;">
            <div class="d-flex justify-content-between">
                <div>
                    <div class="stat-value" style="font-size:1.6rem;color:#1a7a4a;"><?= formatNumber($deliveredDel) ?></div>
                    <div class="stat-label">Completed Deliveries</div>
                </div>
                <div class="stat-icon" style="background:#d1f5e3;color:#1a7a4a;"><i class="bi bi-truck"></i></div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card" style="background:#fff;border-left:4px solid #b87000;">
            <div class="d-flex justify-content-between">
                <div>
                    <div class="stat-value" style="font-size:1.6rem;color:#b87000;"><?= formatNumber($pendingDel + $inTransitDel) ?></div>
                    <div class="stat-label">Active Deliveries</div>
                </div>
                <div class="stat-icon" style="background:#fff3cd;color:#b87000;"><i class="bi bi-clock-history"></i></div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
    <!-- Transaction Chart -->
    <div class="col-xl-8">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
                <div>
                    <div class="fw-700" style="font-weight:700;">Stock Movement (Last 30 Days)</div>
                    <small class="text-muted">Daily IN vs OUT transactions</small>
                </div>
            </div>
            <div class="card-body px-4 pb-4" style="height:280px;">
                <canvas id="txChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Movement Donut -->
    <div class="col-xl-4">
        <div class="card h-100">
            <div class="card-header py-3 px-4">
                <div class="fw-700" style="font-weight:700;">Movement Classification</div>
                <small class="text-muted">Based on last transaction date</small>
            </div>
            <div class="card-body d-flex flex-column align-items-center justify-content-center px-4 pb-4" style="height:280px;">
                <canvas id="movementChart" style="max-height:200px;"></canvas>
                <div class="d-flex gap-3 mt-3 flex-wrap justify-content-center">
                    <div class="d-flex align-items-center gap-1" style="font-size:.8rem;">
                        <span style="width:12px;height:12px;border-radius:3px;background:#1a7a4a;display:inline-block;"></span>Moving (<?= $moving ?>)
                    </div>
                    <div class="d-flex align-items-center gap-1" style="font-size:.8rem;">
                        <span style="width:12px;height:12px;border-radius:3px;background:#b87000;display:inline-block;"></span>Slow (<?= $slow ?>)
                    </div>
                    <div class="d-flex align-items-center gap-1" style="font-size:.8rem;">
                        <span style="width:12px;height:12px;border-radius:3px;background:#c0392b;display:inline-block;"></span>Non (<?= $nonmoving ?>)
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tables Row -->
<div class="row g-3">
    <!-- Recent Transactions -->
    <div class="col-xl-7">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
                <div class="fw-700" style="font-weight:700;">Recent Transactions</div>
                <a href="<?= getBaseUrl() ?>/pages/transactions.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-custom mb-0">
                    <thead><tr>
                        <th>Code</th><th>Type</th><th>Qty</th><th>Date</th><th>Ref#</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($recentTx as $tx): ?>
                    <tr>
                        <td><code><?= sanitize($tx['code_no']) ?></code></td>
                        <td>
                            <?php if ($tx['transaction_type'] === 'IN'): ?>
                                <span class="badge bg-success">IN</span>
                            <?php elseif ($tx['transaction_type'] === 'OUT'): ?>
                                <span class="badge bg-danger">OUT</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">ADJ</span>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= $tx['transaction_type'] === 'OUT' ? '-' : '+' ?><?= formatNumber($tx['quantity']) ?></strong></td>
                        <td class="text-muted" style="font-size:.8rem;"><?= date('M j, Y', strtotime($tx['transaction_date'])) ?></td>
                        <td><small class="text-muted"><?= sanitize($tx['reference_no'] ?? '—') ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Recent Deliveries -->
    <div class="col-xl-5">
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
                <div class="fw-700" style="font-weight:700;">Recent Deliveries</div>
                <a href="<?= getBaseUrl() ?>/pages/deliveries.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-custom mb-0">
                    <thead><tr>
                        <th>Del#</th><th>Recipient</th><th>Status</th><th>Date</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($recentDel as $d): ?>
                    <?php
                        $badgeClass = match($d['status']) {
                            'Delivered'  => 'bg-success',
                            'In Transit' => 'bg-primary',
                            'Pending'    => 'bg-warning text-dark',
                            default      => 'bg-secondary',
                        };
                    ?>
                    <tr>
                        <td><code style="font-size:.75rem;"><?= sanitize($d['delivery_no']) ?></code></td>
                        <td style="max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= sanitize($d['recipient']) ?></td>
                        <td><span class="badge <?= $badgeClass ?>"><?= sanitize($d['status']) ?></span></td>
                        <td style="font-size:.8rem;color:#7a8fa6;"><?= $d['delivery_date'] ? date('M j', strtotime($d['delivery_date'])) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$extraJS = '<script>
// Transaction Chart
const txCtx = document.getElementById("txChart").getContext("2d");
new Chart(txCtx, {
    type: "bar",
    data: {
        labels: ' . json_encode(array_values($days)) . ',
        datasets: [{
            label: "Stock IN",
            data: ' . json_encode(array_values($inData)) . ',
            backgroundColor: "rgba(26,122,74,.75)",
            borderRadius: 4,
        },{
            label: "Stock OUT",
            data: ' . json_encode(array_values($outData)) . ',
            backgroundColor: "rgba(192,57,43,.75)",
            borderRadius: 4,
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: "top", labels: { font: { family: "Sora", size: 11 } } } },
        scales: {
            x: { ticks: { maxTicksLimit: 10, font: { size: 10 } }, grid: { display: false } },
            y: { beginAtZero: true, ticks: { font: { size: 10 } }, grid: { color: "#f0f3f9" } }
        }
    }
});

// Movement Donut
const mvCtx = document.getElementById("movementChart").getContext("2d");
new Chart(mvCtx, {
    type: "doughnut",
    data: {
        labels: ["Moving","Slow Moving","Non-Moving"],
        datasets: [{
            data: [' . $moving . ',' . $slow . ',' . $nonmoving . '],
            backgroundColor: ["#1a7a4a","#b87000","#c0392b"],
            borderWidth: 0,
        }]
    },
    options: {
        responsive: true, maintainAspectRatio: false, cutout: "70%",
        plugins: { legend: { display: false } }
    }
});
</script>';
require_once __DIR__ . '/../includes/footer.php';
?>
