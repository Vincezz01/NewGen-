<?php require_once 'includes/header.php'; ?>

<?php
// Default date range: current month
$defaultStart = date('Y-m-01');
$defaultEnd   = date('Y-m-t');

// Initial 5 KPI Cards values
$totalStocks = 0;
$outOfStockCount = 0;
$qStock = $connect->query("SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(TRIM(quantity), ''), '0') AS SIGNED)), 0) AS total_units FROM product WHERE status = 1");
if ($qStock && $r = $qStock->fetch_assoc()) $totalStocks = (int)$r['total_units'];

$qOos = $connect->query("SELECT COUNT(*) AS cnt FROM product WHERE status = 1 AND CAST(COALESCE(NULLIF(TRIM(quantity), ''), '0') AS SIGNED) <= 0");
if ($qOos && $r = $qOos->fetch_assoc()) $outOfStockCount = (int)$r['cnt'];

$totalClients = 0;
$qClients = $connect->query("SELECT COUNT(*) AS cnt FROM clients");
if ($qClients && $r = $qClients->fetch_assoc()) $totalClients = (int)$r['cnt'];
if ($totalClients === 0) {
	$qOrdClients = $connect->query("SELECT COUNT(DISTINCT NULLIF(TRIM(client_name), '')) AS cnt FROM orders WHERE order_status = 1");
	if ($qOrdClients && $r = $qOrdClients->fetch_assoc()) $totalClients = (int)$r['cnt'];
}

$totalRevenue = 0.0;
$revStmt = $connect->prepare("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(paid), '') AS DECIMAL(12,2))), 0) AS rev FROM orders WHERE order_status = 1 AND DATE(order_date) BETWEEN ? AND ?");
if ($revStmt) {
	$revStmt->bind_param('ss', $defaultStart, $defaultEnd);
	$revStmt->execute();
	$res = $revStmt->get_result();
	if ($res && $r = $res->fetch_assoc()) $totalRevenue = (float)$r['rev'];
	$revStmt->close();
}

$totalExpenses = 0.0;
$expCheck = $connect->query("SHOW TABLES LIKE 'expenses'");
if ($expCheck && $expCheck->num_rows > 0) {
	$expStmt = $connect->prepare("SELECT COALESCE(SUM(amount), 0) AS exp_total FROM expenses WHERE DATE(COALESCE(expense_date, exp_date)) BETWEEN ? AND ?");
	if ($expStmt) {
		$expStmt->bind_param('ss', $defaultStart, $defaultEnd);
		$expStmt->execute();
		$res = $expStmt->get_result();
		if ($res && $r = $res->fetch_assoc()) $totalExpenses = (float)$r['exp_total'];
		$expStmt->close();
	}
}

$pendingInstall = 0;
$qPend = $connect->query("SELECT COUNT(*) AS cnt FROM orders WHERE order_status = 1 AND (install_date IS NULL OR install_date = '0000-00-00' OR install_date >= CURDATE())");
if ($qPend && $r = $qPend->fetch_assoc()) $pendingInstall = (int)$r['cnt'];

// Products list for individual product inventory report selector
$productsForFilter = [];
$pRes = $connect->query("SELECT product_id, product_name FROM product WHERE status = 1 ORDER BY product_name ASC");
if ($pRes) {
	while ($pr = $pRes->fetch_assoc()) {
		$productsForFilter[] = $pr;
	}
}
?>

