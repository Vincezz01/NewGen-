<?php require_once 'includes/header.php'; ?>

<?php
// 1. Period & Anchor Date Filter
$period = isset($_GET['period']) ? $_GET['period'] : 'monthly';
$anchorDate = isset($_GET['date']) && !empty($_GET['date']) ? $_GET['date'] : date('Y-m-d');

try {
	$dt = new DateTime($anchorDate);
} catch (Exception $e) {
	$dt = new DateTime();
}

switch ($period) {
	case 'weekly':
		$start = (clone $dt)->modify('sunday last week');
		if ($dt->format('w') == 0) {
			$start = clone $dt;
		}
		$end = (clone $start)->modify('+6 days');
		break;
	case 'quarterly':
		$month = (int)$dt->format('n');
		$quarterStartMonth = (int)(floor(($month - 1) / 3) * 3 + 1);
		$start = new DateTime($dt->format('Y') . '-' . str_pad($quarterStartMonth, 2, '0', STR_PAD_LEFT) . '-01');
		$end = (clone $start)->modify('+3 months -1 day');
		break;
	case 'yearly':
		$start = new DateTime($dt->format('Y') . '-01-01');
		$end = new DateTime($dt->format('Y') . '-12-31');
		break;
	case 'monthly':
	default:
		$period = 'monthly';
		$start = new DateTime($dt->format('Y-m-01'));
		$end = new DateTime($dt->format('Y-m-t'));
		break;
}

$startStr = $start->format('Y-m-d');
$endStr   = $end->format('Y-m-d');
$selectedYear = $dt->format('Y');

// Helper: compute period bounds from an anchor date string (YYYY-MM-DD)
function getPeriodRangePhp(string $periodKey, string $baseDateStr): array {
	try {
		$d = new DateTime($baseDateStr);
	} catch (Exception $e) {
		$d = new DateTime();
	}

	switch ($periodKey) {
		case 'weekly':
			$s = (clone $d)->modify('sunday last week');
			if ($d->format('w') == 0) {
				$s = clone $d;
			}
			$e = (clone $s)->modify('+6 days');
			break;
		case 'quarterly':
			$m = (int)$d->format('n');
			$qStart = (int)(floor(($m - 1) / 3) * 3 + 1);
			$s = new DateTime($d->format('Y') . '-' . str_pad($qStart, 2, '0', STR_PAD_LEFT) . '-01');
			$e = (clone $s)->modify('+3 months -1 day');
			break;
		case 'yearly':
			$s = new DateTime($d->format('Y') . '-01-01');
			$e = new DateTime($d->format('Y') . '-12-31');
			break;
		case 'monthly':
		default:
			$s = new DateTime($d->format('Y-m-01'));
			$e = new DateTime($d->format('Y-m-t'));
			break;
	}

	return [$s->format('Y-m-d'), $e->format('Y-m-d')];
}

// 2. KPI 1: Number of Stocks + Out-of-Stock Detection (quantity <= 0)
$totalStocks = 0;
$outOfStockCount = 0;
$outOfStockNames = [];

$stockQuery = $connect->query("SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(TRIM(quantity), ''), '0') AS SIGNED)), 0) AS total_units FROM product WHERE status = 1");
if ($stockQuery && $row = $stockQuery->fetch_assoc()) {
	$totalStocks = (int)$row['total_units'];
}

$oosQuery = $connect->query("SELECT product_name, CAST(COALESCE(NULLIF(TRIM(quantity), ''), '0') AS SIGNED) AS qty FROM product WHERE status = 1 AND CAST(COALESCE(NULLIF(TRIM(quantity), ''), '0') AS SIGNED) <= 0");
if ($oosQuery) {
	while ($oosRow = $oosQuery->fetch_assoc()) {
		$outOfStockCount++;
		$outOfStockNames[] = $oosRow['product_name'];
	}
}

// 3. KPI 2: Total Clients (same number as the Clients page)
$totalClients = 0;
$clientsTbl = $connect->query("SHOW TABLES LIKE 'clients'");
if ($clientsTbl && $clientsTbl->num_rows > 0) {
	$clientQuery = $connect->query("SELECT COUNT(*) AS cnt FROM clients");
	if ($clientQuery && $row = $clientQuery->fetch_assoc()) {
		$totalClients = (int)$row['cnt'];
	}
} else {
	$clientQuery = $connect->query("SELECT COUNT(DISTINCT NULLIF(TRIM(client_name), '')) AS cnt FROM orders WHERE order_status = 1");
	if ($clientQuery && $row = $clientQuery->fetch_assoc()) {
		$totalClients = (int)$row['cnt'];
	}
}

// 4. KPI 3: Total Revenue (Payments collected in selected period)
$totalRevenue = 0.0;
$revStmt = $connect->prepare("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(paid), '') AS DECIMAL(12,2))), 0) AS rev FROM orders WHERE order_status = 1 AND DATE(order_date) BETWEEN ? AND ?");
if ($revStmt) {
	$revStmt->bind_param('ss', $startStr, $endStr);
	$revStmt->execute();
	$revRes = $revStmt->get_result();
	if ($revRes && $row = $revRes->fetch_assoc()) {
		$totalRevenue = (float)$row['rev'];
	}
	$revStmt->close();
}

// 5. KPI 4: Expenses (Checks if `expenses` table exists)
$totalExpenses = 0.0;
$expenseTableExists = false;
$expTableCheck = $connect->query("SHOW TABLES LIKE 'expenses'");
if ($expTableCheck && $expTableCheck->num_rows > 0) {
	$expenseTableExists = true;
	$expStmt = $connect->prepare("SELECT COALESCE(SUM(amount), 0) AS exp_total FROM expenses WHERE DATE(expense_date) BETWEEN ? AND ?");
	if ($expStmt) {
		$expStmt->bind_param('ss', $startStr, $endStr);
		$expStmt->execute();
		$expRes = $expStmt->get_result();
		if ($expRes && $row = $expRes->fetch_assoc()) {
			$totalExpenses = (float)$row['exp_total'];
		}
		$expStmt->close();
	}
}

