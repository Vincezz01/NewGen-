<?php
require_once 'php_action/core.php'; // session, login check, $connect (mysqli), addSystemLog()

// Ensure expenses table exists and supports both expense_date (used by dashboard) and exp_date
$connect->query("CREATE TABLE IF NOT EXISTS expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  exp_date DATE NULL,
  expense_date DATE NOT NULL,
  category VARCHAR(100) NOT NULL,
  description VARCHAR(255) NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_expense_date (expense_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$connect->set_charset('utf8mb4');

// Backfill expense_date from exp_date if any legacy rows exist
@$connect->query("UPDATE expenses SET expense_date = exp_date WHERE expense_date IS NULL AND exp_date IS NOT NULL");

if (empty($_SESSION['csrf'])) {
	$_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$categories = [
	'Materials & Supplies',
	'Equipment & Tools',
	'Fuel & Transport',
	'Labor & Installation Crew',
	'Utilities & Internet',
	'Rent & Warehouse',
	'Marketing & Ads',
	'Permits & Legal',
	'Office & Admin',
	'Miscellaneous'
];

// ---------- Save / Delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
		die('Invalid session token. Reload the page and try again.');
	}

	if (isset($_POST['delete'])) {
		$id = (int) $_POST['delete'];
		$stmt = $connect->prepare('DELETE FROM expenses WHERE id = ?');
		if ($stmt) {
			$stmt->bind_param('i', $id);
			$stmt->execute();
			$stmt->close();
			addSystemLog($connect, 'Delete Expense', "Deleted expense #{$id}");
		}
	} else {
		$id          = (int) ($_POST['id'] ?? 0);
		$expenseDate = trim($_POST['expense_date'] ?? '');
		$category    = trim($_POST['category'] ?? '');
		$description = trim($_POST['description'] ?? '');
		$amountRaw   = trim((string) ($_POST['amount'] ?? ''));
		$amount      = is_numeric($amountRaw) ? (float) $amountRaw : -1;
		$err = '';
		$dt = DateTime::createFromFormat('Y-m-d', $expenseDate);
		if (!$dt || $dt->format('Y-m-d') !== $expenseDate) $err = 'Enter a valid expense date.';
		elseif ($expenseDate > date('Y-m-d', strtotime('+1 day'))) $err = 'The expense date cannot be in the future.';
		elseif ($category === '' || mb_strlen($category) > 60) $err = 'Choose a category (60 characters or fewer).';
		elseif ($description === '') $err = 'Description is required.';
		elseif (mb_strlen($description) > 255) $err = 'Description must be 255 characters or fewer.';
		elseif ($amount <= 0) $err = 'Amount must be greater than 0.';
		elseif ($amount > 1000000000) $err = 'Amount is too large.';
		if ($err !== '') { $_SESSION['form_error'] = $err; $amount = -1; }

		if ($amount > 0) {
			if ($id > 0) {
				$stmt = $connect->prepare('UPDATE expenses SET exp_date = ?, expense_date = ?, category = ?, description = ?, amount = ? WHERE id = ?');
				if ($stmt) {
					$stmt->bind_param('ssssdi', $expenseDate, $expenseDate, $category, $description, $amount, $id);
					$stmt->execute();
					$stmt->close();
					addSystemLog($connect, 'Edit Expense', "Updated expense #{$id}: {$category} - ₱" . number_format($amount, 2));
				}
			} else {
				$stmt = $connect->prepare('INSERT INTO expenses (exp_date, expense_date, category, description, amount) VALUES (?, ?, ?, ?, ?)');
				if ($stmt) {
					$stmt->bind_param('ssssd', $expenseDate, $expenseDate, $category, $description, $amount);
					$stmt->execute();
					$stmt->close();
					addSystemLog($connect, 'Add Expense', "Added expense: {$category} - ₱" . number_format($amount, 2) . " ({$expenseDate})");
				}
			}
		}
	}

	header('Location: expenses.php');
	exit;
}

$expensesRes = $connect->query('SELECT id, COALESCE(expense_date, exp_date) AS exp_dt, category, description, amount FROM expenses ORDER BY COALESCE(expense_date, exp_date) DESC, id DESC');
$expenseRows = [];
$totalExpenseAmount = 0.0;
if ($expensesRes) {
	while ($row = $expensesRes->fetch_assoc()) {
		$expenseRows[] = $row;
		$totalExpenseAmount += (float) $row['amount'];
	}
}

require_once 'includes/header.php';
if (!empty($_SESSION['form_error'])) { echo '<div class="alert alert-danger" role="alert" style="margin:15px">' . htmlspecialchars($_SESSION['form_error']) . '</div>'; unset($_SESSION['form_error']); }
?>

<div class="row">
	<div class="col-md-12">

		<ol class="breadcrumb">
			<li><a href="dashboard.php">Home</a></li>
			<li class="active">Expenses</li>
		</ol>

		<div class="panel panel-default">
			<div class="panel-heading" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
				<div class="page-heading">
					<i class="glyphicon glyphicon-credit-card"></i> Manage Expenses
				</div>
				<div>
					<span class="label label-danger" style="font-size:13px; padding:6px 10px;">
						Total Logged Expenses: ₱<?= number_format($totalExpenseAmount, 2) ?>
					</span>
				</div>
			</div>
			<div class="panel-body">
				<div class="div-action pull pull-lift" style="padding-bottom:20px;">
					<button class="btn btn-primary button1" id="addExpenseBtn" data-toggle="modal" data-target="#expenseModal">
						<i class="glyphicon glyphicon-plus-sign"></i> Add Expense
					</button>
				</div>

				<div class="table-responsive">
					<table class="table table-striped table-bordered" id="manageExpensesTable" style="width:100%;">
						<thead>
							<tr>
								<th>Date</th>
								<th>Category</th>
								<th>Description</th>
								<th class="text-right">Amount (₱)</th>
								<th style="width:16%;">Options</th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ($expenseRows as $e): ?>
							<tr>
								<td><?= htmlspecialchars($e['exp_dt'] ?? '') ?></td>
								<td><span class="label label-default"><?= htmlspecialchars($e['category'] ?? '') ?></span></td>
								<td><?= htmlspecialchars($e['description'] ?? '') ?></td>
								<td class="text-right"><strong>₱<?= number_format((float)$e['amount'], 2) ?></strong></td>
								<td style="white-space:nowrap;">
									<button type="button" class="btn btn-default btn-sm js-edit-expense"
										data-expense="<?= htmlspecialchars(json_encode([
											'id'           => (int)$e['id'],
											'expense_date' => $e['exp_dt'],
											'category'     => $e['category'],
											'description'  => $e['description'],
											'amount'       => $e['amount'],
										]), ENT_QUOTES, 'UTF-8') ?>">
										<i class="glyphicon glyphicon-edit"></i> Edit
									</button>
									<form method="post" action="expenses.php" style="display:inline;" onsubmit="return confirm('Delete this expense record?');">
										<input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
										<button type="submit" name="delete" value="<?= (int)$e['id'] ?>" class="btn btn-danger btn-sm">
											<i class="glyphicon glyphicon-trash"></i> Delete
										</button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

			</div> <!-- /panel-body -->
		</div> <!-- /panel -->

	</div>
