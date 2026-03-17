<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
define('PAGE_TITLE', 'Deliveries');

$db    = getDB();
$admin = getCurrentAdmin();
$action = $_GET['action'] ?? 'list';
$id     = (int)($_GET['id'] ?? 0);

// ── UPDATE STATUS ──
if ($action === 'status' && $id && isset($_GET['s'])) {
    $newStatus = $_GET['s'];
    $allowed   = ['Pending','In Transit','Delivered','Cancelled'];
    if (in_array($newStatus, $allowed)) {
        $db->prepare("UPDATE deliveries SET status = ? WHERE id = ?")->execute([$newStatus, $id]);

        // If delivered → log OUT transactions for each item
        if ($newStatus === 'Delivered') {
            $items = $db->prepare("SELECT * FROM delivery_items WHERE delivery_id = ?");
            $items->execute([$id]);
            foreach ($items->fetchAll() as $di) {
                $item = $db->prepare("SELECT quantity FROM punch_items WHERE id = ?");
                $item->execute([$di['punch_item_id']]);
                $current = $item->fetchColumn();
                $deduct  = min($di['quantity'], $current);
                if ($deduct > 0) {
                    $db->prepare("UPDATE punch_items SET quantity = quantity - ? WHERE id = ?")->execute([$deduct, $di['punch_item_id']]);
                    $db->prepare("INSERT INTO transactions (punch_item_id, transaction_type, quantity, reference_no, notes, admin_id)
                                  VALUES (?, 'OUT', ?, ?, 'Auto-deducted on delivery', ?)")
                       ->execute([$di['punch_item_id'], $deduct, "DEL-{$id}", $admin['id']]);
                }
            }
        }
        setFlash('success', "Delivery status updated to {$newStatus}.");
    }
    redirect(getBaseUrl() . '/pages/deliveries.php');
}

// ── DELETE ──
if ($action === 'delete' && $id) {
    $db->prepare("DELETE FROM deliveries WHERE id = ?")->execute([$id]);
    setFlash('success', 'Delivery record deleted.');
    redirect(getBaseUrl() . '/pages/deliveries.php');
}

// ── SAVE DELIVERY ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $delNo       = trim($_POST['delivery_no'] ?? '');
    $recipient   = trim($_POST['recipient'] ?? '');
    $destination = trim($_POST['destination'] ?? '');
    $delDate     = $_POST['delivery_date'] ?? '';
    $status      = $_POST['status'] ?? 'Pending';
    $notes       = trim($_POST['notes'] ?? '');

    $itemIds = $_POST['item_ids'] ?? [];
    $qtys    = $_POST['item_qtys'] ?? [];

    if (!$delNo || !$recipient) {
        setFlash('danger', 'Delivery No. and Recipient are required.');
        redirect(getBaseUrl() . '/pages/deliveries.php?action=add');
    }

    try {
        if ($id) {
            $db->prepare("UPDATE deliveries SET delivery_no=?, recipient=?, destination=?, delivery_date=?, status=?, notes=? WHERE id=?")
               ->execute([$delNo, $recipient, $destination, $delDate ?: null, $status, $notes, $id]);
            $db->prepare("DELETE FROM delivery_items WHERE delivery_id = ?")->execute([$id]);
        } else {
            $db->prepare("INSERT INTO deliveries (delivery_no, recipient, destination, delivery_date, status, notes, admin_id)
                          VALUES (?,?,?,?,?,?,?)")
               ->execute([$delNo, $recipient, $destination, $delDate ?: null, $status, $notes, $admin['id']]);
            $id = $db->lastInsertId();
        }

        foreach ($itemIds as $k => $iid) {
            $q = (int)($qtys[$k] ?? 0);
            if ($iid && $q > 0) {
                $db->prepare("INSERT INTO delivery_items (delivery_id, punch_item_id, quantity) VALUES (?,?,?)")
                   ->execute([$id, $iid, $q]);
            }
        }

        setFlash('success', $action === 'edit' ? 'Delivery updated.' : 'Delivery created successfully.');
        redirect(getBaseUrl() . '/pages/deliveries.php');
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            setFlash('danger', 'Delivery No. already exists.');
        } else {
            setFlash('danger', 'Error: ' . $e->getMessage());
        }
        redirect(getBaseUrl() . '/pages/deliveries.php?action=add');
    }
}