// 6. KPI 5: Pending for Installation
$pendingInstall = 0;
$instColCheck = $connect->query("SHOW COLUMNS FROM `orders` LIKE 'installation_status'");
if ($instColCheck && $instColCheck->num_rows > 0) {
	$instQuery = $connect->query("SELECT COUNT(*) AS cnt FROM orders WHERE order_status = 1 AND installation_status = 'pending'");
	if ($instQuery && $row = $instQuery->fetch_assoc()) {
		$pendingInstall = (int)$row['cnt'];
	}
} else {
	$instQuery = $connect->query("SELECT COUNT(*) AS cnt FROM orders WHERE order_status = 1 AND (install_date IS NULL OR install_date = '0000-00-00' OR install_date >= CURDATE())");
	if ($instQuery && $row = $instQuery->fetch_assoc()) {
		$pendingInstall = (int)$row['cnt'];
	}
}

// 7. Monthly Income vs. Expenses Chart Data (Jan - Dec for selected year)
$monthlyIncome = array_fill(1, 12, 0.0);
$monthlyExpenses = array_fill(1, 12, 0.0);

$incChartStmt = $connect->prepare("SELECT MONTH(order_date) AS m, COALESCE(SUM(CAST(NULLIF(TRIM(paid), '') AS DECIMAL(12,2))), 0) AS total FROM orders WHERE order_status = 1 AND YEAR(order_date) = ? GROUP BY MONTH(order_date)");
if ($incChartStmt) {
	$incChartStmt->bind_param('s', $selectedYear);
	$incChartStmt->execute();
	$incChartRes = $incChartStmt->get_result();
	while ($row = $incChartRes->fetch_assoc()) {
		$m = (int)$row['m'];
		if ($m >= 1 && $m <= 12) {
			$monthlyIncome[$m] = (float)$row['total'];
		}
	}
	$incChartStmt->close();
}

if ($expenseTableExists) {
	$expChartStmt = $connect->prepare("SELECT MONTH(expense_date) AS m, COALESCE(SUM(amount), 0) AS total FROM expenses WHERE YEAR(expense_date) = ? GROUP BY MONTH(expense_date)");
	if ($expChartStmt) {
		$expChartStmt->bind_param('s', $selectedYear);
		$expChartStmt->execute();
		$expChartRes = $expChartStmt->get_result();
		while ($row = $expChartRes->fetch_assoc()) {
			$m = (int)$row['m'];
			if ($m >= 1 && $m <= 12) {
				$monthlyExpenses[$m] = (float)$row['total'];
			}
		}
		$expChartStmt->close();
	}
}

// 8. Scheduled Installations for Calendar & Client Map Pins
$installationsByDate = [];
$orderItemsMap = [];

$itemsSql = "SELECT oi.order_id, oi.quantity, oi.rate, oi.total, COALESCE(p.product_name, CONCAT('Item #', oi.product_id)) AS product_name
             FROM order_item oi
             LEFT JOIN product p ON oi.product_id = p.product_id
             WHERE oi.order_item_status != 2";
$itemsRes = $connect->query($itemsSql);
if ($itemsRes) {
	while ($ir = $itemsRes->fetch_assoc()) {
		$oid = (int)$ir['order_id'];
		$orderItemsMap[$oid][] = [
			'product_name' => $ir['product_name'],
			'quantity'     => $ir['quantity'],
			'total'        => (float)$ir['total']
		];
	}
}

$mapOrdersData = [];
$ordersSql = "SELECT order_id, order_date, install_date, client_name, client_contact, client_address,
                     grand_total, paid, due, payment_status, order_status
              FROM orders
              WHERE order_status = 1
              ORDER BY install_date ASC, order_id DESC";
$ordersRes = $connect->query($ordersSql);
if ($ordersRes) {
	while ($ord = $ordersRes->fetch_assoc()) {
		$oid = (int)$ord['order_id'];
		$items = isset($orderItemsMap[$oid]) ? $orderItemsMap[$oid] : [];
		$packageSummary = [];
		foreach ($items as $it) {
			$packageSummary[] = $it['product_name'] . ' (x' . $it['quantity'] . ')';
		}
		$packageText = !empty($packageSummary) ? implode(', ', $packageSummary) : 'Solar Package / Order #' . $oid;

		// Derive readable Order / Installation Status
		$installDateRaw = $ord['install_date'];
		$hasInstallDate = !empty($installDateRaw) && $installDateRaw !== '0000-00-00';
		$today = date('Y-m-d');

		if (!$hasInstallDate) {
			$statusLabel = 'Pending Schedule';
			$statusBadge = 'warning';
		} elseif ($installDateRaw < $today) {
			$statusLabel = 'Installation Completed / Past Due';
			$statusBadge = 'success';
		} elseif ($installDateRaw === $today) {
			$statusLabel = 'Scheduled Today';
			$statusBadge = 'primary';
		} else {
			$statusLabel = 'Scheduled Installation';
			$statusBadge = 'info';
		}

		if ((int)$ord['payment_status'] === 1) {
			$paymentLabel = 'Paid';
		} elseif ((int)$ord['payment_status'] === 2) {
			$paymentLabel = 'Partial / Advance';
		} else {
			$paymentLabel = 'Unpaid';
		}

		$record = [
			'order_id'       => $oid,
			'order_date'     => $ord['order_date'],
			'install_date'   => $hasInstallDate ? $installDateRaw : '',
			'client_name'    => trim($ord['client_name']) !== '' ? $ord['client_name'] : 'Walk-in Client',
			'client_contact' => $ord['client_contact'],
			'client_address' => trim($ord['client_address']) !== '' ? $ord['client_address'] : 'Iloilo City',
			'grand_total'    => (float)$ord['grand_total'],
			'payment_status' => $paymentLabel,
			'status_label'   => $statusLabel,
			'status_badge'   => $statusBadge,
			'package_text'   => $packageText
		];

		if ($hasInstallDate) {
			$installationsByDate[$installDateRaw][] = $record;
		}

		$mapOrdersData[] = $record;
	}
}

