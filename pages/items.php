<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$db     = getDB();
$action = $_GET['action'] ?? 'list';
$id     = (int)($_GET['id'] ?? 0);
$admin  = getCurrentAdmin();

// ── DELETE ──
if ($action === 'delete' && $id) {
    $stmt = $db->prepare("DELETE FROM punch_items WHERE id = ?");
    $stmt->execute([$id]);
    setFlash('success', 'Item deleted successfully.');
    redirect(getBaseUrl() . '/pages/items.php');
}

// ── SAVE (add/edit) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields = [
        'code_no'        => trim($_POST['code_no'] ?? ''),
        'type_precision' => trim($_POST['type_precision'] ?? ''),
        'material'       => trim($_POST['material'] ?? ''),
        'punch_type'     => trim($_POST['punch_type'] ?? ''),
        'shape'          => trim($_POST['shape'] ?? ''),
        'b_size'         => $_POST['b_size'] ?: null,
        'd_size'         => $_POST['d_size'] ?: null,
        'l_size'         => $_POST['l_size'] ?: null,
        'p_size'         => $_POST['p_size'] ?: null,
        'r_size'         => $_POST['r_size'] ?: null,
        'h_size'         => $_POST['h_size'] ?: null,
        'hardness'       => trim($_POST['hardness'] ?? ''),
        'coating'        => trim($_POST['coating'] ?? ''),
        'quantity'       => (int)($_POST['quantity'] ?? 0),
        'min_stock'      => (int)($_POST['min_stock'] ?? 5),
        'unit_price'     => (float)($_POST['unit_price'] ?? 0),
        'location'       => trim($_POST['location'] ?? ''),
        'remarks'        => trim($_POST['remarks'] ?? ''),
    ];

    if (empty($fields['code_no'])) {
        setFlash('danger', 'Code No. is required.');
        redirect(getBaseUrl() . '/pages/items.php?action=' . ($id ? 'edit&id='.$id : 'add'));
    }

    if ($id) {
        // UPDATE
        $sql = "UPDATE punch_items SET code_no=:code_no, type_precision=:type_precision, material=:material,
                punch_type=:punch_type, shape=:shape, b_size=:b_size, d_size=:d_size, l_size=:l_size,
                p_size=:p_size, r_size=:r_size, h_size=:h_size, hardness=:hardness, coating=:coating,
                quantity=:quantity, min_stock=:min_stock, unit_price=:unit_price, location=:location,
                remarks=:remarks WHERE id=:id";
        $fields['id'] = $id;
    } else {
        // INSERT — also log initial IN transaction
        $sql = "INSERT INTO punch_items (code_no, type_precision, material, punch_type, shape, b_size, d_size,
                l_size, p_size, r_size, h_size, hardness, coating, quantity, min_stock, unit_price, location, remarks)
                VALUES (:code_no, :type_precision, :material, :punch_type, :shape, :b_size, :d_size,
                :l_size, :p_size, :r_size, :h_size, :hardness, :coating, :quantity, :min_stock, :unit_price, :location, :remarks)";
    }

    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($fields);

        if (!$id) {
            $newId = $db->lastInsertId();
            if ($fields['quantity'] > 0) {
                $db->prepare("INSERT INTO transactions (punch_item_id, transaction_type, quantity, reference_no, notes, admin_id)
                              VALUES (?, 'IN', ?, 'INIT', 'Initial stock on item creation', ?)")
                   ->execute([$newId, $fields['quantity'], $admin['id']]);
            }
        }
        setFlash('success', $id ? 'Item updated successfully.' : 'New item added successfully.');
        redirect(getBaseUrl() . '/pages/items.php');
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            setFlash('danger', 'Code No. already exists. Please use a unique code.');
        } else {
            setFlash('danger', 'Error: ' . $e->getMessage());
        }
        redirect(getBaseUrl() . '/pages/items.php?action=' . ($id ? 'edit&id='.$id : 'add'));
    }
}

