<?php
require_once 'php_action/core.php';      // login check + session
require_once 'includes/branding.php';

// ---- Save admin branding (title, logo, sidebar colour). Admin (user_id 1) only. ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'branding') {
	$note = '';
	if ((int) $_SESSION['userId'] !== 1) {
		$note = 'Only the admin can change the branding.';
	} elseif (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
		$note = 'Invalid session token. Reload the page and try again.';
	} else {
		$old = admin_brand();
		$rawColor = trim((string) ($_POST['admin_sidebar'] ?? ''));
		if ($rawColor !== '' && !admin_brand_valid_color($rawColor)) {
			$_SESSION['brand_flash'] = 'Sidebar color must be a valid hex color such as #1e293b.';
			header('Location: setting.php#branding'); exit;
		}
		if (mb_strlen(trim((string) ($_POST['admin_title'] ?? ''))) > 40) {
			$_SESSION['brand_flash'] = 'The admin title must be 40 characters or fewer.';
			header('Location: setting.php#branding'); exit;
		}
		$title = trim(preg_replace('/\s+/', ' ', (string) ($_POST['admin_title'] ?? '')));
		$title = preg_match('/^.{0,40}/us', $title, $m) ? $m[0] : '';
		$color = trim((string) ($_POST['admin_sidebar'] ?? ''));
		$vals = [
			'admin_title'      => $title !== '' ? $title : admin_brand_defaults()['admin_title'],
			'admin_sidebar'    => admin_brand_valid_color($color) ? strtolower($color) : '',
			'admin_logo_size'  => (string) min(56, max(24, (int) ($_POST['admin_logo_size'] ?? 36))),
			'admin_show_title' => isset($_POST['admin_show_title']) ? '1' : '',
			'admin_logo'       => $old['admin_logo'],
		];
		$skipped = false;
		if (isset($_POST['remove_logo'])) {
			$vals['admin_logo'] = '';
		}
		if (isset($_FILES['admin_logo']) && ($_FILES['admin_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
			require_once 'includes/site.php';           // save_image() resizes and re-encodes the upload
			$path = save_image($_FILES['admin_logo'], 500);
			if ($path !== '') { $vals['admin_logo'] = $path; } else { $skipped = true; }
		}
		admin_brand_save($vals);
		if ($old['admin_logo'] !== '' && $old['admin_logo'] !== $vals['admin_logo']) {
			if (function_exists('drop_file')) { drop_file($old['admin_logo']); }
			else { @unlink(__DIR__ . '/' . $old['admin_logo']); }
		}
		addSystemLog($connect, 'Branding Update', 'Admin title, logo or sidebar colour changed');
		$note = 'Branding saved.' . ($skipped ? ' The logo was not saved: ' . (upload_problem() ?: 'use a JPG, PNG or WEBP image under 8 MB') . '.' : '');
	}
	$_SESSION['brand_flash'] = $note;
	header('Location: setting.php#branding');
	exit;
}
?>
<?php require_once 'includes/header.php'; ?>

<?php 
$user_id = $_SESSION['userId'];
$sql = "SELECT * FROM users WHERE user_id = {$user_id}";
$query = $connect->query($sql);
$result = $query->fetch_assoc();

$connect->close();
?>

<div class="row">
	<div class="col-md-12">
		<ol class="breadcrumb">
		  <li><a href="dashboard.php">Home</a></li>		  
		  <li class="active">Setting</li>
		</ol>

		<div class="panel panel-default">
			<div class="panel-heading">
				<div class="page-heading"> <i class="glyphicon glyphicon-wrench"></i> Setting</div>
			</div> <!-- /panel-heading -->

			<div class="panel-body">

				


				<?php $bf = admin_brand(); $isAdmin = ((int) $_SESSION['userId'] === 1); ?>
				<?php if (!empty($_SESSION['brand_flash'])) { echo '<div class="alert alert-info">' . brand_e($_SESSION['brand_flash']) . '</div>'; unset($_SESSION['brand_flash']); } ?>

				<?php if ($isAdmin) { ?>
				<div id="branding" class="brand-setting">
					<form method="post" action="setting.php" enctype="multipart/form-data" id="brandingForm" class="form-horizontal">
						<input type="hidden" name="do" value="branding">
						<input type="hidden" name="csrf" value="<?php echo brand_e($_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(16))); ?>">
						<fieldset>
							<legend>Admin Branding</legend>
							<div class="brand-grid">
								<div>
									<div class="form-group">
										<label for="admin_title" class="col-sm-3 control-label">Admin title</label>
										<div class="col-sm-9">
											<input type="text" class="form-control" id="admin_title" name="admin_title" maxlength="40" value="<?php echo brand_e($bf['admin_title']); ?>" placeholder="SOLAR GRID CRM">
											<p class="help-block">Shown at the top of the sidebar, on the sign-in page and in the browser tab.</p>
										</div>
									</div>

									<div class="form-group">
										<label class="col-sm-3 control-label">Sidebar color</label>
										<div class="col-sm-9">
											<div class="brand-swatches" id="brandSwatches"></div>
											<div class="brand-color-row">
												<input type="color" id="brandSidebarPick" class="theme-custom" value="<?php echo $bf['admin_sidebar'] !== '' ? brand_e($bf['admin_sidebar']) : '#0f172a'; ?>" title="Pick any color">
												<input type="text" class="form-control" id="brandSidebarHex" name="admin_sidebar" maxlength="7" style="max-width:130px" value="<?php echo brand_e($bf['admin_sidebar']); ?>" placeholder="Default">
												<button type="button" class="btn btn-default btn-sm" id="brandSidebarReset">Reset to white</button>
											</div>
											<p class="help-block">Text and icons switch to light or dark automatically so the menu stays readable.</p>
										</div>
									</div>

									<div class="form-group">
										<label for="admin_logo" class="col-sm-3 control-label">Logo</label>
										<div class="col-sm-9">
											<?php if ($bf['admin_logo'] !== '') { ?>
												<div class="brand-logo-now">
													<img src="<?php echo brand_e($bf['admin_logo']); ?>" alt="Current logo">
													<label style="margin:0; font-weight:500;"><input type="checkbox" name="remove_logo"> Remove logo (use the sun icon)</label>
												</div>
											<?php } ?>
											<input type="file" class="form-control" id="admin_logo" name="admin_logo" accept="image/png,image/jpeg,image/webp">
											<p class="help-block">JPG, PNG or WEBP, up to 8 MB. A transparent PNG looks best.</p>
										</div>
									</div>

									<div class="form-group">
										<label for="admin_logo_size" class="col-sm-3 control-label">Logo size</label>
										<div class="col-sm-9">
											<div class="brand-range">
												<input type="range" id="admin_logo_size" name="admin_logo_size" min="24" max="56" step="2" value="<?php echo (int) $bf['admin_logo_size']; ?>">
												<output id="brandSizeOut"><?php echo (int) $bf['admin_logo_size']; ?> px</output>
											</div>
											<div class="checkbox"><label><input type="checkbox" name="admin_show_title" <?php echo $bf['admin_show_title'] === '1' ? 'checked' : ''; ?>> Show the title next to the logo</label></div>
										</div>
									</div>

									<div class="form-group">
										<div class="col-sm-offset-3 col-sm-9">
											<button type="submit" class="btn btn-success"><i class="glyphicon glyphicon-ok-sign"></i> Save Branding</button>
										</div>
									</div>
								</div>

								<div>
									<label style="font-weight:600; margin-bottom:8px; display:block;">Preview</label>
									<div class="brand-preview" id="brandPreview">
										<div class="bp-top">
											<span class="bp-badge" id="bpBadge"></span>
											<img class="bp-logo" id="bpLogo" alt="" src="<?php echo $bf['admin_logo'] !== '' ? brand_e($bf['admin_logo']) : ''; ?>">
											<span class="bp-title" id="bpTitle"></span>
										</div>
										<div class="bp-item on">Dashboard</div>
										<div class="bp-item">Orders</div>
										<div class="bp-item">Clients</div>
									</div>
								</div>
							</div>
						</fieldset>
					</form>
				</div>
				<?php } ?>

				<div id="theme" class="theme-setting">
					<fieldset>
						<legend>Admin Color</legend>
						<div class="form-horizontal">
							<div class="form-group">
								<label for="adminThemeSelect" class="col-sm-2 control-label">Color theme</label>
								<div class="col-sm-10">
									<div class="theme-row">
										<span class="theme-swatch" id="adminThemeSwatch"></span>
										<select class="form-control" id="adminThemeSelect"></select>
										<input type="color" id="adminThemeCustom" class="theme-custom" value="#1453b8" title="Pick a custom color" style="display:none">
									</div>
									<p class="help-block">Changes the color of the admin side. It applies right away and is remembered on this browser.</p>
								</div>
							</div>
						</div>
					</fieldset>
				</div>

				<form action="php_action/changeUsername.php" method="post" class="form-horizontal" id="changeUsernameForm">
					<fieldset>
						<legend>Change Username</legend>

						<div class="changeUsenrameMessages"></div>			

						<div class="form-group">
					    <label for="username" class="col-sm-2 control-label">Username</label>
					    <div class="col-sm-10">
					      <input type="text" class="form-control" id="username" name="username" placeholder="Usename" value="<?php echo $result['username']; ?>"/>
					    </div>
					  </div>

					  <div class="form-group">
					    <div class="col-sm-offset-2 col-sm-10">
					    	<input type="hidden" name="user_id" id="user_id" value="<?php echo $result['user_id'] ?>" /> 
					      <button type="submit" class="btn btn-success" data-loading-text="Loading..." id="changeUsernameBtn"> <i class="glyphicon glyphicon-ok-sign"></i> Save Changes </button>
					    </div>
					  </div>
					</fieldset>
				</form>

				<form action="php_action/changePassword.php" method="post" class="form-horizontal" id="changePasswordForm">
					<fieldset>
						<legend>Change Password</legend>

						<div class="changePasswordMessages"></div>

						<div class="form-group">
					    <label for="password" class="col-sm-2 control-label">Current Password</label>
					    <div class="col-sm-10">
					      <input type="password" class="form-control" id="password" name="password" placeholder="Current Password">
					    </div>
					  </div>

					  <div class="form-group">
					    <label for="npassword" class="col-sm-2 control-label">New password</label>
					    <div class="col-sm-10">
					      <input type="password" class="form-control" id="npassword" name="npassword" placeholder="New Password">
					    </div>
					  </div>

					  <div class="form-group">
					    <label for="cpassword" class="col-sm-2 control-label">Confirm Password</label>
					    <div class="col-sm-10">
					      <input type="password" class="form-control" id="cpassword" name="cpassword" placeholder="Confirm Password">
					    </div>
					  </div>

					  <div class="form-group">
					    <div class="col-sm-offset-2 col-sm-10">
					    	<input type="hidden" name="user_id" id="user_id" value="<?php echo $result['user_id'] ?>" /> 
					      <button type="submit" class="btn btn-primary"> <i class="glyphicon glyphicon-ok-sign"></i> Save Changes </button>
					      
					    </div>
					  </div>


					</fieldset>
				</form>

			</div> <!-- /panel-body -->		

		</div> <!-- /panel -->		
	</div> <!-- /col-md-12 -->	
</div> <!-- /row-->


<script src="custom/js/setting.js"></script>
<script>
(function () {
	var sel = document.getElementById('adminThemeSelect'),
	    pick = document.getElementById('adminThemeCustom'),
	    sw = document.getElementById('adminThemeSwatch'),
	    T = window.SolarTheme;
	if (!sel || !T) return;
	Object.keys(T.themes).forEach(function (k) {
		var o = document.createElement('option'); o.value = k; o.textContent = T.themes[k].name; sel.appendChild(o);
	});
	var c = document.createElement('option'); c.value = 'custom'; c.textContent = 'Custom color\u2026'; sel.appendChild(c);
	function sync(r) { sel.value = r.key; sw.style.background = r.color; pick.value = r.color; pick.style.display = r.key === 'custom' ? '' : 'none'; }
	sync(T.current());
	sel.addEventListener('change', function () {
		sync(T.apply(sel.value, sel.value === 'custom' ? pick.value : null));
	});
	pick.addEventListener('input', function () { sync(T.apply('custom', pick.value)); });
	if (location.hash === '#theme') document.getElementById('theme').scrollIntoView();
})();
</script>

<script>
(function () {
	var form = document.getElementById('brandingForm');
	if (!form) return;
	var PRESETS = [
		['#0f172a', 'Midnight'], ['#1e293b', 'Slate'], ['#1453b8', 'Ocean'], ['#4338ca', 'Indigo'],
		['#5b21b6', 'Violet'], ['#9f1239', 'Rose'], ['#9a3412', 'Solar'], ['#065f46', 'Emerald'], ['#0f766e', 'Teal'], ['#18181b', 'Charcoal']
	];
	var hexIn = document.getElementById('brandSidebarHex'), pick = document.getElementById('brandSidebarPick'),
	    box = document.getElementById('brandSwatches'), prev = document.getElementById('brandPreview'),
	    title = document.getElementById('admin_title'), pTitle = document.getElementById('bpTitle'),
	    size = document.getElementById('admin_logo_size'), sizeOut = document.getElementById('brandSizeOut'),
	    file = document.getElementById('admin_logo'), pLogo = document.getElementById('bpLogo'), pBadge = document.getElementById('bpBadge'),
	    showTitle = form.querySelector('[name=admin_show_title]'), removeLogo = form.querySelector('[name=remove_logo]');

	function valid(c) { return /^#[0-9a-f]{6}$/i.test(c); }
	function isDark(h) {
		var v = [1, 3, 5].map(function (i) { var c = parseInt(h.substr(i, 2), 16) / 255; return c <= .03928 ? c / 12.92 : Math.pow((c + .055) / 1.055, 2.4); });
		return (.2126 * v[0] + .7152 * v[1] + .0722 * v[2]) < .4;
	}
	function paintSwatches() {
		Array.prototype.forEach.call(box.children, function (b) { b.classList.toggle('on', (b.getAttribute('data-c') || '') === hexIn.value.toLowerCase()); });
	}
	function paintPreview() {
		var c = valid(hexIn.value) ? hexIn.value : '', s = prev.style;
		['--bp-brand', '--bp-text', '--bp-active-bg', '--bp-active-text', '--bp-divider'].forEach(function (k) { s.removeProperty(k); });
		s.background = c || '#fff';
		if (c) {
			if (isDark(c)) { s.setProperty('--bp-brand', '#fff'); s.setProperty('--bp-text', '#e2e8f0'); s.setProperty('--bp-active-bg', 'rgba(255,255,255,.18)'); s.setProperty('--bp-active-text', '#fff'); s.setProperty('--bp-divider', 'rgba(255,255,255,.14)'); }
			else { s.setProperty('--bp-brand', '#0f172a'); s.setProperty('--bp-text', '#1e293b'); s.setProperty('--bp-active-bg', 'rgba(255,255,255,.65)'); s.setProperty('--bp-divider', 'rgba(15,23,42,.1)'); }
		}
		pTitle.textContent = title.value.trim() || 'SOLAR GRID CRM';
		var hasLogo = !!pLogo.getAttribute('src') && !(removeLogo && removeLogo.checked);
		pLogo.style.display = hasLogo ? 'block' : 'none';
		pLogo.style.height = size.value + 'px';
		pBadge.style.display = hasLogo ? 'none' : '';
		pTitle.style.display = (!hasLogo || (showTitle && showTitle.checked)) ? '' : 'none';
		sizeOut.textContent = size.value + ' px';
		paintSwatches();
	}
	function setColor(c) { hexIn.value = c; if (valid(c)) pick.value = c; paintPreview(); }

	var def = document.createElement('button');
	def.type = 'button'; def.className = 'brand-swatch brand-swatch-default'; def.title = 'Default (white)'; def.setAttribute('data-c', '');
	def.addEventListener('click', function () { setColor(''); });
	box.appendChild(def);
	PRESETS.forEach(function (p) {
		var b = document.createElement('button');
		b.type = 'button'; b.className = 'brand-swatch'; b.style.background = p[0]; b.title = p[1]; b.setAttribute('data-c', p[0]);
		b.addEventListener('click', function () { setColor(p[0]); });
		box.appendChild(b);
	});

	pick.addEventListener('input', function () { setColor(pick.value); });
	hexIn.addEventListener('input', function () { if (valid(hexIn.value) || hexIn.value === '') { if (valid(hexIn.value)) pick.value = hexIn.value; paintPreview(); } });
	document.getElementById('brandSidebarReset').addEventListener('click', function () { setColor(''); });
	[title, size, showTitle, removeLogo].forEach(function (el) { if (el) { el.addEventListener('input', paintPreview); el.addEventListener('change', paintPreview); } });
	file.addEventListener('change', function () {
		if (file.files && file.files[0]) { var r = new FileReader(); r.onload = function (e) { pLogo.src = e.target.result; paintPreview(); }; r.readAsDataURL(file.files[0]); }
	});
	form.addEventListener('submit', function (e) {
		if (hexIn.value !== '' && !valid(hexIn.value)) { e.preventDefault(); alert('Sidebar color must look like #0f172a'); hexIn.focus(); }
	});
	paintPreview();
	if (location.hash === '#branding') document.getElementById('branding').scrollIntoView();
})();
</script>
<?php require_once 'includes/footer.php'; ?>