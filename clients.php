<?php
require_once 'php_action/core.php';   // session, login check, $connect (mysqli), addSystemLog()

// Create the table on first use so no extra import is needed
$connect->query("CREATE TABLE IF NOT EXISTS clients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  contact VARCHAR(100) NULL,
  address VARCHAR(255) NULL,
  lat DECIMAL(10,6) NULL,
  lng DECIMAL(10,6) NULL,
  status ENUM('inquiry','quoted','client') NOT NULL DEFAULT 'inquiry',
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$connect->set_charset('utf8mb4');

if (empty($_SESSION['csrf'])) {
	$_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$statusLabels = ['inquiry' => 'New Inquiry', 'quoted' => 'Quoted', 'client' => 'Client'];
$statusClass  = ['inquiry' => 'label-warning', 'quoted' => 'label-info', 'client' => 'label-success'];

// Website inquiry pipeline (site_assessments) and the client status each step maps to
$leadStatuses = ['New Lead' => 'inquiry', 'Contacted' => 'inquiry', 'Survey Scheduled' => 'inquiry', 'Survey Completed' => 'inquiry',
	'Quoted' => 'quoted', 'Closed Won' => 'client', 'Closed Lost' => 'inquiry'];

/** The inquiry id linked to a client, or 0 */
function linkedInquiry(mysqli $db, int $clientId): int {
	$row = $db->query('SELECT assessment_id FROM clients WHERE id = ' . $clientId)->fetch_assoc();
	return (int) ($row['assessment_id'] ?? 0);
}

// ---------- Save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
		die('Invalid session token. Reload the page and try again.');
	}

	if (isset($_POST['lead_status'])) {
		$id = (int) ($_POST['id'] ?? 0);
		$lead = $_POST['lead_status'];
		$aid = linkedInquiry($connect, $id);
		if ($aid && array_key_exists($lead, $leadStatuses)) {
			$stmt = $connect->prepare('UPDATE site_assessments SET assessment_status=? WHERE assessment_id=?');
			$stmt->bind_param('si', $lead, $aid);
			$stmt->execute();
			if ($new = $leadStatuses[$lead]) {
				$stmt = $connect->prepare('UPDATE clients SET status=? WHERE id=?');
				$stmt->bind_param('si', $new, $id);
				$stmt->execute();
			}
			addSystemLog($connect, 'Inquiry Status', "Client #{$id}: {$lead}");
		}
	} elseif (isset($_POST['client_status'])) {
		$id = (int) ($_POST['id'] ?? 0);
		$new = $_POST['client_status'];
		if (array_key_exists($new, $statusLabels)) {
			$stmt = $connect->prepare('UPDATE clients SET status=? WHERE id=?');
			$stmt->bind_param('si', $new, $id);
			$stmt->execute();
			addSystemLog($connect, 'Client Status', "Client #{$id}: {$statusLabels[$new]}");
		}
	} elseif (isset($_POST['delete'])) {
		$id = (int) $_POST['delete'];
		$aid = linkedInquiry($connect, $id);
		if ($aid) {
			$connect->query('DELETE FROM site_assessments WHERE assessment_id = ' . $aid);
		}
		$stmt = $connect->prepare('DELETE FROM clients WHERE id = ?');
		if ($stmt) {
			$stmt->bind_param('i', $id);
			$stmt->execute();
			$stmt->close();
			addSystemLog($connect, 'Delete Client', "Deleted client #{$id}");
		}
	} else {
		$id      = (int) ($_POST['id'] ?? 0);
		$name    = trim($_POST['name'] ?? '');
		$contact = trim($_POST['contact'] ?? '') ?: null;
		$address = trim($_POST['address'] ?? '') ?: null;
		$lat     = ($_POST['lat'] ?? '') !== '' ? (float) $_POST['lat'] : null;
		$lng     = ($_POST['lng'] ?? '') !== '' ? (float) $_POST['lng'] : null;
		$status  = array_key_exists($_POST['status'] ?? '', $statusLabels) ? $_POST['status'] : 'inquiry';
		$notes   = trim($_POST['notes'] ?? '') ?: null;

		$err = '';
		if ($name === '') $err = 'Client name is required.';
		elseif (mb_strlen($name) > 100 || preg_match('/[<>]/', $name)) $err = 'Client name must be 100 characters or fewer and cannot contain < or >.';
		elseif ($contact !== null && (!preg_match('/^[0-9+\-() .]{7,20}$/', $contact) || strlen(preg_replace('/\D/', '', $contact)) < 7)) $err = 'Enter a valid contact number (digits, spaces, + - ( ) only).';
		elseif ($address !== null && mb_strlen($address) > 255) $err = 'Address must be 255 characters or fewer.';
		elseif ($notes !== null && mb_strlen($notes) > 2000) $err = 'Notes must be 2000 characters or fewer.';
		elseif (($lat === null) !== ($lng === null)) $err = 'Enter both latitude and longitude, or leave both empty.';
		elseif ($lat !== null && ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) $err = 'Latitude must be between -90 and 90, and longitude between -180 and 180.';
		elseif (!isset($_POST['status']) || !array_key_exists($_POST['status'], $statusLabels)) $err = 'Choose a valid status.';
		if ($err !== '') {
			$_SESSION['form_error'] = $err;
		} elseif ($name !== '') {
			if ($id > 0) {
				$stmt = $connect->prepare('UPDATE clients SET name=?, contact=?, address=?, lat=?, lng=?, status=?, notes=? WHERE id=?');
				if ($stmt) {
					$stmt->bind_param('sssddssi', $name, $contact, $address, $lat, $lng, $status, $notes, $id);
					$stmt->execute();
					$stmt->close();
					// Keep the website inquiry in step with a Quoted / Client status
					$lead = ['quoted' => 'Quoted', 'client' => 'Closed Won'][$status] ?? null;
					if ($lead && ($aid = linkedInquiry($connect, $id))) {
						$connect->query("UPDATE site_assessments SET assessment_status='{$lead}' WHERE assessment_id={$aid}");
					}
					// Moving back to New Inquiry also moves a Quoted / Won inquiry back
					if ($status === 'inquiry' && ($aid = linkedInquiry($connect, $id))) {
						$connect->query("UPDATE site_assessments SET assessment_status='Contacted' WHERE assessment_id={$aid} AND assessment_status IN ('Quoted','Closed Won')");
					}
					addSystemLog($connect, 'Edit Client', "Updated client: {$name}");
				}
			} else {
				$stmt = $connect->prepare('INSERT INTO clients (name, contact, address, lat, lng, status, notes) VALUES (?,?,?,?,?,?,?)');
				if ($stmt) {
					$stmt->bind_param('sssddss', $name, $contact, $address, $lat, $lng, $status, $notes);
					$stmt->execute();
					$stmt->close();
					addSystemLog($connect, 'Add Client', "Added client: {$name}");
				}
			}
		}
	}
	header('Location: clients.php');
	exit;
}