// ── FETCH for edit/view ──
$delivery = []; $deliveryItems = [];
if ($id && in_array($action, ['edit','view'])) {
    $stmt = $db->prepare("SELECT * FROM deliveries WHERE id = ?"); $stmt->execute([$id]);
    $delivery = $stmt->fetch();
    $stmt2 = $db->prepare("SELECT di.*, pi.code_no, pi.material FROM delivery_items di JOIN punch_items pi ON di.punch_item_id = pi.id WHERE di.delivery_id = ?");
    $stmt2->execute([$id]);
    $deliveryItems = $stmt2->fetchAll();
}

// ── LIST ──
$statusFilter = trim($_GET['status'] ?? '');
$where = []; $params = [];
if ($statusFilter) { $where[] = "status = ?"; $params[] = $statusFilter; }
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$delStmt = $db->prepare("SELECT d.*, a.full_name AS admin_name,
    (SELECT COUNT(*) FROM delivery_items di WHERE di.delivery_id = d.id) AS item_count
    FROM deliveries d LEFT JOIN admins a ON d.admin_id = a.id $whereSQL ORDER BY d.created_at DESC");
$delStmt->execute($params);
$deliveries = $delStmt->fetchAll();

$allItems = $db->query("SELECT id, code_no, material, quantity FROM punch_items WHERE quantity > 0 ORDER BY code_no")->fetchAll();

// Auto-generate delivery no
$nextNo = 'DEL-' . date('Y') . '-' . str_pad(count($deliveries)+1, 3, '0', STR_PAD_LEFT);

require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<?php if ($action === 'add' || $action === 'edit'): ?>
<!-- ── DELIVERY FORM ── -->
<div class="row justify-content-center">
<div class="col-xl-9">
<div class="card">
<div class="card-header d-flex align-items-center gap-2 py-3 px-4">
    <i class="bi bi-truck text-primary"></i>
    <span class="fw-700" style="font-weight:700;"><?= $action==='add'?'Create New Delivery':'Edit Delivery' ?></span>
</div>
<div class="card-body px-4 py-4">
<form method="POST">
<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label">Delivery No. <span class="text-danger">*</span></label>
        <input type="text" name="delivery_no" class="form-control" value="<?= sanitize($delivery['delivery_no'] ?? $nextNo) ?>" required>
    </div>
    <div class="col-md-4">
        <label class="form-label">Delivery Date</label>
        <input type="date" name="delivery_date" class="form-control" value="<?= sanitize($delivery['delivery_date'] ?? date('Y-m-d')) ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label">Status</label>
        <select name="status" class="form-select">
            <?php foreach (['Pending','In Transit','Delivered','Cancelled'] as $s): ?>
            <option value="<?= $s ?>" <?= ($delivery['status'] ?? 'Pending') === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Recipient <span class="text-danger">*</span></label>
        <input type="text" name="recipient" class="form-control" value="<?= sanitize($delivery['recipient'] ?? '') ?>" required placeholder="Company / Person name">
    </div>
    <div class="col-md-6">
        <label class="form-label">Destination</label>
        <input type="text" name="destination" class="form-control" value="<?= sanitize($delivery['destination'] ?? '') ?>" placeholder="Address / Location">
    </div>
    <div class="col-12">
        <label class="form-label">Notes</label>
        <textarea name="notes" class="form-control" rows="2"><?= sanitize($delivery['notes'] ?? '') ?></textarea>
    </div>

    <!-- Items -->
    <div class="col-12">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <label class="form-label mb-0 fw-semibold">Items to Deliver</label>
            <button type="button" class="btn btn-sm btn-outline-success" onclick="addItemRow()">
                <i class="bi bi-plus-lg me-1"></i>Add Item
            </button>
        </div>
        <div id="itemsContainer">
            <?php if ($deliveryItems): foreach ($deliveryItems as $di): ?>
            <div class="row g-2 mb-2 item-row">
                <div class="col-8">
                    <select name="item_ids[]" class="form-select form-select-sm">
                        <option value="">— Select Item —</option>
                        <?php foreach ($allItems as $ai): ?>
                        <option value="<?= $ai['id'] ?>" <?= $di['punch_item_id'] == $ai['id'] ? 'selected' : '' ?>>
                            <?= sanitize($ai['code_no']) ?> [<?= sanitize($ai['material']) ?>] — <?= $ai['quantity'] ?> pcs
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-3"><input type="number" name="item_qtys[]" class="form-control form-control-sm" min="1" value="<?= $di['quantity'] ?>" placeholder="Qty"></div>
                <div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="this.closest('.item-row').remove()"><i class="bi bi-x"></i></button></div>
            </div>
            <?php endforeach; else: ?>
            <div class="row g-2 mb-2 item-row">
                <div class="col-8">
                    <select name="item_ids[]" class="form-select form-select-sm">
                        <option value="">— Select Item —</option>
                        <?php foreach ($allItems as $ai): ?>
                        <option value="<?= $ai['id'] ?>"><?= sanitize($ai['code_no']) ?> [<?= sanitize($ai['material']) ?>] — <?= $ai['quantity'] ?> pcs</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-3"><input type="number" name="item_qtys[]" class="form-control form-control-sm" min="1" placeholder="Qty"></div>
                <div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="this.closest('.item-row').remove()"><i class="bi bi-x"></i></button></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<div class="d-flex gap-2 mt-4 pt-2 border-top">
    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check-lg me-1"></i><?= $action==='add'?'Create Delivery':'Save Changes' ?></button>
    <a href="<?= getBaseUrl() ?>/pages/deliveries.php" class="btn btn-outline-secondary px-4">Cancel</a>
</div>
</form>
</div>
</div>
</div>
</div>

<script>
const itemOptions = `<?php foreach ($allItems as $ai): ?><option value="<?= $ai['id'] ?>"><?= sanitize($ai['code_no']) ?> [<?= sanitize($ai['material']) ?>] — <?= $ai['quantity'] ?> pcs</option><?php endforeach; ?>`;
function addItemRow() {
    const c = document.getElementById('itemsContainer');
    const d = document.createElement('div');
    d.className = 'row g-2 mb-2 item-row';
    d.innerHTML = `<div class="col-8"><select name="item_ids[]" class="form-select form-select-sm"><option value="">— Select Item —</option>${itemOptions}</select></div><div class="col-3"><input type="number" name="item_qtys[]" class="form-control form-control-sm" min="1" placeholder="Qty"></div><div class="col-1"><button type="button" class="btn btn-sm btn-outline-danger w-100" onclick="this.closest('.item-row').remove()"><i class="bi bi-x"></i></button></div>`;
    c.appendChild(d);
}
</script>

<?php else: ?>
<!-- ── LIST VIEW ── -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex gap-2 flex-wrap">
        <?php
        $statusCounts = ['All'=>count($deliveries),'Pending'=>0,'In Transit'=>0,'Delivered'=>0,'Cancelled'=>0];
        foreach ($deliveries as $d) { if (isset($statusCounts[$d['status']])) $statusCounts[$d['status']]++; }
        foreach ([''=>'All','Pending'=>'Pending','In Transit'=>'In Transit','Delivered'=>'Delivered','Cancelled'=>'Cancelled'] as $val => $label):
        ?>
        <a href="?status=<?= urlencode($val) ?>" class="btn btn-sm <?= $statusFilter===$val?'btn-primary':'btn-outline-secondary' ?>">
            <?= $label ?> <span class="badge <?= $statusFilter===$val?'bg-white text-primary':'bg-primary' ?>"><?= $statusCounts[$label] ?? 0 ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <a href="?action=add" class="btn btn-accent btn-sm"><i class="bi bi-plus-lg me-1"></i>New Delivery</a>
</div>

<div class="card">
<div class="card-header py-3 px-4">
    <span class="fw-700" style="font-weight:700;">Delivery Records</span>
    <span class="badge bg-primary ms-2"><?= count($deliveries) ?></span>
</div>
<div class="table-responsive">
<table class="table table-custom mb-0">
<thead><tr>
    <th>Delivery No.</th>
    <th>Recipient</th>
    <th>Destination</th>
    <th class="text-center">Items</th>
    <th>Delivery Date</th>
    <th>Status</th>
    <th>Created</th>
    <th class="text-end">Actions</th>
</tr></thead>
<tbody>
<?php foreach ($deliveries as $d):
    $badgeClass = match($d['status']) {
        'Delivered'  => 'bg-success',
        'In Transit' => 'bg-primary',
        'Pending'    => 'bg-warning text-dark',
        'Cancelled'  => 'bg-secondary',
        default      => 'bg-secondary'
    };
?>
<tr>
    <td><code><?= sanitize($d['delivery_no']) ?></code></td>
    <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= sanitize($d['recipient']) ?></td>
    <td><small class="text-muted" style="max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:block;"><?= sanitize($d['destination'] ?? '—') ?></small></td>
    <td class="text-center"><span class="badge bg-primary bg-opacity-15 text-primary"><?= $d['item_count'] ?> SKU</span></td>
    <td><?= $d['delivery_date'] ? date('M j, Y', strtotime($d['delivery_date'])) : '—' ?></td>
    <td><span class="badge <?= $badgeClass ?>"><?= sanitize($d['status']) ?></span></td>
    <td><small class="text-muted"><?= date('M j', strtotime($d['created_at'])) ?></small></td>
    <td class="text-end">
        <div class="d-flex gap-1 justify-content-end flex-wrap">
            <?php if ($d['status'] === 'Pending'): ?>
            <a href="?action=status&id=<?= $d['id'] ?>&s=In+Transit" class="btn btn-xs btn-sm btn-outline-primary" style="font-size:.72rem;padding:3px 7px;" title="Mark In Transit">
                <i class="bi bi-truck"></i>
            </a>
            <?php endif; ?>
            <?php if (in_array($d['status'], ['Pending','In Transit'])): ?>
            <a href="?action=status&id=<?= $d['id'] ?>&s=Delivered" class="btn btn-xs btn-sm btn-outline-success" style="font-size:.72rem;padding:3px 7px;" title="Mark Delivered"
               onclick="return confirm('Mark as Delivered? This will auto-deduct stock.')">
                <i class="bi bi-check-circle"></i>
            </a>
            <?php endif; ?>
            <a href="?action=edit&id=<?= $d['id'] ?>" class="btn btn-xs btn-sm btn-outline-secondary" style="font-size:.72rem;padding:3px 7px;" title="Edit">
                <i class="bi bi-pencil"></i>
            </a>
            <a href="?action=delete&id=<?= $d['id'] ?>" class="btn btn-xs btn-sm btn-outline-danger" style="font-size:.72rem;padding:3px 7px;" title="Delete"
               onclick="return confirm('Delete this delivery record?')">
                <i class="bi bi-trash"></i>
            </a>
        </div>
    </td>
</tr>
<?php endforeach; ?>
<?php if (!$deliveries): ?>
<tr><td colspan="8" class="text-center text-muted py-5">
    <i class="bi bi-truck fs-2 d-block mb-2"></i>No deliveries found.
</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
