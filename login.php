<?php 
require_once 'php_action/db_connect.php';
require_once 'includes/branding.php';
$adminBrand = admin_brand();

session_start();

if(isset($_SESSION['userId'])) {
	header('location: dashboard.php');	
}

$errors = array();

if($_POST) {		

	$username = $_POST['username'];
	$password = $_POST['password'];

	if(empty($username) || empty($password)) {
		if($username == "") {
			$errors[] = "Username is required";
		} 

		if($password == "") {
			$errors[] = "Password is required";
		}
	} else {
		// Prepared statement: blocks SQL injection on the login form
		$stmt = $connect->prepare('SELECT user_id, password FROM users WHERE username = ?');
		$stmt->bind_param('s', $username);
		$stmt->execute();
		$user = $stmt->get_result()->fetch_assoc();
		if($user && hash_equals($user['password'], md5($password))) {
			session_regenerate_id(true);
			$_SESSION['userId'] = $user['user_id'];
			header('location: dashboard.php');
			exit;
		}
		$errors[] = "Incorrect username/password combination";
	} // /else not empty username // password
	
} // /if $_POST

?>

<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#1453b8">
	<title>Sign in | <?= brand_e($adminBrand['admin_title']) ?></title>

	<!-- bootstrap -->
	<link rel="stylesheet" href="assests/bootstrap/css/bootstrap.min.css">
	<!-- bootstrap theme-->
	<link rel="stylesheet" href="assests/bootstrap/css/bootstrap-theme.min.css">
	<!-- font awesome -->
	<link rel="stylesheet" href="assests/font-awesome/css/font-awesome.min.css">

	<!-- modern font (falls back to the system font when offline) -->
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">

	<!-- custom css -->
	<link rel="stylesheet" href="custom/css/custom.css">
	<link rel="stylesheet" href="custom/css/modern.css?v=7">

	<!-- jquery -->
	<script src="custom/js/theme.js?v=1"></script>
	<script src="assests/jquery/jquery.min.js"></script>
	<!-- jquery ui -->
	<link rel="stylesheet" href="assests/jquery-ui/jquery-ui.min.css">
	<script src="assests/jquery-ui/jquery-ui.min.js"></script>

	<!-- bootstrap js -->
	<script src="assests/bootstrap/js/bootstrap.min.js"></script>

	<style>
		html, body { height: 100%; }
		body.login-body { margin: 0; background: #fff; }

		.login-shell { min-height: 100vh; display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); }

		/* brand side */
		.login-hero {
			position: relative; overflow: hidden; color: #fff;
			display: flex; flex-direction: column; justify-content: space-between;
			padding: 48px 56px;
			background:
				radial-gradient(900px 500px at 85% -10%, rgba(251, 191, 36, .35), transparent 60%),
				radial-gradient(700px 500px at -10% 110%, rgba(56, 189, 248, .28), transparent 60%),
				linear-gradient(145deg, var(--m-hero-1) 0%, var(--m-hero-2) 55%, var(--m-hero-3) 100%);
		}
		.login-hero:before {
			content: ""; position: absolute; inset: 0; opacity: .12; pointer-events: none;
			background-image: linear-gradient(#fff 1px, transparent 1px), linear-gradient(90deg, #fff 1px, transparent 1px);
			background-size: 44px 44px;
			-webkit-mask-image: radial-gradient(circle at 70% 30%, #000, transparent 70%);
			mask-image: radial-gradient(circle at 70% 30%, #000, transparent 70%);
		}
		.login-hero > * { position: relative; }
		.login-brand { display: flex; align-items: center; gap: 12px; font-weight: 800; letter-spacing: .03em; font-size: 15px; }
		.login-badge {
			width: 42px; height: 42px; border-radius: 13px; display: inline-flex; align-items: center; justify-content: center;
			background: linear-gradient(135deg, #fbbf24, #f59e0b 55%, #ea580c); box-shadow: 0 10px 24px -8px rgba(245, 158, 11, .7);
		}
		.login-badge svg { width: 24px; height: 24px; }
		.login-hero h1 { margin: 0 0 14px; color: #fff; font-size: clamp(30px, 3.4vw, 46px); line-height: 1.08; font-weight: 800; letter-spacing: -.03em; max-width: 14ch; }
		.login-hero h1 span { color: #fcd34d; }
		.login-hero p { margin: 0; max-width: 44ch; color: rgba(255, 255, 255, .78); font-size: 15.5px; line-height: 1.65; }
		.login-points { display: flex; flex-wrap: wrap; gap: 10px; margin: 0; padding: 0; list-style: none; }
		.login-points li {
			padding: 7px 14px; border-radius: 999px; font-size: 12.5px; font-weight: 600;
			background: rgba(255, 255, 255, .12); border: 1px solid rgba(255, 255, 255, .2);
			-webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px);
		}

		/* form side */
		.login-pane { display: flex; align-items: center; justify-content: center; padding: 40px 24px; background: #f4f7fb; }
		.login-card { width: 100%; max-width: 420px; }
		.login-card h2 { margin: 0 0 6px; font-size: 28px; font-weight: 800; letter-spacing: -.025em; }
		.login-card .sub { margin: 0 0 26px; color: var(--m-muted); font-size: 14.5px; }
		.login-card .form-group { margin-bottom: 18px; }
		.login-card label { display: block; margin-bottom: 7px; font-size: 13px; }
		.login-field { position: relative; }
		.login-field .fa { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 15px; pointer-events: none; }
		.login-field .form-control { height: 46px; padding-left: 40px; border-radius: 12px; }
		.login-card .btn-signin { width: 100%; min-height: 46px; margin-top: 6px; font-size: 15px; border-radius: 12px; box-shadow: 0 10px 22px -10px rgba(var(--m-primary-rgb), .8); }
		.login-card .messages .alert { margin-bottom: 18px; }
		.login-foot { margin-top: 28px; text-align: center; color: #94a3b8; font-size: 12.5px; }

		@media (max-width: 900px) {
			.login-shell { grid-template-columns: 1fr; }
			.login-hero { padding: 28px 24px 30px; gap: 22px; }
			.login-hero h1 { font-size: 28px; }
			.login-points { display: none; }
			.login-pane { padding: 28px 20px 40px; align-items: flex-start; }
		}
	</style>
</head>
<body class="login-body">
	<div class="login-shell">

		<aside class="login-hero">
			<div class="login-brand">
				<?php if ($adminBrand['admin_logo'] !== '') { ?>
					<img src="<?= brand_e($adminBrand['admin_logo']) ?>" alt="" style="height:<?= max(42, (int) $adminBrand['admin_logo_size']) ?>px; width:auto; max-width:180px; object-fit:contain;">
				<?php } else { ?>
				<span class="login-badge">
					<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
				</span>
				<?php } ?>
				<?php if ($adminBrand['admin_logo'] === '' || $adminBrand['admin_show_title'] === '1') { echo brand_e($adminBrand['admin_title']); } ?>
			</div>

			<div>
				<h1>Run every solar install from <span>one place.</span></h1>
				<p>Clients, packages, inventory, orders, expenses and reports &mdash; all in one admin workspace.</p>
			</div>

			<ul class="login-points">
				<li>Clients &amp; installations</li>
				<li>Inventory &amp; stock</li>
				<li>Orders &amp; payments</li>
				<li>Reports</li>
			</ul>
		</aside>

		<main class="login-pane">
			<div class="login-card">
				<h2>Welcome back</h2>
				<p class="sub">Sign in to your account to continue.</p>

				<div class="messages">
					<?php if($errors) {
						foreach ($errors as $key => $value) {
							echo '<div class="alert alert-warning" role="alert">
							<i class="glyphicon glyphicon-exclamation-sign"></i>
							'.$value.'</div>';
						}
					} ?>
				</div>

				<form action="<?php echo $_SERVER['PHP_SELF'] ?>" method="post" id="loginForm">
					<fieldset>
						<div class="form-group">
							<label for="username" class="control-label">Username</label>
							<div class="login-field">
								<i class="fa fa-user"></i>
								<input type="text" class="form-control" id="username" name="username" placeholder="Enter your username" autocomplete="off" />
							</div>
						</div>
						<div class="form-group">
							<label for="password" class="control-label">Password</label>
							<div class="login-field">
								<i class="fa fa-lock"></i>
								<input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" autocomplete="off" />
							</div>
						</div>
						<button type="submit" class="btn btn-primary btn-signin"> <i class="glyphicon glyphicon-log-in"></i> Sign in</button>
					</fieldset>
				</form>

				<div class="login-foot">&copy; <?php echo date('Y'); ?> <?= brand_e($adminBrand['admin_title']) ?></div>
			</div>
		</main>

	</div>
</body>
</html>