$clients = $connect->query('SELECT c.id, c.name, c.contact, c.address, c.lat, c.lng, c.status, c.notes, c.created_at,
		a.reference_no, a.monthly_bill_amount, a.property_type, a.notes AS message, a.assessment_status, p.package_name,
		(SELECT path FROM site_photos WHERE package_id = p.package_id ORDER BY id DESC LIMIT 1) AS package_photo
	FROM clients c
	LEFT JOIN site_assessments a ON a.assessment_id = c.assessment_id
	LEFT JOIN solar_packages p ON p.package_id = a.package_id
	ORDER BY c.id DESC');

// Which clients already have an order? Orders store the client's name + contact (no client id),
// so a client counts as "has an order" when an active order matches its name (and contact, when both have one).
$orderedClients = [];
if ($ordRes = $connect->query('SELECT client_name, client_contact FROM orders WHERE order_status = 1')) {
	while ($o = $ordRes->fetch_assoc()) {
		$orderedClients[strtolower(trim((string) $o['client_name']))][] = preg_replace('/\D+/', '', (string) $o['client_contact']);
	}
}
function clientHasOrder(array $ordered, array $c): bool {
	$key = strtolower(trim((string) $c['name']));
	if ($key === '' || !isset($ordered[$key])) return false;
	$mine = preg_replace('/\D+/', '', (string) ($c['contact'] ?? ''));
	foreach ($ordered[$key] as $theirs) {
		if ($mine === '' || $theirs === '' || $mine === $theirs) return true;
	}
	return false;
}

require_once 'includes/header.php';
if (!empty($_SESSION['form_error'])) { echo '<div class="alert alert-danger" role="alert" style="margin:15px">' . htmlspecialchars($_SESSION['form_error']) . '</div>'; unset($_SESSION['form_error']); }
?>

<style>
	.status-select.form-control { width: auto; min-width: 150px; display: block; text-overflow: ellipsis; font-size: 13.5px; font-weight: 700; text-align: left; line-height: 1.4; white-space: normal; }
	.status-select.label-warning { background-color: #fef3c7; color: #92400e; border-color: #fde68a; }
	.status-select.label-info { background-color: #cffafe; color: #155e75; border-color: #a5f3fc; }
	.status-select.label-success { background-color: #dcfce7; color: #166534; border-color: #bbf7d0; }
	.client-options { min-width: 320px; }
	.client-status-form { margin: 0; }
	/* two lines: [status select][Manage Order] / [Edit][Delete] -- standard button size */
	.client-actions { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
	.client-row { display: flex; align-items: center; gap: 8px; }
	.client-row form { display: contents !important; margin: 0; }
	/* select + Manage Order + Edit + Delete: all the same size as Manage Order */
	.client-actions .status-select,
	.client-actions .btn { width: 148px; min-width: 148px; height: 38px; min-height: 38px; white-space: nowrap; justify-content: center; }
	.client-actions .status-select { padding: 0 30px 0 14px; }
	.client-actions .btn { padding: 0 10px; }
	.client-order-off { display: inline-block; cursor: not-allowed; }
	.client-order-off .btn { pointer-events: none; opacity: .5; }
	.status-select option { background: #fff; color: #222; }
</style>

<div class="row">
	<div class="col-md-12">

		<ol class="breadcrumb">
		  <li><a href="dashboard.php">Home</a></li>
		  <li class="active">Clients</li>
		</ol>

		<div class="panel panel-default">
			<div class="panel-heading">
				<div class="page-heading"> <i class="glyphicon glyphicon-user"></i> Clients &amp; Inquiries</div>
			</div>
			<div class="panel-body">

				<div class="div-action pull pull-lift" style="padding-bottom:20px;">
					<button class="btn btn-default button1" id="addClientBtn" data-toggle="modal" data-target="#clientModal"> <i class="glyphicon glyphicon-plus-sign"></i> Add Client </button>
					<button type="button" class="btn btn-default" id="webOnlyBtn" aria-pressed="false">Website inquiries only</button>
				</div>

				<div class="table-responsive">
					<table class="table table-striped table-bordered" id="manageClientTable" style="width:100%;">
						<thead>
							<tr>
								<th>Name</th>
								<th>Contact</th>
								<th>Address</th>
								<th>Website inquiry</th>
								<th>Created</th>
								<th style="width:28%;">Options</th>
							</tr>
						</thead>
						<tbody>
						<?php if ($clients): ?>
							<?php while ($c = $clients->fetch_assoc()):
								$stKey = isset($statusLabels[$c['status']]) ? $c['status'] : 'inquiry';
							?>
								<tr>
									<td><?= htmlspecialchars($c['name']) ?></td>
									<td><?= htmlspecialchars($c['contact'] ?? '') ?></td>
									<td><?= htmlspecialchars($c['address'] ?? '') ?></td>
									<td>
									<?php if ($c['reference_no']): ?>
										<strong><?= htmlspecialchars($c['reference_no']) ?></strong><br>
										<?php if (!empty($c['package_photo'])): ?><a href="<?= htmlspecialchars($c['package_photo']) ?>" target="_blank" rel="noopener"><img src="<?= htmlspecialchars($c['package_photo']) ?>" alt="<?= htmlspecialchars($c['package_name']) ?>" loading="lazy" style="display:block;width:120px;height:80px;object-fit:cover;border-radius:8px;margin:6px 0"></a><?php endif; ?>
										<?= htmlspecialchars($c['package_name'] ?? 'Package not chosen') ?><br>
										Bill: ₱<?= number_format((float) $c['monthly_bill_amount']) ?> (<?= htmlspecialchars($c['property_type']) ?>)
										<?php if ($c['message']): ?><br><em><?= htmlspecialchars($c['message']) ?></em><?php endif; ?>
									<?php else: ?>-<?php endif; ?>
									</td>
									<?php
										// Website inquiries use the pipeline steps; other clients use the three client statuses
										$web = (bool) $c['reference_no'];
										$options = $web ? array_combine(array_keys($leadStatuses), array_keys($leadStatuses)) : $statusLabels;
										if ($web) {
											$options['Closed Won'] = 'Client (Closed Won)';
											$current = $c['assessment_status'];
											if ($stKey === 'client') $current = 'Closed Won';
											elseif ($stKey === 'quoted') $current = 'Quoted';
										} else {
											$current = $stKey;
										}
										$shown = $options[$current] ?? '';
									?>
									<td><?= htmlspecialchars(substr((string)($c['created_at'] ?? ''), 0, 10)) ?></td>
									<td class="client-options" data-search="<?= htmlspecialchars($shown) ?>" data-order="<?= htmlspecialchars($shown) ?>">
										<?php $hasOrder = clientHasOrder($orderedClients, $c); ?>
										<div class="client-actions">
										<div class="client-row">
										<form method="post" action="clients.php" class="client-status-form">
											<input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
											<input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
											<select name="<?= $web ? 'lead_status' : 'client_status' ?>" class="form-control status-select <?= $statusClass[$stKey] ?>" aria-label="Status for <?= htmlspecialchars($c['name']) ?>" onchange="this.form.submit()">
												<?php foreach ($options as $value => $label): ?>
													<option value="<?= htmlspecialchars($value) ?>"<?= $value === $current ? ' selected' : '' ?>><?= htmlspecialchars($label) ?></option>
												<?php endforeach; ?>
											</select>
										</form>
										<?php if ($hasOrder): ?>
											<span class="client-order-off" title="This client already has an order">
												<a class="btn btn-primary disabled" tabindex="-1" aria-disabled="true"><i class="glyphicon glyphicon-shopping-cart"></i> Manage Order</a>
											</span>
										<?php else: ?>
											<a href="orders.php?o=add&amp;client_id=<?= (int)$c['id'] ?>" class="btn btn-primary" title="Create / Manage Order for this Client">
												<i class="glyphicon glyphicon-shopping-cart"></i> Manage Order
											</a>
										<?php endif; ?>
										</div>
										<div class="client-row">
										<button type="button" class="btn btn-default js-edit-client"
											data-client="<?= htmlspecialchars(json_encode($c), ENT_QUOTES, 'UTF-8') ?>">
											<i class="glyphicon glyphicon-edit"></i> Edit
										</button>
										<form method="post" action="clients.php" onsubmit="return confirm('Delete this client and any linked website inquiry?')">
											<input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
											<button type="submit" name="delete" value="<?= (int) $c['id'] ?>" class="btn btn-danger" title="Delete Client">
												<i class="glyphicon glyphicon-trash"></i> Delete
											</button>
										</form>
										</div>
										</div>
									</td>
								</tr>
							<?php endwhile; ?>
						<?php endif; ?>
						</tbody>
					</table>
				</div>

			</div> <!-- /panel-body -->
		</div> <!-- /panel -->
	</div>
</div>

<!-- add / edit client -->
<div class="modal fade" id="clientModal" tabindex="-1" role="dialog">
  <div class="modal-dialog">
    <div class="modal-content">
      <form class="form-horizontal" method="post" action="clients.php">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <input type="hidden" name="id" id="clientId">

        <div class="modal-header">
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
          <h4 class="modal-title" id="clientModalTitle"><i class="fa fa-plus"></i> Add Client</h4>
        </div>

        <div class="modal-body">
          <div class="form-group">
            <label for="clientName" class="col-sm-3 control-label">Name</label>
            <div class="col-sm-9"><input type="text" class="form-control" id="clientName" name="name" required autocomplete="off"></div>
          </div>
          <div class="form-group">
            <label for="clientContact" class="col-sm-3 control-label">Contact</label>
            <div class="col-sm-9"><input type="text" class="form-control" id="clientContact" name="contact" autocomplete="off"></div>
          </div>
          <div class="form-group">
            <label for="clientAddress" class="col-sm-3 control-label">Address</label>
            <div class="col-sm-9"><input type="text" class="form-control" id="clientAddress" name="address" autocomplete="off"></div>
          </div>
          <div class="form-group">
            <label for="clientLat" class="col-sm-3 control-label">Latitude</label>
            <div class="col-sm-9"><input type="number" step="any" class="form-control" id="clientLat" name="lat"></div>
          </div>
          <div class="form-group">
            <label for="clientLng" class="col-sm-3 control-label">Longitude</label>
            <div class="col-sm-9"><input type="number" step="any" class="form-control" id="clientLng" name="lng"></div>
          </div>
          <div class="form-group">
            <label for="clientStatus" class="col-sm-3 control-label">Status</label>
            <div class="col-sm-9">
              <select class="form-control" id="clientStatus" name="status">
                <?php foreach ($statusLabels as $value => $label): ?>
                  <option value="<?= $value ?>"><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-group">
            <label for="clientNotes" class="col-sm-3 control-label">Notes</label>
            <div class="col-sm-9"><textarea class="form-control" id="clientNotes" name="notes" rows="3"></textarea></div>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-default" data-dismiss="modal"> <i class="glyphicon glyphicon-remove-sign"></i> Close</button>
          <button type="submit" class="btn btn-success"> <i class="glyphicon glyphicon-ok-sign"></i> Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>

<script>
$(document).ready(function () {
	$('#manageClientTable').DataTable({
		order: [],
		columnDefs: [{ orderable: false, targets: 5 }]
	});

	$('#webOnlyBtn').on('click', function () {
		var on = !$(this).hasClass('active');
		$(this).toggleClass('active', on).attr('aria-pressed', on);
		$('#manageClientTable').DataTable().column(3).search(on ? 'FSA-' : '').draw();
	});

	function fill(c) {
		$('#clientId').val(c.id || '');
		$('#clientName').val(c.name || '');
		$('#clientContact').val(c.contact || '');
		$('#clientAddress').val(c.address || '');
		$('#clientLat').val(c.lat || '');
		$('#clientLng').val(c.lng || '');
		$('#clientStatus').val(c.status || 'inquiry');
		$('#clientNotes').val(c.notes || '');
		$('#clientModalTitle').html(c.id ? '<i class="fa fa-edit"></i> Edit Client' : '<i class="fa fa-plus"></i> Add Client');
	}

	$('#addClientBtn').on('click', function () { fill({}); });

	$(document).on('click', '.js-edit-client', function () {
		fill($(this).data('client'));
		$('#clientModal').modal('show');
	});
});
</script>