<style type="text/css">
	.rp-kpi-grid {
		display: grid;
		grid-template-columns: repeat(5, 1fr);
		gap: 14px;
		margin-bottom: 20px;
	}
	@media (max-width: 1199px) { .rp-kpi-grid { grid-template-columns: repeat(3, 1fr); } }
	@media (max-width: 767px)  { .rp-kpi-grid { grid-template-columns: 1fr; } }

	.rp-kpi-card {
		background: #ffffff;
		border: 2px solid #e2e8f0;
		border-radius: 12px;
		padding: 16px 18px;
		box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
		display: flex;
		flex-direction: column;
		justify-content: space-between;
		cursor: pointer;
		transition: all 0.18s ease;
	}
	.rp-kpi-card:hover {
		border-color: #93c5fd;
		transform: translateY(-2px);
		box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
	}
	.rp-kpi-card.active {
		border-color: #1453b8;
		background: #f8fbff;
		box-shadow: 0 4px 12px rgba(20, 83, 184, 0.14);
	}
	.rp-kpi-top {
		display: flex;
		align-items: center;
		justify-content: space-between;
		margin-bottom: 10px;
	}
	.rp-kpi-icon {
		width: 36px;
		height: 36px;
		border-radius: 9px;
		display: flex;
		align-items: center;
		justify-content: center;
		font-size: 16px;
	}
	.rp-amber  { background: #fef3c7; color: #b45309; }
	.rp-yellow { background: #fef9c3; color: #ca8a04; }
	.rp-green  { background: #dcfce7; color: #15803d; }
	.rp-rose   { background: #ffe4e6; color: #be123c; }
	.rp-purple { background: #f3e8ff; color: #7e22ce; }

	.rp-kpi-value { font-size: 19px; font-weight: 700; color: #0f172a; }
	.rp-kpi-label { font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px; }
	.rp-kpi-sub   { font-size: 11.5px; color: #64748b; border-top: 1px solid #f1f5f9; padding-top: 8px; }

	.rp-period-pills .btn { margin-right: 4px; margin-bottom: 4px; }
	.rp-period-pills .btn.active { background-color: #1453b8; color: #fff; border-color: #1453b8; }

	.report-header-block {
		border-bottom: 2px solid #e2e8f0;
		margin-bottom: 15px;
		padding-bottom: 8px;
	}
	.report-header-block h3 { margin: 0 0 5px 0; font-weight: 700; color: #0f172a; }
	.report-header-block p  { margin: 0; color: #475569; font-size: 13px; }
	.report-table th { background-color: #f8fafc; }

	.rp-export-toolbar {
		display: flex;
		flex-wrap: wrap;
		gap: 8px;
		align-items: center;
		justify-content: space-between;
		margin-bottom: 15px;
		padding-bottom: 12px;
		border-bottom: 1px solid #e2e8f0;
	}

	@media print {
		.navbar, .sidebar, .breadcrumb, .rp-kpi-grid, #systemReportForm, .panel-default:first-of-type .panel-heading, .rp-export-toolbar {
			display: none !important;
		}
		#reportResultPanel {
			border: none !important;
			box-shadow: none !important;
		}
	}
</style>

<div class="row">
	<div class="col-md-12">
		<ol class="breadcrumb">
			<li><a href="dashboard.php">Home</a></li>
			<li class="active">Reports</li>
		</ol>

		<!-- 5 Clickable Summary KPI Cards (each triggers its own report) -->
		<div class="rp-kpi-grid">
			<div class="rp-kpi-card active js-kpi-report" data-report="stocks" title="Click to generate Number of Stocks report">
				<div>
					<div class="rp-kpi-top">
						<div class="rp-kpi-icon rp-amber"><i class="glyphicon glyphicon-th-large"></i></div>
						<span class="rp-kpi-value" id="kpiStocks"><?= number_format($totalStocks) ?></span>
					</div>
					<div class="rp-kpi-label">Number of Stocks</div>
				</div>
				<div class="rp-kpi-sub" id="kpiStocksSub">
					<?= $outOfStockCount > 0 ? $outOfStockCount . ' out-of-stock item(s)' : 'Active inventory units' ?>
				</div>
			</div>

			<div class="rp-kpi-card js-kpi-report" data-report="clients" title="Click to generate Total Clients report">
				<div>
					<div class="rp-kpi-top">
						<div class="rp-kpi-icon rp-yellow"><i class="glyphicon glyphicon-user"></i></div>
						<span class="rp-kpi-value" id="kpiClients"><?= number_format($totalClients) ?></span>
					</div>
					<div class="rp-kpi-label">Total Clients</div>
				</div>
				<div class="rp-kpi-sub">Registered client accounts</div>
			</div>

			<div class="rp-kpi-card js-kpi-report" data-report="revenue" title="Click to generate Total Revenue report">
				<div>
					<div class="rp-kpi-top">
						<div class="rp-kpi-icon rp-green"><strong>₱</strong></div>
						<span class="rp-kpi-value" id="kpiRevenue">₱<?= number_format($totalRevenue, 2) ?></span>
					</div>
					<div class="rp-kpi-label">Total Revenue</div>
				</div>
				<div class="rp-kpi-sub">Payments collected in period</div>
			</div>

			<div class="rp-kpi-card js-kpi-report" data-report="expenses" title="Click to generate Expenses report">
				<div>
					<div class="rp-kpi-top">
						<div class="rp-kpi-icon rp-rose"><i class="glyphicon glyphicon-credit-card"></i></div>
						<span class="rp-kpi-value" id="kpiExpenses">₱<?= number_format($totalExpenses, 2) ?></span>
					</div>
					<div class="rp-kpi-label">Expenses</div>
				</div>
				<div class="rp-kpi-sub">Logged expenses in period</div>
			</div>

			<div class="rp-kpi-card js-kpi-report" data-report="pending_install" title="Click to generate Pending for Installation report">
				<div>
					<div class="rp-kpi-top">
						<div class="rp-kpi-icon rp-purple"><i class="glyphicon glyphicon-wrench"></i></div>
						<span class="rp-kpi-value" id="kpiPending"><?= number_format($pendingInstall) ?></span>
					</div>
					<div class="rp-kpi-label">Pending for Installation</div>
				</div>
				<div class="rp-kpi-sub" id="kpiNetSub">Net Profit: ₱<?= number_format($totalRevenue - $totalExpenses, 2) ?></div>
			</div>
		</div>

		<!-- Report Filter Panel (Auto-generates on any change) -->
		<div class="panel panel-default">
			<div class="panel-heading">
				<i class="glyphicon glyphicon-stats"></i> System Report Filters
			</div>
			<div class="panel-body">
				<form id="systemReportForm" method="post" action="php_action/generateReport.php">
					<div class="row">
						<div class="col-md-4 col-sm-6">
							<div class="form-group">
								<label for="reportType">Report Category</label>
								<select class="form-control" id="reportType" name="reportType">
									<option value="stocks">Number of Stocks (Inventory &amp; Stock Movement)</option>
									<option value="clients">Total Clients</option>
									<option value="revenue">Total Revenue (Payments Collected)</option>
									<option value="expenses">Expenses</option>
									<option value="pending_install">Pending for Installation</option>
								</select>
							</div>
						</div>

						<div class="col-md-4 col-sm-6" id="productFilterWrap">
							<div class="form-group">
								<label for="productId">Select Product</label>
								<select class="form-control" id="productId" name="productId">
									<option value="">All Active Products</option>
									<?php foreach ($productsForFilter as $pf): ?>
										<option value="<?= (int)$pf['product_id'] ?>"><?= htmlspecialchars($pf['product_name'], ENT_QUOTES, 'UTF-8') ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>

						<div class="col-md-4 col-sm-6">
							<div class="form-group">
								<label for="groupBy">Sort / Group By</label>
								<select class="form-control" id="groupBy" name="groupBy">
									<option value="detailed">Detailed (Chronological)</option>
									<option value="weekly">Weekly Summary</option>
									<option value="monthly">Monthly Summary</option>
									<option value="quarterly">Quarterly Summary</option>
									<option value="yearly">Yearly Summary</option>
								</select>
							</div>
						</div>
					</div>

					<div class="row">
						<div class="col-md-3 col-sm-6">
							<div class="form-group">
								<label for="startDate">Start Date</label>
								<input type="date" class="form-control" id="startDate" name="startDate" value="<?= $defaultStart ?>" required>
							</div>
						</div>

						<div class="col-md-3 col-sm-6">
							<div class="form-group">
								<label for="endDate">End Date</label>
								<input type="date" class="form-control" id="endDate" name="endDate" value="<?= $defaultEnd ?>" required>
							</div>
						</div>

						<div class="col-md-6 col-sm-12">
							<div class="form-group">
								<label>Quick Period Range</label>
								<div class="rp-period-pills">
									<button type="button" class="btn btn-default btn-sm js-period-preset" data-period="weekly">Weekly</button>
									<button type="button" class="btn btn-default btn-sm js-period-preset active" data-period="monthly">Monthly</button>
									<button type="button" class="btn btn-default btn-sm js-period-preset" data-period="quarterly">Quarterly</button>
									<button type="button" class="btn btn-default btn-sm js-period-preset" data-period="yearly">Yearly</button>
								</div>
							</div>
						</div>
					</div>
				</form>
			</div>
		</div>

		<!-- Report Output & Export Panel -->
		<div class="panel panel-default" id="reportResultPanel">
			<div class="panel-heading">
				<i class="glyphicon glyphicon-list-alt"></i> Report Output
			</div>
			<div class="panel-body">
				<div class="rp-export-toolbar">
					<div class="text-muted" id="reportMetaStatus" style="font-size:13px;">
						<i class="fa fa-spinner fa-spin"></i> Loading report...
					</div>
					<div class="btn-group" role="group">
						<button type="button" class="btn btn-default btn-sm" id="exportWordBtn"><i class="fa fa-file-word-o text-primary"></i> Word (.doc)</button>
						<button type="button" class="btn btn-default btn-sm" id="exportExcelBtn"><i class="fa fa-file-excel-o text-success"></i> Excel (.xls)</button>
						<button type="button" class="btn btn-default btn-sm" id="exportPdfBtn"><i class="fa fa-file-pdf-o text-danger"></i> PDF</button>
						<button type="button" class="btn btn-primary btn-sm" id="printReportBtn"><i class="glyphicon glyphicon-print"></i> Print</button>
					</div>
				</div>

				<div id="reportOutputContainer" class="table-responsive">
					<p class="text-muted text-center" style="padding:20px 0;">
						<i class="fa fa-spinner fa-spin"></i> Loading report...
					</p>
				</div>
			</div>
		</div>

	</div>
</div>

<script src="custom/js/report.js?v=4"></script>
<script>
(function () {
	if (window.__solarReportBound) return;
	window.__solarReportBound = true;

	function fmtDateLabel(iso) {
		if (!iso) return '';
		const parts = iso.split('-');
		if (parts.length !== 3) return iso;
		const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
		return dt.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
	}

	function fmtPeso(num) {
		return '₱' + Number(num || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}

	function escapeText(str) {
		return String(str ?? '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function fetchAndRenderReport() {
		const formEl = document.getElementById('systemReportForm');
		const outEl  = document.getElementById('reportOutputContainer');
		const metaEl = document.getElementById('reportMetaStatus');
		const typeEl = document.getElementById('reportType');
		const prodWrap = document.getElementById('productFilterWrap');
		const startVal = document.getElementById('startDate')?.value || '';
		const endVal   = document.getElementById('endDate')?.value || '';

		if (!formEl || !outEl) return;

		if (prodWrap && typeEl) {
			prodWrap.style.display = (typeEl.value === 'stocks') ? '' : 'none';
		}

		if (metaEl) {
			metaEl.innerHTML = 'Solar Grid CRM Report &mdash; <strong>' + fmtDateLabel(startVal) + '</strong> to <strong>' + fmtDateLabel(endVal) + '</strong>';
		}

		outEl.innerHTML = '<p class="text-muted text-center" style="padding:20px 0;"><i class="fa fa-spinner fa-spin"></i> Loading report...</p>';

		const params = new URLSearchParams(new FormData(formEl));

		fetch(formEl.getAttribute('action') || 'php_action/generateReport.php', {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: params.toString()
		})
		.then(async (res) => {
			const text = await res.text();
			try {
				return { ok: res.ok, status: res.status, json: JSON.parse(text) };
			} catch (err) {
				throw new Error('Invalid JSON response from server: ' + text.slice(0, 200));
			}
		})
		.then(({ ok, status, json }) => {
			if (!ok || !json || (json.success === false && json.status !== 'success')) {
				throw new Error(json?.message || ('HTTP ' + status + ' — Could not fetch report data.'));
			}

			if (json.kpis) {
				const k = json.kpis;
				if (document.getElementById('kpiStocks'))   document.getElementById('kpiStocks').textContent = Number(k.totalStocks || 0).toLocaleString();
				if (document.getElementById('kpiClients'))  document.getElementById('kpiClients').textContent = Number(k.totalClients || 0).toLocaleString();
				if (document.getElementById('kpiRevenue'))  document.getElementById('kpiRevenue').textContent = fmtPeso(k.totalRevenue);
				if (document.getElementById('kpiExpenses')) document.getElementById('kpiExpenses').textContent = fmtPeso(k.totalExpenses);
				if (document.getElementById('kpiPending'))  document.getElementById('kpiPending').textContent = Number(k.pendingInstall || 0).toLocaleString();
				if (document.getElementById('kpiNetSub'))   document.getElementById('kpiNetSub').textContent = 'Net Profit: ' + fmtPeso(k.netProfit);
				if (document.getElementById('kpiStocksSub')) {
					const oos = Number(k.outOfStockCount || 0);
					document.getElementById('kpiStocksSub').textContent = oos > 0 ? (oos + ' out-of-stock item(s)') : 'Active inventory units';
				}
			}

			outEl.innerHTML = json.html || '<div class="alert alert-warning">No report rows returned.</div>';
		})
		.catch((err) => {
			outEl.innerHTML = '<div class="alert alert-danger"><strong>Error loading report.</strong> ' + escapeText(err.message || 'Could not fetch report data. Please try again.') + '</div>';
		});
	}

	function downloadReportDoc(ext, mime) {
		const outEl = document.getElementById('reportOutputContainer');
		if (!outEl) return;
		const content = '<html><head><meta charset="utf-8"><style>table{border-collapse:collapse;width:100%;}th,td{border:1px solid #ccc;padding:6px;text-align:left;}</style></head><body>' + outEl.innerHTML + '</body></html>';
		const blob = new Blob([content], { type: mime + ';charset=utf-8' });
		const url = URL.createObjectURL(blob);
		const a = document.createElement('a');
		a.href = url;
		a.download = 'solar-grid-report.' + ext;
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
	}

	document.addEventListener('DOMContentLoaded', function () {
		['reportType', 'productId', 'groupBy', 'startDate', 'endDate'].forEach((id) => {
			const el = document.getElementById(id);
			if (el) el.addEventListener('change', fetchAndRenderReport);
		});

		document.querySelectorAll('.js-kpi-report').forEach((card) => {
			card.addEventListener('click', function () {
				const rep = this.getAttribute('data-report');
				document.querySelectorAll('.js-kpi-report').forEach((c) => c.classList.remove('active'));
				this.classList.add('active');
				const sel = document.getElementById('reportType');
				if (sel && rep) {
					sel.value = rep;
				}
				fetchAndRenderReport();
			});
		});

		document.querySelectorAll('.js-period-preset').forEach((btn) => {
			btn.addEventListener('click', function () {
				const period = this.getAttribute('data-period');
				const now = new Date();
				let start = new Date(now.getFullYear(), now.getMonth(), 1);
				let end   = new Date(now.getFullYear(), now.getMonth() + 1, 0);

				if (period === 'weekly') {
					const day = now.getDay();
					start = new Date(now.getFullYear(), now.getMonth(), now.getDate() - day);
					end   = new Date(start.getFullYear(), start.getMonth(), start.getDate() + 6);
				} else if (period === 'quarterly') {
					const qStart = Math.floor(now.getMonth() / 3) * 3;
					start = new Date(now.getFullYear(), qStart, 1);
					end   = new Date(now.getFullYear(), qStart + 3, 0);
				} else if (period === 'yearly') {
					start = new Date(now.getFullYear(), 0, 1);
					end   = new Date(now.getFullYear(), 11, 31);
				}

				const toIso = (d) => {
					const y = d.getFullYear();
					const m = String(d.getMonth() + 1).padStart(2, '0');
					const day = String(d.getDate()).padStart(2, '0');
					return y + '-' + m + '-' + day;
				};

				document.querySelectorAll('.js-period-preset').forEach((b) => b.classList.remove('active'));
				this.classList.add('active');
				const sInput = document.getElementById('startDate');
				const eInput = document.getElementById('endDate');
				if (sInput) sInput.value = toIso(start);
				if (eInput) eInput.value = toIso(end);
				fetchAndRenderReport();
			});
		});

		document.getElementById('exportWordBtn')?.addEventListener('click', () => downloadReportDoc('doc', 'application/msword'));
		document.getElementById('exportExcelBtn')?.addEventListener('click', () => downloadReportDoc('xls', 'application/vnd.ms-excel'));
		document.getElementById('exportPdfBtn')?.addEventListener('click', () => window.print());
		document.getElementById('printReportBtn')?.addEventListener('click', () => window.print());

		fetchAndRenderReport();
	});
})();
</script>

<?php require_once 'includes/footer.php'; ?>