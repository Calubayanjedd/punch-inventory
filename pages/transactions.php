<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
define('PAGE_TITLE', 'Transactions');

$db    = getDB();
$admin = getCurrentAdmin();
$action = $_GET['action'] ?? 'list';

// ── SAVE TRANSACTION ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $itemId  = (int)($_POST['punch_item_id'] ?? 0);
    $type    = $_POST['transaction_type'] ?? '';
    $qty     = (int)($_POST['quantity'] ?? 0);
    $ref     = trim($_POST['reference_no'] ?? '');
    $notes   = trim($_POST['notes'] ?? '');

    if (!$itemId || !in_array($type, ['IN','OUT','ADJUST']) || $qty <= 0) {
        setFlash('danger', 'Please fill in all required fields with valid values.');
        redirect(getBaseUrl() . '/pages/transactions.php?action=add&item_id=' . $itemId);
    }

    // Fetch current qty
    $itemStmt = $db->prepare("SELECT quantity, code_no FROM punch_items WHERE id = ?");
    $itemStmt->execute([$itemId]);
    $punchItem = $itemStmt->fetch();

    if (!$punchItem) { setFlash('danger', 'Item not found.'); redirect(getBaseUrl() . '/pages/transactions.php'); }

    // Check stock for OUT
    if ($type === 'OUT' && $punchItem['quantity'] < $qty) {
        setFlash('danger', 'Insufficient stock. Current quantity: ' . $punchItem['quantity']);
        redirect(getBaseUrl() . '/pages/transactions.php?action=add&item_id=' . $itemId);
    }

    // Update quantity
    $qtyChange = match($type) {
        'IN'     => $qty,
        'OUT'    => -$qty,
        'ADJUST' => $qty - $punchItem['quantity'],
        default  => 0
    };
    $actualQty = $type === 'ADJUST' ? $qty : abs($qty);

    $db->prepare("UPDATE punch_items SET quantity = quantity + ? WHERE id = ?")->execute([$qtyChange, $itemId]);
    $db->prepare("INSERT INTO transactions (punch_item_id, transaction_type, quantity, reference_no, notes, admin_id)
                  VALUES (?, ?, ?, ?, ?, ?)")->execute([$itemId, $type, $actualQty, $ref, $notes, $admin['id']]);

    setFlash('success', "Transaction recorded: {$type} {$actualQty} pcs of {$punchItem['code_no']}.");
    redirect(getBaseUrl() . '/pages/transactions.php');
}

// ── LIST ──
$typeFilter = trim($_GET['type'] ?? '');
$dateFrom   = trim($_GET['date_from'] ?? '');
$dateTo     = trim($_GET['date_to'] ?? '');

