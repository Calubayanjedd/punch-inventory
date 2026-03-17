<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$status = $_GET['status'] ?? 'moving';
$validStatuses = ['moving','slow-moving','non-moving'];
if (!in_array($status, $validStatuses)) $status = 'moving';

$titles = [
    'moving'      => 'Moving Items',
    'slow-moving' => 'Slow Moving Items',
    'non-moving'  => 'Non-Moving Items',
];
define('PAGE_TITLE', $titles[$status]);

$db = getDB();

// Fetch all items with their last transaction date
$allItems = $db->query("
    SELECT pi.*,
        (SELECT MAX(t.transaction_date) FROM transactions t WHERE t.punch_item_id = pi.id) AS last_tx,
        (SELECT COUNT(*) FROM transactions t WHERE t.punch_item_id = pi.id) AS tx_count
    FROM punch_items pi
    ORDER BY pi.code_no
")->fetchAll();

// Filter by movement status
$items = array_filter($allItems, fn($r) => getMovementStatus($r['last_tx']) === $status);
$items = array_values($items);

// Counts for tabs
$counts = ['moving'=>0,'slow-moving'=>0,'non-moving'=>0];
foreach ($allItems as $r) {
    $s = getMovementStatus($r['last_tx']);
    $counts[$s]++;
}

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<!-- Tab Nav -->
<div class="mb-4">
    <ul class="nav nav-pills gap-2">
        <li class="nav-item">
            <a href="?status=moving" class="nav-link d-flex align-items-center gap-2 <?= $status==='moving'?'active':'bg-white text-dark border' ?>" style="border-radius:10px;">
                <i class="bi bi-arrow-up-circle-fill text-success"></i>
                Moving
                <span class="badge <?= $status==='moving'?'bg-white text-success':'bg-success' ?>"><?= $counts['moving'] ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?status=slow-moving" class="nav-link d-flex align-items-center gap-2 <?= $status==='slow-moving'?'active':'bg-white text-dark border' ?>" style="border-radius:10px;">
                <i class="bi bi-dash-circle-fill text-warning"></i>
                Slow Moving
                <span class="badge <?= $status==='slow-moving'?'bg-white text-warning':'bg-warning' ?>"><?= $counts['slow-moving'] ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a href="?status=non-moving" class="nav-link d-flex align-items-center gap-2 <?= $status==='non-moving'?'active':'bg-white text-dark border' ?>" style="border-radius:10px;">
                <i class="bi bi-x-circle-fill text-danger"></i>
                Non-Moving
                <span class="badge <?= $status==='non-moving'?'bg-white text-danger':'bg-danger' ?>"><?= $counts['non-moving'] ?></span>
            </a>
        </li>
    </ul>
</div>

<!-- Info Banner -->
<?php
$bannerInfo = [
    'moving'      => ['bg'=>'#d1f5e3','border'=>'#1a7a4a','icon'=>'bi-arrow-up-circle-fill','color'=>'#1a7a4a','desc'=>'Items with transactions within the last <strong>30 days</strong>. These are active, high-demand items.'],
    'slow-moving' => ['bg'=>'#fff3cd','border'=>'#b87000','icon'=>'bi-dash-circle-fill','color'=>'#b87000','desc'=>'Items with last transaction between <strong>31 and 90 days ago</strong>. Consider reviewing reorder plans.'],
    'non-moving'  => ['bg'=>'#fde8e8','border'=>'#c0392b','icon'=>'bi-x-circle-fill','color'=>'#c0392b','desc'=>'Items with <strong>no transactions in over 90 days</strong>, or never transacted. Review for disposal or write-off.'],
];
$bi = $bannerInfo[$status];
?>
<div class="d-flex align-items-start gap-2 p-3 rounded-3 mb-4" style="background:<?= $bi['bg'] ?>;border-left:4px solid <?= $bi['border'] ?>;">
    <i class="bi <?= $bi['icon'] ?> fs-5 mt-1" style="color:<?= $bi['color'] ?>;"></i>
    <div style="color:<?= $bi['color'] ?>;font-size:.875rem;"><?= $bi['desc'] ?></div>
</div>

<!-- Table -->
<div class="card">
<div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
    <div>
        <span class="fw-700" style="font-weight:700;"><?= $titles[$status] ?></span>
        <span class="badge bg-primary ms-2"><?= count($items) ?></span>
    </div>
</div>
<div class="table-responsive">
<table class="table table-custom mb-0">
<thead><tr>
    <th>Code No.</th>
    <th>Material</th>
    <th>Punch Type</th>
    <th>Shape</th>
    <th class="text-center">Qty</th>
    <th>Last Transaction</th>
    <th>Days Since Move</th>
    <th>Total Tx</th>
    <th>Value</th>
    <th>Actions</th>
</tr></thead>
<tbody>
<?php foreach ($items as $it):
    $days = $it['last_tx'] ? (int) floor((time() - strtotime($it['last_tx'])) / 86400) : null;
    $value = $it['quantity'] * $it['unit_price'];
?>
<tr>
    <td><code><?= sanitize($it['code_no']) ?></code></td>
    <td><span class="badge bg-primary bg-opacity-15 text-primary"><?= sanitize($it['material']) ?></span></td>
    <td><?= sanitize($it['punch_type']) ?></td>
    <td><span class="badge bg-secondary bg-opacity-15 text-dark"><?= sanitize($it['shape']) ?></span></td>
    <td class="text-center fw-bold"><?= formatNumber($it['quantity']) ?></td>
    <td>
        <?php if ($it['last_tx']): ?>
            <span style="font-size:.82rem;"><?= date('M j, Y', strtotime($it['last_tx'])) ?></span>
        <?php else: ?>
            <span class="text-muted" style="font-size:.82rem;">Never</span>
        <?php endif; ?>
    </td>
    <td>
        <?php if ($days !== null): ?>
            <span class="fw-semibold <?= $days>90?'text-danger':($days>30?'text-warning':'text-success') ?>">
                <?= $days ?> days
            </span>
        <?php else: ?>
            <span class="text-muted">—</span>
        <?php endif; ?>
    </td>
    <td class="text-muted"><?= $it['tx_count'] ?></td>
    <td><?= formatMoney($value) ?></td>
    <td>
        <div class="d-flex gap-1">
            <a href="<?= getBaseUrl() ?>/pages/items.php?action=edit&id=<?= $it['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                <i class="bi bi-pencil"></i>
            </a>
            <a href="<?= getBaseUrl() ?>/pages/transactions.php?action=add&item_id=<?= $it['id'] ?>" class="btn btn-sm btn-outline-success" title="Record Transaction">
                <i class="bi bi-arrow-left-right"></i>
            </a>
        </div>
    </td>
</tr>
<?php endforeach; ?>
<?php if (!$items): ?>
<tr><td colspan="10" class="text-center text-muted py-5">
    <i class="bi bi-check-circle fs-2 d-block mb-2 text-success"></i>
    No <?= $titles[$status] ?> found. Great!
</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