</div>

<!-- Add / Edit Expense Modal -->
<div class="modal fade" id="expenseModal" tabindex="-1" role="dialog">
	<div class="modal-dialog">
		<div class="modal-content">
			<form class="form-horizontal" method="post" action="expenses.php" id="expenseForm">
				<input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
				<input type="hidden" name="id" id="expenseId">

				<div class="modal-header">
					<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
					<h4 class="modal-title" id="expenseModalTitle"><i class="fa fa-plus"></i> Add Expense</h4>
				</div>

				<div class="modal-body">
					<div class="form-group">
						<label for="expenseDate" class="col-sm-3 control-label">Date</label>
						<div class="col-sm-9">
							<input type="date" class="form-control" id="expenseDate" name="expense_date" value="<?= date('Y-m-d') ?>" required>
						</div>
					</div>
					<div class="form-group">
						<label for="expenseCategory" class="col-sm-3 control-label">Category</label>
						<div class="col-sm-9">
							<select class="form-control" id="expenseCategory" name="category" required>
								<?php foreach ($categories as $cat): ?>
									<option value="<?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($cat, ENT_QUOTES, 'UTF-8') ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>
					<div class="form-group">
						<label for="expenseDescription" class="col-sm-3 control-label">Description</label>
						<div class="col-sm-9">
							<input type="text" class="form-control" id="expenseDescription" name="description" placeholder="e.g., Fuel for Iloilo site installation" autocomplete="off" required>
						</div>
					</div>
					<div class="form-group">
						<label for="expenseAmount" class="col-sm-3 control-label">Amount (₱)</label>
						<div class="col-sm-9">
							<input type="number" step="0.01" min="0" class="form-control" id="expenseAmount" name="amount" placeholder="0.00" required>
						</div>
					</div>
				</div>

				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">
						<i class="glyphicon glyphicon-remove-sign"></i> Close
					</button>
					<button type="submit" class="btn btn-success">
						<i class="glyphicon glyphicon-ok-sign"></i> Save Expense
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<?php require_once 'includes/footer.php'; ?>

<script>
$(document).ready(function () {
	$('#manageExpensesTable').DataTable({
		order: [[0, 'desc']],
		columnDefs: [{ orderable: false, targets: 4 }]
	});

	function fillExpense(e) {
		$('#expenseId').val(e.id || '');
		$('#expenseDate').val(e.expense_date || '<?= date('Y-m-d') ?>');
		if (e.category && $('#expenseCategory option[value="' + e.category.replace(/"/g, '\\"') + '"]').length === 0) {
			$('#expenseCategory').append($('<option>', { value: e.category, text: e.category }));
		}
		$('#expenseCategory').val(e.category || 'Materials & Supplies');
		$('#expenseDescription').val(e.description || '');
		$('#expenseAmount').val(e.amount !== undefined ? e.amount : '');
		$('#expenseModalTitle').html(e.id ? '<i class="fa fa-edit"></i> Edit Expense' : '<i class="fa fa-plus"></i> Add Expense');
	}

	$('#addExpenseBtn').on('click', function () {
		fillExpense({});
	});

	$(document).on('click', '.js-edit-expense', function () {
		fillExpense($(this).data('expense'));
		$('#expenseModal').modal('show');
	});
});
</script>