// 9. Recent System Logs (Pulls from `system_logs` if available, plus orders & low stock)
$systemLogs = [];
$sysLogRes = $connect->query("SELECT sl.action, sl.details, sl.created_at, u.username
                              FROM system_logs sl
                              LEFT JOIN users u ON sl.user_id = u.user_id
                              ORDER BY sl.log_id DESC LIMIT 6");
if ($sysLogRes && $sysLogRes->num_rows > 0) {
	while ($sl = $sysLogRes->fetch_assoc()) {
		$who = !empty($sl['username']) ? $sl['username'] : 'System';
		$systemLogs[] = [
			'title' => $sl['action'] . ' • ' . $who,
			'meta'  => date('M d, Y h:i A', strtotime($sl['created_at'])) . ' — ' . $sl['details'],
			'type'  => 'log'
		];
	}
} else {
	$recentOrdersSql = "SELECT orders.order_id, orders.order_date, orders.grand_total, users.username 
	                    FROM orders 
	                    LEFT JOIN users ON orders.user_id = users.user_id 
	                    WHERE orders.order_status = 1 
	                    ORDER BY orders.order_id DESC LIMIT 6";
	$recentOrdersRes = $connect->query($recentOrdersSql);
	if ($recentOrdersRes) {
		while ($r = $recentOrdersRes->fetch_assoc()) {
			$userLabel = !empty($r['username']) ? $r['username'] : 'Staff';
			$systemLogs[] = [
				'title' => 'Order #' . $r['order_id'] . ' logged by ' . $userLabel,
				'meta'  => date('M d, Y', strtotime($r['order_date'])) . ' • ₱' . number_format((float)$r['grand_total'], 2),
				'type'  => 'order'
			];
		}
	}
}

$monthlyLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$incomeValues  = array_values($monthlyIncome);
$expenseValues = array_values($monthlyExpenses);

$connect->close();
?>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />

<style type="text/css">
	body {
		background-color: #f4f7fb;
	}

	.ops-wrapper {
		padding: 10px 5px 30px 5px;
		font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
		color: #0f172a;
	}

	/* Top Header & Filter Pill Bar */
	.ops-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 15px;
		margin-bottom: 22px;
	}

	.ops-title {
		margin: 0;
		font-size: 24px;
		font-weight: 700;
		color: #0f172a;
		letter-spacing: -0.02em;
	}

	.ops-filter-bar {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 6px;
		background: #ffffff;
		padding: 6px 8px;
		border-radius: 12px;
		border: 1px solid #e2e8f0;
		box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
	}

	.ops-period-btn {
		padding: 7px 14px;
		border-radius: 8px;
		font-size: 13px;
		font-weight: 600;
		color: #334155;
		text-decoration: none !important;
		transition: all 0.15s ease;
	}

	.ops-period-btn:hover {
		background-color: #f1f5f9;
		color: #0f172a;
	}

	.ops-period-btn.active {
		background-color: #1453b8;
		color: #ffffff !important;
	}

	.ops-date-input {
		border: 1px solid #cbd5e1;
		border-radius: 8px;
		padding: 5px 10px;
		font-size: 13px;
		color: #1e293b;
		margin-left: 4px;
		height: 33px;
	}

	/* 5-Column KPI Grid */
	.ops-kpi-grid {
		display: grid;
		grid-template-columns: repeat(5, 1fr);
		gap: 16px;
		margin-bottom: 20px;
	}

	@media (max-width: 1199px) {
		.ops-kpi-grid { grid-template-columns: repeat(3, 1fr); }
	}
	@media (max-width: 767px) {
		.ops-kpi-grid { grid-template-columns: repeat(1, 1fr); }
	}

	.ops-kpi-card {
		position: relative;
		background: #ffffff;
		border: 1px solid #e2e8f0;
		border-radius: 14px;
		padding: 18px 20px;
		box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
		display: flex;
		flex-direction: column;
		justify-content: space-between;
	}

	/* Feature 1: Pulsing Red Out-of-Stock Notification Dot */
	.oos-alert-link {
		position: absolute;
		top: -7px;
		right: -7px;
		display: inline-flex;
		align-items: center;
		gap: 5px;
		background: #dc2626;
		color: #ffffff !important;
		font-size: 11px;
		font-weight: 700;
		padding: 3px 8px;
		border-radius: 999px;
		text-decoration: none !important;
		box-shadow: 0 2px 8px rgba(220, 38, 38, 0.45);
		z-index: 5;
	}

	.oos-pulse-dot {
		width: 8px;
		height: 8px;
		border-radius: 50%;
		background: #ffffff;
		display: inline-block;
		animation: oosPulse 1.4s infinite;
	}

	@keyframes oosPulse {
		0% {
			box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.85);
			transform: scale(1);
		}
		70% {
			box-shadow: 0 0 0 6px rgba(255, 255, 255, 0);
			transform: scale(1.1);
		}
		100% {
			box-shadow: 0 0 0 0 rgba(255, 255, 255, 0);
			transform: scale(1);
		}
	}

	.ops-kpi-top {
		display: flex;
		align-items: center;
		justify-content: space-between;
		margin-bottom: 14px;
	}

	.ops-kpi-icon {
		width: 38px;
		height: 38px;
		border-radius: 10px;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 17px;
	}

	.icon-amber  { background: #fef3c7; color: #b45309; }
	.icon-yellow { background: #fef9c3; color: #ca8a04; }
	.icon-green  { background: #dcfce7; color: #15803d; }
	.icon-rose   { background: #ffe4e6; color: #be123c; }
	.icon-purple { background: #f3e8ff; color: #7e22ce; }

	.ops-kpi-value {
		font-size: 20px;
		font-weight: 700;
		color: #0f172a;
	}

	.ops-kpi-label {
		font-size: 13.5px;
		font-weight: 600;
		color: #334155;
		margin-bottom: 10px;
	}

	.ops-kpi-sub {
		font-size: 12px;
		color: #64748b;
		padding-top: 10px;
		border-top: 1px solid #f1f5f9;
	}

	/* Shared White Card Container */
	.ops-card {
		background: #ffffff;
		border: 1px solid #e2e8f0;
		border-radius: 14px;
		padding: 20px;
		box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
		margin-bottom: 20px;
	}

	.ops-card-title {
		margin: 0 0 14px 0;
		font-size: 16px;
		font-weight: 700;
		color: #0f172a;
	}

	/* Calendar Strip & Installation Counter Badge */
	.ops-cal-toolbar {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 10px;
		margin-bottom: 16px;
	}

	.ops-cal-hint {
		margin: 0;
		font-size: 13px;
		color: #64748b;
	}

	.ops-cal-nav button {
		background: #ffffff;
		border: 1px solid #cbd5e1;
		border-radius: 8px;
		padding: 5px 12px;
		font-size: 12.5px;
		font-weight: 600;
		color: #334155;
		margin-left: 4px;
		cursor: pointer;
	}

	.ops-cal-nav button:hover {
		background: #f8fafc;
	}

	.ops-cal-weekdays,
	.ops-cal-days {
		display: grid;
		grid-template-columns: repeat(7, 1fr);
		text-align: center;
	}

	.ops-cal-weekdays {
		font-size: 12.5px;
		font-weight: 600;
		color: #64748b;
		padding-bottom: 10px;
		border-bottom: 1px solid #f1f5f9;
	}

	.ops-cal-days {
		gap: 6px;
		padding-top: 10px;
	}

	.ops-cal-cell {
		position: relative;
		min-height: 54px;
		padding: 6px 4px;
		border-radius: 8px;
		font-size: 13px;
		font-weight: 500;
		color: #1e293b;
		cursor: pointer;
		border: 1px solid #f1f5f9;
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: flex-start;
		gap: 4px;
	}

	.ops-cal-cell.empty {
		border-color: transparent;
		cursor: default;
	}

	.ops-cal-cell:hover:not(.empty) {
		background: #eff6ff;
		border-color: #bfdbfe;
	}

	.ops-cal-cell.selected {
		background: #dbeafe;
		border-color: #1453b8;
		font-weight: 700;
	}

	.ops-cal-cell.today {
		background: #1453b8;
		color: #ffffff;
		font-weight: 700;
	}

	.ops-cal-cell.today .install-count-badge {
		background: #ffffff;
		color: #1453b8;
	}

	.install-count-badge {
		display: inline-block;
		background: #1453b8;
		color: #ffffff;
		font-size: 10.5px;
		font-weight: 700;
		padding: 1px 6px;
		border-radius: 999px;
		line-height: 1.3;
	}

	.install-details-panel {
		margin-top: 16px;
		padding: 14px 16px;
		background: #f8fafc;
		border: 1px solid #e2e8f0;
		border-radius: 10px;
	}

	.install-details-header {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 8px;
		margin-bottom: 10px;
		padding-bottom: 8px;
		border-bottom: 1px solid #e2e8f0;
	}

	.install-item-card {
		background: #ffffff;
		border: 1px solid #e2e8f0;
		border-left: 4px solid #1453b8;
		border-radius: 8px;
		padding: 10px 14px;
		margin-bottom: 8px;
	}

	.install-item-card:last-child {
		margin-bottom: 0;
	}

	/* Bottom 3-Column Operations Grid */
	.ops-bottom-grid {
		display: grid;
		grid-template-columns: repeat(3, 1fr);
		gap: 18px;
	}

	@media (max-width: 991px) {
		.ops-bottom-grid { grid-template-columns: 1fr; }
	}

	.ops-chart-box {
		position: relative;
		height: 260px;
		width: 100%;
	}

	.ops-log-list {
		list-style: none;
		padding: 0;
		margin: 0;
		max-height: 260px;
		overflow-y: auto;
	}

	.ops-log-item {
		padding: 10px 0;
		border-bottom: 1px solid #f1f5f9;
		font-size: 13px;
	}

	.ops-log-item:last-child {
		border-bottom: none;
	}

	.ops-log-title {
		font-weight: 600;
		color: #1e293b;
	}

	.ops-log-meta {
		font-size: 11.5px;
		color: #64748b;
		margin-top: 2px;
	}

	/* Feature 3: Map Period Filter Bar */
	.map-filter-tabs {
		display: flex;
		flex-wrap: wrap;
		gap: 5px;
		margin-bottom: 10px;
	}

	.map-period-btn {
		border: 1px solid #cbd5e1;
		background: #f8fafc;
		color: #334155;
		border-radius: 6px;
		padding: 3px 9px;
		font-size: 11.5px;
		font-weight: 600;
		cursor: pointer;
		transition: all 0.15s ease;
	}

	.map-period-btn:hover {
		background: #eff6ff;
		border-color: #93c5fd;
	}

	.map-period-btn.active {
		background: #1453b8;
		border-color: #1453b8;
		color: #ffffff;
	}

	#clientPinsMap {
		height: 230px;
		width: 100%;
		border-radius: 10px;
		z-index: 1;
	}
</style>

<div class="ops-wrapper">
	<!-- Header & Period Filter -->
	<div class="ops-header">
		<h1 class="ops-title">Solar Installation Operations</h1>

		<form method="GET" action="dashboard.php" class="ops-filter-bar" id="periodFilterForm">
			<input type="hidden" name="period" id="periodInput" value="<?php echo htmlspecialchars($period, ENT_QUOTES, 'UTF-8'); ?>">
			<a href="?period=weekly&date=<?php echo urlencode($anchorDate); ?>" class="ops-period-btn <?php echo $period === 'weekly' ? 'active' : ''; ?>">Weekly</a>
			<a href="?period=monthly&date=<?php echo urlencode($anchorDate); ?>" class="ops-period-btn <?php echo $period === 'monthly' ? 'active' : ''; ?>">Monthly</a>
			<a href="?period=quarterly&date=<?php echo urlencode($anchorDate); ?>" class="ops-period-btn <?php echo $period === 'quarterly' ? 'active' : ''; ?>">Quarterly</a>
			<a href="?period=yearly&date=<?php echo urlencode($anchorDate); ?>" class="ops-period-btn <?php echo $period === 'yearly' ? 'active' : ''; ?>">Yearly</a>
			<input type="date" name="date" class="ops-date-input" value="<?php echo htmlspecialchars($anchorDate, ENT_QUOTES, 'UTF-8'); ?>" onchange="document.getElementById('periodFilterForm').submit();">
		</form>
	</div>

	<!-- 5 KPI Cards -->
	<div class="ops-kpi-grid">
		<!-- KPI 1: Number of Stocks + Out-of-Stock Pulsing Red Notification -->
		<div class="ops-kpi-card" id="stocksKpiCard">
			<?php if ($outOfStockCount > 0) {
				$oosTitle = 'Out of Stock (' . $outOfStockCount . '): ' . implode(', ', $outOfStockNames);
			?>
				<a href="product.php?filter=out_of_stock"
				   class="oos-alert-link"
				   title="<?php echo htmlspecialchars($oosTitle, ENT_QUOTES, 'UTF-8'); ?>">
					<span class="oos-pulse-dot"></span>
					<span><?php echo (int)$outOfStockCount; ?> Out</span>
				</a>
			<?php } ?>
			<div>
				<div class="ops-kpi-top">
					<div class="ops-kpi-icon icon-amber"><i class="glyphicon glyphicon-th-large"></i></div>
					<span class="ops-kpi-value"><?php echo number_format($totalStocks); ?></span>
				</div>
				<div class="ops-kpi-label">Number of Stocks</div>
			</div>
			<div class="ops-kpi-sub">
				<?php if ($outOfStockCount > 0) { ?>
					<a href="product.php?filter=out_of_stock" class="text-danger" style="font-weight:600;">
						<?php echo (int)$outOfStockCount; ?> out-of-stock item(s) — view list &rarr;
					</a>
				<?php } else { ?>
					Active inventory units
				<?php } ?>
			</div>
		</div>

		<div class="ops-kpi-card">
			<div>
				<div class="ops-kpi-top">
					<div class="ops-kpi-icon icon-yellow"><i class="glyphicon glyphicon-bell"></i></div>
					<span class="ops-kpi-value"><?php echo number_format($totalClients); ?></span>
				</div>
				<div class="ops-kpi-label">Total Clients</div>
			</div>
			<div class="ops-kpi-sub">Active client accounts</div>
		</div>

		<div class="ops-kpi-card">
			<div>
				<div class="ops-kpi-top">
					<div class="ops-kpi-icon icon-green"><strong>₱</strong></div>
					<span class="ops-kpi-value">₱<?php echo number_format($totalRevenue, 2); ?></span>
				</div>
				<div class="ops-kpi-label">Total Revenue</div>
			</div>
			<div class="ops-kpi-sub">Payments collected in period</div>
		</div>

		<div class="ops-kpi-card">
			<div>
				<div class="ops-kpi-top">
					<div class="ops-kpi-icon icon-rose"><i class="glyphicon glyphicon-stats"></i></div>
					<span class="ops-kpi-value">₱<?php echo number_format($totalExpenses, 2); ?></span>
				</div>
				<div class="ops-kpi-label">Expenses</div>
			</div>
			<div class="ops-kpi-sub">Logged in period</div>
		</div>

		<div class="ops-kpi-card">
			<div>
				<div class="ops-kpi-top">
					<div class="ops-kpi-icon icon-purple"><i class="glyphicon glyphicon-wrench"></i></div>
					<span class="ops-kpi-value"><?php echo number_format($pendingInstall); ?></span>
				</div>
				<div class="ops-kpi-label">Pending for Installation</div>
			</div>
			<div class="ops-kpi-sub">Awaiting site deployment</div>
		</div>
	</div>

	<!-- Calendar Strip + Scheduled Installation Details -->
	<div class="ops-card">
		<div class="ops-cal-toolbar">
			<p class="ops-cal-hint" id="calHintText">Click any date to view scheduled installations, client details &amp; package info. (<strong id="calMonthLabel"></strong>)</p>
			<div class="ops-cal-nav">
				<button type="button" id="calPrevBtn">&larr; Prev</button>
				<button type="button" id="calTodayBtn">This Month</button>
				<button type="button" id="calNextBtn">Next &rarr;</button>
			</div>
		</div>

		<div class="ops-cal-weekdays">
			<div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
		</div>
		<div class="ops-cal-days" id="opsCalendarDays"></div>

		<div class="install-details-panel" id="installDetailsPanel">
			<div class="install-details-header">
				<div>
					<strong id="selectedInstallDateTitle">Select a date on the calendar</strong>
					<span class="text-muted" id="selectedInstallCountLabel" style="margin-left:8px; font-size:12.5px;"></span>
				</div>
				<button type="button" class="btn btn-xs btn-default" id="clearInstallDetailsBtn" style="display:none;">Close</button>
			</div>
			<div id="installDetailsBody">
				<p class="text-muted" style="margin:0; font-size:13px;">Click any day cell above to inspect scheduled client installations, addresses, and packages.</p>
			</div>
		</div>
	</div>

	<!-- Bottom 3-Column Grid -->
	<div class="ops-bottom-grid">
		<!-- Monthly Income vs. Expenses -->
		<div class="ops-card" style="margin-bottom:0;">
			<h2 class="ops-card-title">Monthly Income vs. Expenses</h2>
			<div class="ops-chart-box">
				<canvas id="incomeExpenseChart"></canvas>
			</div>
		</div>

		<!-- System Logs -->
		<div class="ops-card" style="margin-bottom:0;">
			<h2 class="ops-card-title">System Logs</h2>
			<ul class="ops-log-list">
				<?php if (!empty($systemLogs)) { ?>
					<?php foreach ($systemLogs as $log) { ?>
						<li class="ops-log-item">
							<div class="ops-log-title"><?php echo htmlspecialchars($log['title'], ENT_QUOTES, 'UTF-8'); ?></div>
							<div class="ops-log-meta"><?php echo htmlspecialchars($log['meta'], ENT_QUOTES, 'UTF-8'); ?></div>
						</li>
					<?php } ?>
				<?php } else { ?>
					<li class="ops-log-item text-muted">No recent system activity recorded.</li>
				<?php } ?>
			</ul>
		</div>

		<!-- Client Pins with Dynamic Period Filters -->
		<div class="ops-card" style="margin-bottom:0;">
			<h2 class="ops-card-title" style="margin-bottom:8px;">Client Pins</h2>
			<div class="map-filter-tabs" id="mapPeriodFilterTabs" role="group" aria-label="Client map timeframe filter">
				<button type="button" class="map-period-btn <?php echo $period === 'weekly' ? 'active' : ''; ?>" data-map-period="weekly">Weekly</button>
				<button type="button" class="map-period-btn <?php echo $period === 'monthly' ? 'active' : ''; ?>" data-map-period="monthly">Monthly</button>
				<button type="button" class="map-period-btn <?php echo $period === 'quarterly' ? 'active' : ''; ?>" data-map-period="quarterly">Quarterly</button>
				<button type="button" class="map-period-btn <?php echo $period === 'yearly' ? 'active' : ''; ?>" data-map-period="yearly">Yearly</button>
			</div>
			<div id="clientPinsMap"></div>
			<div id="mapPinsSummary" style="margin-top:8px; font-size:11.5px; color:#64748b;">Showing markers for current filter...</div>
		</div>
	</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script type="text/javascript">
	$(function () {
		$('#navDashboard').addClass('active');

		var installationsByDate = <?php echo json_encode($installationsByDate, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?> || {};
		var mapOrdersData = <?php echo json_encode($mapOrdersData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?> || [];
		var anchorDateStr = <?php echo json_encode($anchorDate); ?>;
		var initialMapPeriod = <?php echo json_encode($period); ?>;

		function escapeHtml(str) {
			return String(str || '')
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;')
				.replace(/'/g, '&#039;');
		}

		// 1. Monthly Income vs. Expenses Chart
		var chartCanvas = document.getElementById('incomeExpenseChart');
		if (chartCanvas && typeof Chart !== 'undefined') {
			new Chart(chartCanvas.getContext('2d'), {
				type: 'bar',
				data: {
					labels: <?php echo json_encode($monthlyLabels); ?>,
					datasets: [
						{
							label: 'Income (₱)',
							data: <?php echo json_encode($incomeValues); ?>,
							backgroundColor: '#1453b8',
							borderRadius: 5
						},
						{
							label: 'Expenses (₱)',
							data: <?php echo json_encode($expenseValues); ?>,
							backgroundColor: '#f43f5e',
							borderRadius: 5
						}
					]
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					plugins: {
						legend: { position: 'top' },
						tooltip: {
							callbacks: {
								label: function(ctx) {
									return ctx.dataset.label + ': ₱' + Number(ctx.parsed.y || 0).toLocaleString('en-PH', {
										minimumFractionDigits: 2,
										maximumFractionDigits: 2
									});
								}
							}
						}
					},
					scales: {
						y: {
							beginAtZero: true,
							ticks: {
								callback: function(val) {
									return '₱' + Number(val).toLocaleString('en-PH');
								}
							}
						}
					}
				}
			});
		}

		// 2. Interactive Calendar Strip with Installation Counter & Client Details Panel
		var viewDate = new Date('<?php echo $startStr; ?>T00:00:00');
		var nowLocal = new Date();
		var todayStr = nowLocal.getFullYear() + '-' +
			String(nowLocal.getMonth() + 1).padStart(2, '0') + '-' +
			String(nowLocal.getDate()).padStart(2, '0');
		var selectedDateStr = null;

		function renderInstallationsForDate(dateKey) {
			selectedDateStr = dateKey;
			$('.ops-cal-cell').removeClass('selected');
			$('.ops-cal-cell[data-date="' + dateKey + '"]').addClass('selected');

			var list = installationsByDate[dateKey] || [];
			var formattedDate = new Date(dateKey + 'T00:00:00').toLocaleDateString('en-US', {
				weekday: 'short', year: 'numeric', month: 'short', day: 'numeric'
			});

			$('#selectedInstallDateTitle').text('Installations on ' + formattedDate);
			$('#selectedInstallCountLabel').text('(' + list.length + (list.length === 1 ? ' scheduled installation' : ' scheduled installations') + ')');
			$('#clearInstallDetailsBtn').show();

			if (list.length === 0) {
				$('#installDetailsBody').html('<p class="text-muted" style="margin:0; font-size:13px;">No installations scheduled for this date.</p>');
				return;
			}

			var html = '';
			list.forEach(function(item) {
				var totalFormatted = '₱' + Number(item.grand_total || 0).toLocaleString('en-PH', {
					minimumFractionDigits: 2,
					maximumFractionDigits: 2
				});
				html += '<div class="install-item-card">' +
					'<div style="display:flex; flex-wrap:wrap; justify-content:space-between; gap:6px; margin-bottom:4px;">' +
						'<div>' +
							'<strong style="font-size:14px; color:#0f172a;">' + escapeHtml(item.client_name) + '</strong> ' +
							'<span class="label label-' + escapeHtml(item.status_badge) + '">' + escapeHtml(item.status_label) + '</span> ' +
							'<span class="label label-default">Order #' + escapeHtml(item.order_id) + '</span>' +
						'</div>' +
						'<div style="font-weight:700; color:#15803d;">' + totalFormatted + ' (' + escapeHtml(item.payment_status) + ')</div>' +
					'</div>' +
					'<div style="font-size:12.5px; color:#334155; margin-bottom:3px;">' +
						'<i class="glyphicon glyphicon-map-marker"></i> <strong>Address:</strong> ' + escapeHtml(item.client_address) +
						(item.client_contact ? ' &nbsp;|&nbsp; <i class="glyphicon glyphicon-earphone"></i> ' + escapeHtml(item.client_contact) : '') +
					'</div>' +
					'<div style="font-size:12.5px; color:#475569;">' +
						'<i class="glyphicon glyphicon-flash"></i> <strong>Package / Order Items:</strong> ' + escapeHtml(item.package_text) +
					'</div>' +
				'</div>';
			});

			$('#installDetailsBody').html(html);
		}

		function renderCalendar() {
			var year = viewDate.getFullYear();
			var month = viewDate.getMonth();
			var monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
			$('#calMonthLabel').text(monthNames[month] + ' ' + year);

			var firstDay = new Date(year, month, 1).getDay();
			var daysInMonth = new Date(year, month + 1, 0).getDate();
			var container = $('#opsCalendarDays').empty();

			for (var i = 0; i < firstDay; i++) {
				container.append('<div class="ops-cal-cell empty"></div>');
			}

			for (var d = 1; d <= daysInMonth; d++) {
				var mm = String(month + 1).padStart(2, '0');
				var dd = String(d).padStart(2, '0');
				var fullDate = year + '-' + mm + '-' + dd;
				var cls = 'ops-cal-cell';
				if (fullDate === todayStr) cls += ' today';
				if (fullDate === selectedDateStr) cls += ' selected';

				var count = (installationsByDate[fullDate] && installationsByDate[fullDate].length) ? installationsByDate[fullDate].length : 0;
				var badgeHtml = count > 0
					? '<span class="install-count-badge" title="' + count + ' scheduled installation(s)">' + count + ' ' + (count === 1 ? 'install' : 'installs') + '</span>'
					: '';

				container.append('<div class="' + cls + '" data-date="' + fullDate + '"><span>' + d + '</span>' + badgeHtml + '</div>');
			}
		}

		$('#calPrevBtn').on('click', function() {
			viewDate.setMonth(viewDate.getMonth() - 1);
			renderCalendar();
		});
		$('#calNextBtn').on('click', function() {
			viewDate.setMonth(viewDate.getMonth() + 1);
			renderCalendar();
		});
		$('#calTodayBtn').on('click', function() {
			viewDate = new Date();
			renderCalendar();
		});
		$('#clearInstallDetailsBtn').on('click', function() {
			selectedDateStr = null;
			$('.ops-cal-cell').removeClass('selected');
			$('#selectedInstallDateTitle').text('Select a date on the calendar');
			$('#selectedInstallCountLabel').text('');
			$('#clearInstallDetailsBtn').hide();
			$('#installDetailsBody').html('<p class="text-muted" style="margin:0; font-size:13px;">Click any day cell above to inspect scheduled client installations, addresses, and packages.</p>');
		});

		$(document).on('click', '.ops-cal-cell:not(.empty)', function() {
			var clickedDate = $(this).data('date');
			renderInstallationsForDate(clickedDate);
		});

		renderCalendar();

		// 3. Leaflet Client Pins Map with Dynamic Weekly / Monthly / Quarterly / Yearly Filtering
		function getPeriodBoundsJs(periodKey, baseDateStr) {
			var parts = (baseDateStr || todayStr).split('-');
			var d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
			if (isNaN(d.getTime())) d = new Date();

			var s, e;
			if (periodKey === 'weekly') {
				s = new Date(d.getFullYear(), d.getMonth(), d.getDate() - d.getDay());
				e = new Date(s.getFullYear(), s.getMonth(), s.getDate() + 6);
			} else if (periodKey === 'quarterly') {
				var qStartMonth = Math.floor(d.getMonth() / 3) * 3;
				s = new Date(d.getFullYear(), qStartMonth, 1);
				e = new Date(d.getFullYear(), qStartMonth + 3, 0);
			} else if (periodKey === 'yearly') {
				s = new Date(d.getFullYear(), 0, 1);
				e = new Date(d.getFullYear(), 11, 31);
			} else {
				s = new Date(d.getFullYear(), d.getMonth(), 1);
				e = new Date(d.getFullYear(), d.getMonth() + 1, 0);
			}

			var toIso = function(dtObj) {
				return dtObj.getFullYear() + '-' +
					String(dtObj.getMonth() + 1).padStart(2, '0') + '-' +
					String(dtObj.getDate()).padStart(2, '0');
			};
			return { start: toIso(s), end: toIso(e) };
		}

		// Fallback coordinates around Iloilo City / Panay when address cannot be geocoded
		var fallbackCoords = [
			[10.7202, 122.5621], // Iloilo City Proper
			[10.7469, 122.5628], // Jaro, Iloilo City
			[10.7647, 122.5481], // Pavia, Iloilo
			[10.6928, 122.5177], // Arevalo, Iloilo City
			[10.6464, 122.2356]  // Miagao, Iloilo
		];

		var geocodeCache = {};
		try {
			geocodeCache = JSON.parse(localStorage.getItem('solar_crm_geo_cache_v1') || '{}') || {};
		} catch (e) {
			geocodeCache = {};
		}

		function saveGeocodeCache() {
			try {
				localStorage.setItem('solar_crm_geo_cache_v1', JSON.stringify(geocodeCache));
			} catch (e) {}
		}

		function resolveCoords(address, index) {
			return new Promise(function(resolve) {
				var cleanAddr = (address || '').trim();
				var fb = fallbackCoords[index % fallbackCoords.length];
				// Slight jitter so overlapping fallback pins remain clickable
				var jitterLat = fb[0] + ((index % 5) - 2) * 0.004;
				var jitterLng = fb[1] + (Math.floor(index / 5) % 5 - 2) * 0.004;
				var fallbackLatLng = [jitterLat, jitterLng];

				if (!cleanAddr || cleanAddr.length < 4) {
					resolve(fallbackLatLng);
					return;
				}

				var cacheKey = cleanAddr.toLowerCase();
				if (geocodeCache[cacheKey]) {
					resolve(geocodeCache[cacheKey]);
					return;
				}

				var queryAddr = cleanAddr.toLowerCase().indexOf('philippines') === -1
					? cleanAddr + ', Iloilo, Philippines'
					: cleanAddr;

				fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(queryAddr), {
					headers: { 'Accept': 'application/json' }
				})
				.then(function(resp) { return resp.ok ? resp.json() : []; })
				.then(function(results) {
					if (Array.isArray(results) && results.length > 0 && results[0].lat && results[0].lon) {
						var coords = [parseFloat(results[0].lat), parseFloat(results[0].lon)];
						geocodeCache[cacheKey] = coords;
						saveGeocodeCache();
						resolve(coords);
					} else {
						resolve(fallbackLatLng);
					}
				})
				.catch(function() {
					resolve(fallbackLatLng);
				});
			});
		}

		var map = null;
		var markersLayer = null;
		var currentMapPeriod = initialMapPeriod;

		if (typeof L !== 'undefined' && document.getElementById('clientPinsMap')) {
			map = L.map('clientPinsMap').setView([10.7202, 122.5621], 11);
			L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
				attribution: '&copy; OpenStreetMap contributors'
			}).addTo(map);
			markersLayer = L.layerGroup().addTo(map);
		}

		function renderClientPins(periodKey) {
			currentMapPeriod = periodKey;
			$('.map-period-btn').removeClass('active');
			$('.map-period-btn[data-map-period="' + periodKey + '"]').addClass('active');

			if (!map || !markersLayer) return;
			markersLayer.clearLayers();

			var bounds = getPeriodBoundsJs(periodKey, anchorDateStr);
			var filtered = mapOrdersData.filter(function(rec) {
				var targetDate = rec.install_date || rec.order_date || '';
				return targetDate && targetDate >= bounds.start && targetDate <= bounds.end;
			});

			$('#mapPinsSummary').text(
				periodKey.charAt(0).toUpperCase() + periodKey.slice(1) +
				' (' + bounds.start + ' to ' + bounds.end + '): ' +
				filtered.length + (filtered.length === 1 ? ' client pin' : ' client pins')
			);

			var latLngs = [];
			filtered.forEach(function(rec, idx) {
				resolveCoords(rec.client_address, idx).then(function(coords) {
					var popupHtml =
						'<div style="min-width:190px; font-size:12.5px; line-height:1.45;">' +
							'<div><strong>Client:</strong> ' + escapeHtml(rec.client_name) + '</div>' +
							'<div><strong>Address:</strong> ' + escapeHtml(rec.client_address) + '</div>' +
							'<div><strong>Status:</strong> ' + escapeHtml(rec.status_label) + ' (' + escapeHtml(rec.payment_status) + ')</div>' +
							(rec.install_date ? '<div><strong>Install Date:</strong> ' + escapeHtml(rec.install_date) + '</div>' : '') +
						'</div>';

					var marker = L.marker(coords).bindPopup(popupHtml);
					markersLayer.addLayer(marker);
					latLngs.push(coords);

					if (latLngs.length === 1) {
						map.setView(coords, 11);
					} else if (latLngs.length > 1) {
						map.fitBounds(latLngs, { padding: [20, 20], maxZoom: 13 });
					}
				});
			});
		}

		$(document).on('click', '.map-period-btn', function() {
			var p = $(this).data('map-period');
			renderClientPins(p);
		});

		renderClientPins(currentMapPeriod);
	});
</script>

<?php require_once 'includes/footer.php'; ?>