$where = []; $params = [];
if ($typeFilter) { $where[] = "t.transaction_type = ?"; $params[] = $typeFilter; }
if ($dateFrom)   { $where[] = "DATE(t.transaction_date) >= ?"; $params[] = $dateFrom; }
if ($dateTo)     { $where[] = "DATE(t.transaction_date) <= ?"; $params[] = $dateTo; }
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$txList = $db->prepare("
    SELECT t.*, pi.code_no, pi.material, pi.punch_type, a.full_name AS admin_name
    FROM transactions t
    JOIN punch_items pi ON t.punch_item_id = pi.id
    LEFT JOIN admins a ON t.admin_id = a.id
    $whereSQL ORDER BY t.transaction_date DESC LIMIT 200
");
$txList->execute($params);
$transactions = $txList->fetchAll();

// Items for form select
$allItems = $db->query("SELECT id, code_no, material, quantity FROM punch_items ORDER BY code_no")->fetchAll();
$preItemId = (int)($_GET['item_id'] ?? 0);

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<?php if ($action === 'add'): ?>
<!-- ── ADD TRANSACTION FORM ── -->
<div class="row justify-content-center">
<div class="col-xl-7 col-lg-8">
<div class="card">
<div class="card-header d-flex align-items-center gap-2 py-3 px-4">
    <i class="bi bi-arrow-left-right text-primary"></i>
    <span class="fw-700" style="font-weight:700;">Record New Transaction</span>
</div>
<div class="card-body px-4 py-4">
<form method="POST">
<div class="row g-3">
    <div class="col-12">
        <label class="form-label">Punch Item <span class="text-danger">*</span></label>
        <select name="punch_item_id" class="form-select" id="itemSelect" required onchange="updateStock(this)">
            <option value="">— Select Item —</option>
            <?php foreach ($allItems as $it): ?>
            <option value="<?= $it['id'] ?>" data-qty="<?= $it['quantity'] ?>"
                <?= $preItemId == $it['id'] ? 'selected' : '' ?>>
                <?= sanitize($it['code_no']) ?> [<?= sanitize($it['material']) ?>] — Stock: <?= $it['quantity'] ?> pcs
            </option>
            <?php endforeach; ?>
        </select>
        <div class="form-text" id="stockInfo"></div>
    </div>

    <div class="col-md-4">
        <label class="form-label">Transaction Type <span class="text-danger">*</span></label>
        <select name="transaction_type" class="form-select" required id="txType">
            <option value="IN">IN — Add Stock</option>
            <option value="OUT">OUT — Dispatch / Issue</option>
            <option value="ADJUST">ADJUST — Set Exact Qty</option>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label">Quantity <span class="text-danger">*</span></label>
        <input type="number" name="quantity" class="form-control" min="1" required placeholder="0" id="qtyInput">
        <div class="form-text" id="adjustHint" style="display:none;">Enter the new exact stock level.</div>
    </div>
    <div class="col-md-4">
        <label class="form-label">Reference No.</label>
        <input type="text" name="reference_no" class="form-control" placeholder="e.g. PO-2025-001">
    </div>
    <div class="col-12">
        <label class="form-label">Notes</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Optional remarks…"></textarea>
    </div>
</div>
<div class="d-flex gap-2 mt-4 pt-2 border-top">
    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check-lg me-1"></i>Record Transaction</button>
    <a href="<?= getBaseUrl() ?>/pages/transactions.php" class="btn btn-outline-secondary px-4">Cancel</a>
</div>
</form>
</div>
</div>
</div></div>

<script>
function updateStock(sel) {
    const opt = sel.options[sel.selectedIndex];
    const qty = opt.dataset.qty;
    const info = document.getElementById('stockInfo');
    if (qty !== undefined) {
        info.innerHTML = 'Current stock: <strong>' + qty + ' pcs</strong>';
        info.className = 'form-text text-' + (qty == 0 ? 'danger' : qty < 5 ? 'warning' : 'success');
    }
}
document.getElementById('txType').addEventListener('change', function() {
    const hint = document.getElementById('adjustHint');
    hint.style.display = this.value === 'ADJUST' ? 'block' : 'none';
    document.getElementById('qtyInput').placeholder = this.value === 'ADJUST' ? 'New exact quantity' : '0';
});
// Init
if (document.getElementById('itemSelect').value) updateStock(document.getElementById('itemSelect'));
</script>

<?php else: ?>
<!-- ── TRANSACTION LIST ── -->
<div class="d-flex align-items-center justify-content-between mb-3">
    <div></div>
    <a href="?action=add" class="btn btn-accent btn-sm"><i class="bi bi-plus-lg me-1"></i>New Transaction</a>
</div>

<!-- Filters -->
<div class="card mb-3">
<div class="card-body py-3 px-4">
<form method="GET" class="row g-2 align-items-end">
    <div class="col-sm-3">
        <label class="form-label mb-1">Type</label>
        <select name="type" class="form-select form-select-sm">
            <option value="">All Types</option>
            <option value="IN"     <?= $typeFilter==='IN'?'selected':'' ?>>IN</option>
            <option value="OUT"    <?= $typeFilter==='OUT'?'selected':'' ?>>OUT</option>
            <option value="ADJUST" <?= $typeFilter==='ADJUST'?'selected':'' ?>>ADJUST</option>
        </select>
    </div>
    <div class="col-sm-3">
        <label class="form-label mb-1">From Date</label>
        <input type="date" name="date_from" class="form-control form-control-sm" value="<?= sanitize($dateFrom) ?>">
    </div>
    <div class="col-sm-3">
        <label class="form-label mb-1">To Date</label>
        <input type="date" name="date_to" class="form-control form-control-sm" value="<?= sanitize($dateTo) ?>">
    </div>
    <div class="col-sm-3 d-flex gap-1">
        <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-funnel"></i> Filter</button>
        <a href="?" class="btn btn-outline-secondary btn-sm flex-fill"><i class="bi bi-x"></i></a>
    </div>
</form>
</div>
</div>

<div class="card">
<div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
    <div>
        <span class="fw-700" style="font-weight:700;">Transaction History</span>
        <span class="badge bg-primary ms-2"><?= count($transactions) ?></span>
    </div>
</div>
<div class="table-responsive">
<table class="table table-custom mb-0">
<thead><tr>
    <th>#</th>
    <th>Date & Time</th>
    <th>Code No.</th>
    <th>Material</th>
    <th>Type</th>
    <th class="text-center">Qty</th>
    <th>Reference</th>
    <th>Notes</th>
    <th>By</th>
</tr></thead>
<tbody>
<?php foreach ($transactions as $tx): ?>
<tr>
    <td class="text-muted" style="font-size:.78rem;"><?= $tx['id'] ?></td>
    <td style="font-size:.8rem;"><?= date('M j, Y H:i', strtotime($tx['transaction_date'])) ?></td>
    <td><code><?= sanitize($tx['code_no']) ?></code></td>
    <td><span class="badge bg-primary bg-opacity-15 text-primary"><?= sanitize($tx['material']) ?></span></td>
    <td>
        <?php if ($tx['transaction_type'] === 'IN'): ?>
            <span class="badge bg-success">IN</span>
        <?php elseif ($tx['transaction_type'] === 'OUT'): ?>
            <span class="badge bg-danger">OUT</span>
        <?php else: ?>
            <span class="badge bg-secondary">ADJUST</span>
        <?php endif; ?>
    </td>
    <td class="text-center fw-bold <?= $tx['transaction_type']==='OUT'?'text-danger':'text-success' ?>">
        <?= $tx['transaction_type']==='OUT'?'-':'+' ?><?= formatNumber($tx['quantity']) ?>
    </td>
    <td><small class="text-muted"><?= sanitize($tx['reference_no'] ?? '—') ?></small></td>
    <td><small class="text-muted"><?= sanitize($tx['notes'] ?? '—') ?></small></td>
    <td><small><?= sanitize($tx['admin_name'] ?? '—') ?></small></td>
</tr>
<?php endforeach; ?>
<?php if (!$transactions): ?>
<tr><td colspan="9" class="text-center text-muted py-5">
    <i class="bi bi-arrow-left-right fs-2 d-block mb-2"></i>No transactions found.
</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