// ── FETCH ITEM for edit ──
$item = [];
if (($action === 'edit') && $id) {
    $stmt = $db->prepare("SELECT * FROM punch_items WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if (!$item) { setFlash('danger', 'Item not found.'); redirect(getBaseUrl() . '/pages/items.php'); }
}

// ── LIST with search/filter ──
$search   = trim($_GET['search'] ?? '');
$matFilt  = trim($_GET['material'] ?? '');
$typeFilt = trim($_GET['punch_type'] ?? '');

$where = []; $params = [];
if ($search)  { $where[] = "(code_no LIKE ? OR type_precision LIKE ? OR location LIKE ?)"; $s = "%$search%"; $params = array_merge($params, [$s,$s,$s]); }
if ($matFilt) { $where[] = "material = ?";    $params[] = $matFilt; }
if ($typeFilt){ $where[] = "punch_type = ?";  $params[] = $typeFilt; }

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$itemsStmt = $db->prepare("
    SELECT pi.*,
        (SELECT MAX(t.transaction_date) FROM transactions t WHERE t.punch_item_id = pi.id) AS last_tx
    FROM punch_items pi $whereSQL ORDER BY pi.code_no
");
$itemsStmt->execute($params);
$items = $itemsStmt->fetchAll();

define('PAGE_TITLE', ($action === 'add' ? 'Add Item' : ($action === 'edit' ? 'Edit Item' : 'All Items')));
require_once __DIR__ . '/../includes/header.php';
?>

<?= renderFlash() ?>

<?php if ($action === 'add' || $action === 'edit'): ?>
<!-- ── ADD / EDIT FORM ── -->
<div class="row justify-content-center">
<div class="col-xl-9">
<div class="card">
<div class="card-header d-flex align-items-center gap-2 py-3 px-4">
    <i class="bi bi-<?= $action === 'add' ? 'plus-circle' : 'pencil-square' ?> text-primary"></i>
    <span class="fw-700" style="font-weight:700;"><?= $action === 'add' ? 'Add New Punch Item' : 'Edit Punch Item' ?></span>
</div>
<div class="card-body px-4 py-4">
<form method="POST">
<div class="row g-3">

    <div class="col-md-4">
        <label class="form-label">Code No. <span class="text-danger">*</span></label>
        <input type="text" name="code_no" class="form-control" value="<?= sanitize($item['code_no'] ?? '') ?>" required placeholder="e.g. SSPAL4-50-P3.00">
    </div>
    <div class="col-md-4">
        <label class="form-label">Type / Precision</label>
        <input type="text" name="type_precision" class="form-control" value="<?= sanitize($item['type_precision'] ?? '') ?>" placeholder="e.g. Standard">
    </div>
    <div class="col-md-4">
        <label class="form-label">Material</label>
        <select name="material" class="form-select">
            <option value="">— Select —</option>
            <?php foreach (['SKD11','SKH51','SKH40'] as $m): ?>
            <option value="<?= $m ?>" <?= ($item['material'] ?? '') === $m ? 'selected' : '' ?>><?= $m ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label">Punch Type</label>
        <select name="punch_type" class="form-select">
            <option value="">— Select —</option>
            <?php foreach (['Standard','Lapping','F coating','TiCN'] as $t): ?>
            <option value="<?= $t ?>" <?= ($item['punch_type'] ?? '') === $t ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label">Shape</label>
        <select name="shape" class="form-select">
            <option value="">— Select —</option>
            <?php foreach (['S','L','A','AA','X'] as $s): ?>
            <option value="<?= $s ?>" <?= ($item['shape'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label">Hardness</label>
        <input type="text" name="hardness" class="form-control" value="<?= sanitize($item['hardness'] ?? '') ?>" placeholder="e.g. 60~63HRC">
    </div>

    <!-- Dimensions -->
    <div class="col-12"><div class="fw-semibold text-secondary small border-top pt-3 mt-1">Dimensions (mm)</div></div>
    <?php
    $dims = ['b_size'=>'B','d_size'=>'D','l_size'=>'L','p_size'=>'P','r_size'=>'R','h_size'=>'H'];
    foreach ($dims as $field => $label):
    ?>
    <div class="col-6 col-md-2">
        <label class="form-label"><?= $label ?></label>
        <input type="number" name="<?= $field ?>" class="form-control" step="0.001" min="0"
               value="<?= $item[$field] ?? '' ?>" placeholder="0.000">
    </div>
    <?php endforeach; ?>

    <!-- Stock & Pricing -->
    <div class="col-12"><div class="fw-semibold text-secondary small border-top pt-3 mt-1">Stock & Pricing</div></div>
    <div class="col-md-3">
        <label class="form-label">Quantity <span class="text-danger">*</span></label>
        <input type="number" name="quantity" class="form-control" min="0" value="<?= $item['quantity'] ?? 0 ?>" required>
    </div>
    <div class="col-md-3">
        <label class="form-label">Min Stock Level</label>
        <input type="number" name="min_stock" class="form-control" min="0" value="<?= $item['min_stock'] ?? 5 ?>">
    </div>
    <div class="col-md-3">
        <label class="form-label">Unit Price (₱)</label>
        <input type="number" name="unit_price" class="form-control" step="0.01" min="0" value="<?= $item['unit_price'] ?? '0.00' ?>">
    </div>
    <div class="col-md-3">
        <label class="form-label">Coating</label>
        <input type="text" name="coating" class="form-control" value="<?= sanitize($item['coating'] ?? '') ?>" placeholder="e.g. TiCN, F">
    </div>
    <div class="col-md-6">
        <label class="form-label">Storage Location</label>
        <input type="text" name="location" class="form-control" value="<?= sanitize($item['location'] ?? '') ?>" placeholder="e.g. Rack A-1">
    </div>
    <div class="col-md-6">
        <label class="form-label">Remarks</label>
        <input type="text" name="remarks" class="form-control" value="<?= sanitize($item['remarks'] ?? '') ?>">
    </div>
</div>

<div class="d-flex gap-2 mt-4 pt-2 border-top">
    <button type="submit" class="btn btn-primary px-4">
        <i class="bi bi-check-lg me-1"></i><?= $action === 'add' ? 'Add Item' : 'Save Changes' ?>
    </button>
    <a href="<?= getBaseUrl() ?>/pages/items.php" class="btn btn-outline-secondary px-4">Cancel</a>
</div>
</form>
</div>
</div>
</div></div>

<?php else: ?>
<!-- ── LIST VIEW ── -->

<!-- Filter Bar -->
<div class="card mb-3">
<div class="card-body py-3 px-4">
<form method="GET" class="row g-2 align-items-end">
    <div class="col-sm-5">
        <label class="form-label mb-1">Search</label>
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Code, type, location…" value="<?= sanitize($search) ?>">
    </div>
    <div class="col-sm-3">
        <label class="form-label mb-1">Material</label>
        <select name="material" class="form-select form-select-sm">
            <option value="">All Materials</option>
            <?php foreach (['SKD11','SKH51','SKH40'] as $m): ?>
            <option value="<?= $m ?>" <?= $matFilt === $m ? 'selected' : '' ?>><?= $m ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-3">
        <label class="form-label mb-1">Punch Type</label>
        <select name="punch_type" class="form-select form-select-sm">
            <option value="">All Types</option>
            <?php foreach (['Standard','Lapping','F coating','TiCN'] as $t): ?>
            <option value="<?= $t ?>" <?= $typeFilt === $t ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-1 d-flex gap-1">
        <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search"></i></button>
        <a href="?" class="btn btn-outline-secondary btn-sm flex-fill"><i class="bi bi-x"></i></a>
    </div>
</form>
</div>
</div>

<div class="card">
<div class="card-header d-flex align-items-center justify-content-between py-3 px-4">
    <div>
        <span class="fw-700" style="font-weight:700;">Punch Items</span>
        <span class="badge bg-primary ms-2"><?= count($items) ?></span>
    </div>
    <a href="?action=add" class="btn btn-sm btn-accent">
        <i class="bi bi-plus-lg me-1"></i>Add Item
    </a>
</div>
<div class="table-responsive">
<table class="table table-custom mb-0">
<thead><tr>
    <th>Code No.</th>
    <th>Material</th>
    <th>Type</th>
    <th>Shape</th>
    <th class="text-center">Qty</th>
    <th>Location</th>
    <th>Movement</th>
    <th>Stock Status</th>
    <th class="text-end">Actions</th>
</tr></thead>
<tbody>
<?php foreach ($items as $it):
    $mvStatus = getMovementStatus($it['last_tx']);
    $stockClass = $it['quantity'] == 0 ? 'text-danger fw-bold' : ($it['quantity'] <= $it['min_stock'] ? 'text-warning fw-bold' : 'text-success fw-bold');
    $stockLabel = $it['quantity'] == 0 ? 'Out of Stock' : ($it['quantity'] <= $it['min_stock'] ? 'Low Stock' : 'In Stock');
?>
<tr>
    <td><code><?= sanitize($it['code_no']) ?></code></td>
    <td><span class="badge bg-primary bg-opacity-15 text-primary"><?= sanitize($it['material']) ?></span></td>
    <td><?= sanitize($it['punch_type']) ?></td>
    <td><span class="badge bg-secondary bg-opacity-15 text-dark"><?= sanitize($it['shape']) ?></span></td>
    <td class="text-center <?= $stockClass ?>"><?= formatNumber($it['quantity']) ?></td>
    <td><small class="text-muted"><?= sanitize($it['location']) ?></small></td>
    <td><?= getMovementBadge($mvStatus) ?></td>
    <td>
        <?php if ($it['quantity'] == 0): ?>
            <span class="badge bg-danger">Out of Stock</span>
        <?php elseif ($it['quantity'] <= $it['min_stock']): ?>
            <span class="badge bg-warning text-dark">Low Stock</span>
        <?php else: ?>
            <span class="badge bg-success">In Stock</span>
        <?php endif; ?>
    </td>
    <td class="text-end">
        <div class="d-flex gap-1 justify-content-end">
            <a href="?action=edit&id=<?= $it['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                <i class="bi bi-pencil"></i>
            </a>
            <a href="<?= getBaseUrl() ?>/pages/transactions.php?action=add&item_id=<?= $it['id'] ?>" class="btn btn-sm btn-outline-success" title="Add Transaction">
                <i class="bi bi-arrow-left-right"></i>
            </a>
            <a href="?action=delete&id=<?= $it['id'] ?>" class="btn btn-sm btn-outline-danger"
               onclick="return confirm('Delete <?= sanitize($it['code_no']) ?>? This cannot be undone.')" title="Delete">
                <i class="bi bi-trash"></i>
            </a>
        </div>
    </td>
</tr>
<?php endforeach; ?>
<?php if (!$items): ?>
<tr><td colspan="9" class="text-center text-muted py-5">
    <i class="bi bi-box-seam fs-2 d-block mb-2"></i>No items found.
    <?php if ($search || $matFilt || $typeFilt): ?><a href="?">Clear filters</a><?php endif; ?>
</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
