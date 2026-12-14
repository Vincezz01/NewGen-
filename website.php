<?php
require_once 'php_action/core.php';          // login check
require_once 'includes/site.php';
if ((int) $_SESSION['userId'] !== 1) { header('Location: dashboard.php'); exit; }

$tabs = ['packages' => 'Packages', 'content' => 'Content & Design', 'photos' => 'Installation Photos', 'reviews' => 'Reviews'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'packages';
if (($_GET['tab'] ?? '') === 'inquiries') { header('Location: clients.php'); exit; }  // inquiries now live on Clients
$texts = ['name' => 'Website name', 'tab' => 'Browser tab title', 'title' => 'Hero title', 'highlight' => 'Highlighted words', 'sub' => 'Hero subtitle',
    'promo' => 'Battery promo ({price} shows the add-on price)', 'addon' => 'Add-on battery price', 'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address',
    'areas' => 'Service areas', 'bio' => 'Footer bio', 'about' => 'About', 'projects' => 'Installations intro', 'reviews' => 'Reviews intro',
    'svc_title' => 'Services heading', 'svc_sub' => 'Services intro', 'services' => 'Services', 'faq' => 'FAQ', 'case_metric' => 'Featured result', 'case_quote' => 'Featured quote',
    'case_by' => 'Featured customer', 'cta_title' => 'Contact banner heading', 'hours' => 'Business hours', 'tagline' => 'Footer tagline'];
foreach (SITE_PAGE_COPY as $pid => $c) {
    $texts["pg_{$pid}_eyebrow"] = SITE_PAGES[$pid][0] . ' eyebrow'; $texts["pg_{$pid}_title"] = SITE_PAGES[$pid][0] . ' title';
    $texts["pg_{$pid}_hl"] = SITE_PAGES[$pid][0] . ' highlight'; $texts["pg_{$pid}_sub"] = SITE_PAGES[$pid][0] . ' subtitle';
}
$texts['areas_list'] = 'Service areas list';
foreach (SITE_PAGES as $pid => $pg) $texts["nav_{$pid}"] = $pg[0] . ' menu label';
$curPage = site_page_id($_GET['page'] ?? 'home');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST) { $_SESSION['flash'] = 'Upload too large. Choose fewer or smaller photos.'; header("Location: website.php?tab=$tab"); exit; }
    if (!csrf_ok()) die('Invalid session token. Reload the page and try again.');
    $do = post('do'); $id = (int) post('id'); $note = 'Saved.'; $failed = 0;

    // ---- validation: stop before anything is saved and show the reason ----
    $bad = '';
    $num = fn($k) => is_numeric(str_replace(',', '', (string) ($_POST[$k] ?? ''))) ? (float) str_replace(',', '', $_POST[$k]) : null;
    if ($do === 'package') {
        $min = $num('min'); $max = $num('max'); $kw = $num('kw'); $pr = $num('price'); $kwh = $num('kwh');
        if (post('name', 100) === '') $bad = 'Package name is required.';
        elseif ($pr === null || $pr < 0 || $pr > 1000000000) $bad = 'Enter a valid package price (0 or more).';
        elseif ($kw === null || $kw <= 0 || $kw > 10000) $bad = 'System size (kW) must be greater than 0.';
        elseif ($min === null || $max === null || $min < 0 || $max < $min) $bad = 'The maximum monthly bill must be equal to or more than the minimum.';
        elseif ((int) post('batteries') < 0 || (int) post('batteries') > 100 || ($kwh !== null && ($kwh < 0 || $kwh > 100000))) $bad = 'Battery count or capacity is out of range.';
        elseif ((int) post('sort') < 0 || (int) post('sort') > 9999) $bad = 'Sort order must be between 0 and 9999.';
    }
    if (($do === 'package' || $do === 'photos' || $do === 'editphoto') && !$bad) {
        if (mb_strlen(post('place', 500)) > 150) $bad = 'Place must be 150 characters or fewer.';
        elseif (mb_strlen(post('caption', 1000)) > 255) $bad = 'Caption must be 255 characters or fewer.';
        elseif ($do === 'photos' && !array_filter(files('photos'), fn($f) => $f['error'] !== UPLOAD_ERR_NO_FILE)) $bad = 'Choose at least one photo to upload.';
    }
    if ($do === 'addreview' || $do === 'editreview') {
        if (mb_strlen(post('name', 200)) < 2) $bad = 'Customer name is required.';
        elseif (mb_strlen(post('review', 1000)) < 10) $bad = 'The review must be at least 10 characters.';
        elseif ((int) post('rating') < 1 || (int) post('rating') > 5) $bad = 'Stars must be from 1 to 5.';
    }
    if ($do === 'content') {
        if (post('name') === '') $bad = 'Website name is required.';
        elseif (post('title') === '') $bad = 'Hero title is required.';
        elseif (post('email') !== '' && !filter_var(post('email'), FILTER_VALIDATE_EMAIL)) $bad = 'Enter a valid email address.';
        elseif (post('phone') !== '' && !preg_match('/^[0-9+\-() .]{7,25}$/', post('phone'))) $bad = 'Enter a valid phone number.';
        elseif (!preg_match('/^#[0-9a-f]{6}$/i', post('navy') ?: '#0F172A') || !preg_match('/^#[0-9a-f]{6}$/i', post('sun') ?: '#FACC15')) $bad = 'Colors must be valid hex colors.';
        elseif ($num('addon') === null || $num('addon') < 0 || $num('addon') > 1000000000) $bad = 'Add-on battery price must be a number (0 or more).';
        elseif (post('highlight') !== '' && mb_strpos(post('title'), post('highlight')) === false) $bad = 'The highlighted words must appear inside the hero title.';
    }
    if ($bad) { $_SESSION['flash'] = $bad; header("Location: website.php?tab=$tab"); exit; }

    if ($do === 'package') {
        $vals = [post('name', 100), post('bill', 100), (float) post('min'), (float) post('max'), (float) post('kw'), (float) post('price'),
                 (int) post('batteries'), (float) post('kwh'), (int) post('sort'), isset($_POST['active']) ? 1 : 0];
        if ($id) q('UPDATE solar_packages SET package_name=?, bill_label=?, min_monthly_bill=?, max_monthly_bill=?, system_size_kw=?, base_price=?, base_battery_count=?, base_battery_kwh=?, sort_order=?, is_active=? WHERE package_id=?', [...$vals, $id]);
        else {
            q('INSERT INTO solar_packages (package_name, bill_label, min_monthly_bill, max_monthly_bill, system_size_kw, base_price, base_battery_count, base_battery_kwh, sort_order, is_active, package_code) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [...$vals, 'PKG-' . bin2hex(random_bytes(5))]);
            $id = $connect->insert_id;
        }
        q('DELETE FROM package_equipment WHERE package_id=?', [$id]);
        foreach (array_values(array_filter(array_map('trim', explode("\n", post('specs', 2000))))) as $i => $line) {
            $cat = 'Other';
            foreach (['Inverter', 'Panel', 'Battery'] as $c) if (stripos($line, $c) !== false) $cat = $c;
            $qty = preg_match('/^(\d+)\s*pcs/i', $line, $m) ? (int) $m[1] : 1;
            q('INSERT INTO package_equipment (package_id, item_description, quantity, category, sort_order) VALUES (?,?,?,?,?)', [$id, cut($line, 150), $qty, $cat, $i + 1]);
        }
    }
    if ($do === 'package' || $do === 'photos') {
        foreach (files('photos') as $f) {
            if ($f['error'] === UPLOAD_ERR_NO_FILE) continue;
            $path = save_image($f);
            if ($path) q('INSERT INTO site_photos (package_id, place, caption, path) VALUES (?,?,?,?)', [$do === 'package' ? $id : null, post('place', 150), post('caption'), $path]);
            else $failed++;
        }
    }
    if ($do === 'editphoto' && $id) {
        $old = rows('SELECT path FROM site_photos WHERE id=? AND package_id IS NULL', [$id])[0] ?? null;
        if ($old) {
            q('UPDATE site_photos SET place=?, caption=? WHERE id=?', [post('place', 150), post('caption'), $id]);
            if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $path = save_image($_FILES['photo']);
                if ($path) { q('UPDATE site_photos SET path=? WHERE id=?', [$path, $id]); drop_file($old['path']); }
                else $failed++;
            }
        }
    }
    foreach ((array) ($_POST['remove'] ?? []) as $pid) {
        foreach (rows('SELECT path FROM site_photos WHERE id=?', [(int) $pid]) as $r) drop_file($r['path']);
        q('DELETE FROM site_photos WHERE id=?', [(int) $pid]);
    }
    if ($do === 'delpackage') {
        $paths = rows('SELECT path FROM site_photos WHERE package_id=?', [$id]);
        try { q('DELETE FROM solar_packages WHERE package_id=?', [$id]); foreach ($paths as $r) drop_file($r['path']); $note = 'Package deleted.'; }
        catch (mysqli_sql_exception $x) { q('UPDATE solar_packages SET is_active=0 WHERE package_id=?', [$id]); $note = 'Package has inquiries, so it was hidden instead of deleted.'; }
    }
    if ($do === 'content') {
        $new = [];
        foreach ($texts + ['navy' => '', 'sun' => '', 'logosize' => ''] as $k => $x) $new[$k] = post($k, in_array($k, ['faq', 'services', 'areas_list'], true) ? 4000 : 1000);
        $new['showname'] = isset($_POST['showname']) ? '1' : '';
        foreach (SITE_PAGES as $pid => $pg) $new["nav_{$pid}_off"] = ($pid === 'home' || isset($_POST["nav_{$pid}_on"])) ? '' : '1';
        if (isset($_POST['nologo'])) $new['logo'] = '';
        $oldLight = settings()['logo_light'] ?? '';
        if (isset($_POST['nologolight'])) $new['logo_light'] = '';
        if (($_FILES['logo_light']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) { if ($p = save_image($_FILES['logo_light'], 500)) $new['logo_light'] = $p; else $failed++; }
        if (isset($new['logo_light']) && $oldLight !== '' && $new['logo_light'] !== $oldLight) drop_file($oldLight);
        if (($_FILES['logo']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) { if ($p = save_image($_FILES['logo'], 500)) $new['logo'] = $p; else $failed++; }
        $oldCase = settings()['case_img'] ?? '';
        if (isset($_POST['nocase'])) $new['case_img'] = '';
        if (($_FILES['caseimg']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) { if ($p = save_image($_FILES['caseimg'], 1400)) $new['case_img'] = $p; else $failed++; }
        if (isset($new['case_img']) && $oldCase !== '' && $new['case_img'] !== $oldCase) drop_file($oldCase);
        // hero cover: default artwork, a photo, or a looping video
        $S0 = settings();
        $hType = in_array(post('hero_type', 10), ['default', 'image', 'video'], true) ? post('hero_type', 10) : ($S0['hero_type'] ?? 'default');
        $hMedia = $S0['hero_media'] ?? '';
        if (isset($_POST['hero_nomedia'])) { $hMedia = ''; $hType = 'default'; }
        if (($_FILES['hero_file']['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
            [$mp, $mt] = save_media($_FILES['hero_file']);
            if ($mp) { $hMedia = $mp; $hType = $mt; } else $failed++;
        }
        if ($hMedia !== '' && !preg_match('#\.(mp4|webm)$#', $hMedia) && $hType === 'video') $hType = 'image';
        if ($hMedia !== '' && preg_match('#\.(mp4|webm)$#', $hMedia) && $hType === 'image') $hType = 'video';
        if ($hMedia === '') $hType = 'default';
        if ($hMedia !== ($S0['hero_media'] ?? '') && ($S0['hero_media'] ?? '') !== '') drop_file($S0['hero_media']);
        $cl = function (string $k, int $lo, int $hi, int $def): string { $v = $_POST[$k] ?? ''; return (string) (is_numeric($v) ? max($lo, min($hi, (int) $v)) : $def); };
        $new += ['hero_type' => $hType, 'hero_media' => $hMedia, 'hero_overlay' => $cl('hero_overlay', 0, 90, 70), 'hero_x' => $cl('hero_x', 0, 100, 50),
                 'hero_y' => $cl('hero_y', 0, 100, 78), 'hero_height' => $cl('hero_height', 320, 900, 640),
                 'hero_dim' => post('hero_dim', 6) === 'full' ? 'full' : 'side'];
        if (isset($_POST['oldlook'])) $new = ['navy' => '#0F172A', 'sun' => '#FACC15', 'logo' => ''] + $new;
        foreach ($new as $k => $v) q('REPLACE INTO site_settings (k, v) VALUES (?,?)', [$k, $v]);
        q('UPDATE solar_packages SET extra_battery_unit_price=?', [(float) $new['addon']]);
        // page builder: every page has its own section order, alignment, spacing and custom sections
        $all = isset($_POST['layouts']) && strlen((string) $_POST['layouts']) <= 400000 ? json_decode((string) $_POST['layouts'], true) : null;
        if (is_array($all)) {
            $S1 = settings();
            foreach (array_keys(SITE_PAGES) as $pid) {
                if (!isset($all[$pid])) continue;
                $before = layout_get($S1, $pid);
                $lay = layout_clean($all[$pid], $pid);
                foreach (array_keys($lay['custom']) as $cid) {
                    $f = $_FILES['cimg_' . $cid] ?? null;
                    if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) { if ($pth = save_image($f)) $lay['custom'][$cid]['img'] = $pth; else $failed++; }
                }
                $keep = array_column($lay['custom'], 'img');
                foreach ($before['custom'] ?? [] as $c) if ($c['img'] && !in_array($c['img'], $keep, true)) drop_file($c['img']);
                q('REPLACE INTO site_settings (k, v) VALUES (?,?)', [site_layout_key($pid), json_encode($lay, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        }
    }
    if ($do === 'addreview' && post('name') && post('review')) {
        q("INSERT INTO site_reviews (name, place, rating, review, photo, status) VALUES (?,?,?,?,?,'Published')",
          [post('name', 100), post('place', 100), min(5, max(1, (int) post('rating'))), post('review', 600), save_image($_FILES['photo'] ?? [])]);
    }
    if ($do === 'editreview' && ($old = rows('SELECT photo FROM site_reviews WHERE id=?', [$id])[0] ?? null)) {
        $photo = isset($_POST['nophoto']) ? '' : $old['photo'];
        if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($new = save_image($_FILES['photo'])) $photo = $new; else $failed++;
        }
        q('UPDATE site_reviews SET name=?, place=?, rating=?, review=?, photo=? WHERE id=?',
          [post('name', 100), post('place', 100), (int) post('rating'), post('review', 600), $photo, $id]);
        if ($old['photo'] && $old['photo'] !== $photo) drop_file($old['photo']);
    }
    if ($do === 'togglereview') q("UPDATE site_reviews SET status = IF(status='Published','Pending','Published') WHERE id=?", [$id]);
    if ($do === 'delreview') {
        foreach (rows('SELECT photo FROM site_reviews WHERE id=?', [$id]) as $r) drop_file($r['photo']);
        q('DELETE FROM site_reviews WHERE id=?', [$id]);
    }

    if ($failed) $note .= " $failed image(s) were not saved: " . (upload_problem() ?: 'use JPG, PNG or WEBP under 8 MB') . '.';
    addSystemLog($connect, 'Website Update', "$do #$id");
    $_SESSION['flash'] = $note;
    header("Location: website.php?tab=$tab" . ($tab === 'content' ? '&page=' . site_page_id($_POST['curpage'] ?? 'home') : ''));
    exit;
}


$s = settings();
function open_form(string $do, $id = 0, string $attrs = ''): void {
    echo '<form method="post" enctype="multipart/form-data" ' . $attrs . '><input type="hidden" name="csrf" value="' . csrf() . '"><input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . (int) $id . '">';
}
function field(string $label, string $name, $value = '', string $type = 'text', string $extra = '', string $hint = ''): void {
    echo '<label class="wa-field"><span>' . e($label) . '</span><input class="wa-input" type="' . $type . '" name="' . $name . '" value="' . e($value) . '" ' . $extra . '>' . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</label>';
}
function area(string $label, string $name, $value = '', int $rows = 3, string $extra = '', string $hint = ''): void {
    echo '<label class="wa-field"><span>' . e($label) . '</span><textarea class="wa-input" name="' . $name . '" rows="' . $rows . '" ' . $extra . '>' . e($value) . '</textarea>' . ($hint ? '<small>' . e($hint) . '</small>' : '') . '</label>';
}
function acc(string $icon, string $title, string $sub, bool $open = false): void {
    echo '<details class="wa-acc"' . ($open ? ' open' : '') . '><summary><span class="ic"><i class="fa ' . $icon . '"></i></span><span class="tx"><b>' . e($title) . '</b><small>' . e($sub) . '</small></span><i class="fa fa-angle-down chev"></i></summary><div class="in">';
}
function acc_end(): void { echo '</div></details>'; }
function switch_row(string $name, bool $on, string $title, string $sub = ''): void {
    echo '<label class="wa-switch"><span>' . e($title) . ($sub ? '<small>' . e($sub) . '</small>' : '') . '</span><input type="checkbox" name="' . $name . '" ' . ($on ? 'checked' : '') . '><span class="sw"></span></label>';
}
function stars_html(int $n): string { $n = min(5, max(0, $n)); return str_repeat('★', $n) . '<em>' . str_repeat('★', 5 - $n) . '</em>'; }
function drop_zone(string $name, string $label, bool $multiple, bool $required = false): void {
    echo '<label class="wa-drop"><i class="fa fa-cloud-upload"></i><span>' . e($label) . '</span><small>JPG, PNG or WEBP, up to 8 MB each</small>'
       . '<input type="file" name="' . $name . '" accept="image/*" ' . ($multiple ? 'multiple ' : '') . ($required ? 'required ' : '') . 'data-preview></label><div class="wa-previews"></div>';
}
function panel_head(string $id, string $title): void {
    echo '<aside class="wa-panel" id="' . $id . '" hidden><header><h3>' . e($title) . '</h3><button type="button" class="wa-x" data-close aria-label="Close"><i class="fa fa-times"></i></button></header>';
}
/** Small thumbnails with a tick-to-remove box (field name "remove[]" is read by the save code). */
function thumbs(array $photos): void {
    if (!$photos) { echo '<p class="wa-note">No photos yet.</p>'; return; }
    echo '<div class="wa-mgrid">';
    foreach ($photos as $p) echo '<label title="Tick to remove"><input type="checkbox" name="remove[]" value="' . (int) $p['id'] . '"><img src="' . e($p['path']) . '" alt=""><span class="x"><i class="fa fa-trash"></i></span><em>' . e($p['place'] ?: 'Photo') . '</em></label>';
    echo '</div><p class="wa-note">Tick a photo, then save, to remove it.</p>';
}
require_once 'includes/header.php';
?>
<link rel="stylesheet" href="custom/css/website-admin.css?v=2">
<div class="wa" id="wa">
  <div class="wa-head">
    <div><h2>Website</h2><p>Manage what visitors see on your public site.</p></div>
    <a class="wa-btn dark" href="index.php" target="_blank"><i class="fa fa-external-link"></i> View website</a>
  </div>
  <?php if (!empty($_SESSION['flash'])): ?><div class="wa-flash alert-info" role="status"><i class="fa fa-info-circle"></i> <?= e($_SESSION['flash']) ?></div><?php unset($_SESSION['flash']); endif ?>
  <?php $icons = ['packages' => 'fa-bolt', 'content' => 'fa-paint-brush', 'photos' => 'fa-camera', 'reviews' => 'fa-star']; ?>
  <nav class="wa-nav" aria-label="Website sections"><?php foreach ($tabs as $k => $label): ?><a class="<?= $k === $tab ? 'on' : '' ?>" href="?tab=<?= $k ?>"><i class="fa <?= $icons[$k] ?>"></i> <?= e($label) ?></a><?php endforeach ?></nav>

<?php if ($tab === 'packages'):
    $list = rows('SELECT * FROM solar_packages ORDER BY sort_order, package_id');
    $shownCount = count(array_filter($list, fn($p) => $p['is_active']));
    $blank = ['package_id' => 0, 'package_name' => '', 'bill_label' => '', 'min_monthly_bill' => '', 'max_monthly_bill' => '', 'system_size_kw' => '', 'base_price' => '', 'base_battery_count' => 1, 'base_battery_kwh' => 16, 'sort_order' => count($list) + 1, 'is_active' => 1];
    $pics = []; foreach (rows('SELECT * FROM site_photos WHERE package_id IS NOT NULL ORDER BY id') as $r) $pics[$r['package_id']][] = $r;
    $specs = []; foreach (rows('SELECT package_id, item_description FROM package_equipment ORDER BY sort_order') as $r) $specs[$r['package_id']][] = $r['item_description']; ?>
  <div class="wa-toolbar">
    <div class="wa-search"><i class="fa fa-search"></i><input type="search" id="waSearch" placeholder="Search packages" aria-label="Search packages"></div>
    <select class="wa-select" id="waSort" aria-label="Sort packages"><option value="order">Sort by: Display order</option><option value="plow">Price: low to high</option><option value="phigh">Price: high to low</option><option value="kw">System size</option></select>
    <span class="grow"></span>
    <button type="button" class="wa-btn dark" data-open="p-0"><i class="fa fa-plus"></i> Add package</button>
  </div>
  <div class="wa-tabs" role="tablist">
    <button type="button" class="on" data-tab="all">All Packages <i>(<?= count($list) ?>)</i></button>
    <button type="button" data-tab="shown">Shown <i>(<?= $shownCount ?>)</i></button>
    <button type="button" data-tab="hidden">Hidden <i>(<?= count($list) - $shownCount ?>)</i></button>
  </div>
  <div class="wa-split">
    <div>
      <div class="wa-grid" id="waGrid">
      <?php foreach ($list as $p): $id = $p['package_id']; $ph = $pics[$id] ?? []; ?>
        <article class="wa-card" tabindex="0" data-open="p-<?= $id ?>" data-state="<?= $p['is_active'] ? 'shown' : 'hidden' ?>" data-q="<?= e($p['package_name'] . ' ' . $p['bill_label'] . ' ' . ($p['package_code'] ?? '')) ?>" data-price="<?= (float) $p['base_price'] ?>" data-kw="<?= (float) $p['system_size_kw'] ?>" data-order="<?= (int) $p['sort_order'] ?>">
          <div class="wa-thumbbox"><?= $ph ? '<img src="' . e($ph[0]['path']) . '" alt="" loading="lazy">' : '<i class="fa fa-sun-o wa-ph"></i>' ?>
            <span class="wa-badge <?= $p['is_active'] ? 'green' : 'grey' ?>"><?= $p['is_active'] ? 'Shown' : 'Hidden' ?></span>
            <?php if ($ph): ?><span class="wa-count"><i class="fa fa-camera"></i> <?= count($ph) ?></span><?php endif ?></div>
          <h4><?= e($p['package_name']) ?></h4>
          <div class="wa-code"><i class="fa fa-tag"></i> <?= e($p['bill_label']) ?></div>
          <div class="wa-card-foot"><b><?= peso($p['base_price']) ?></b><span><?= e(rtrim(rtrim(number_format((float) $p['system_size_kw'], 2), '0'), '.')) ?> kW · <?= (int) $p['base_battery_count'] ?> battery</span></div>
        </article>
      <?php endforeach ?>
        <article class="wa-card wa-card-add" tabindex="0" data-open="p-0" data-keep><i class="fa fa-plus-circle"></i> Add package</article>
      </div>
      <div class="wa-empty" id="waEmpty"><i class="fa fa-search"></i><br>No packages match your search.</div>
    </div>

    <div>
    <?php foreach (array_merge($list, [$blank]) as $p): $id = $p['package_id']; $ph = $pics[$id] ?? []; $own = $specs[$id] ?? [];
        panel_head('p-' . $id, $id ? 'Package Details' : 'New Package'); open_form('package', $id, 'class="wa-pf" id="pf-' . $id . '"'); ?>
      <div class="wa-panel-body">
        <div class="wa-hero">
          <div class="wa-hero-main"><?= $ph ? '<img data-hero src="' . e($ph[0]['path']) . '" alt="">' : '<i class="fa fa-sun-o wa-ph"></i>' ?></div>
          <?php if (count($ph) > 1): ?><div class="wa-hero-thumbs"><?php foreach ($ph as $i => $x): ?><button type="button" class="<?= $i ? '' : 'on' ?>" data-src="<?= e($x['path']) ?>" aria-label="Photo <?= $i + 1 ?>"><img src="<?= e($x['path']) ?>" alt=""></button><?php endforeach ?></div><?php endif ?>
        </div>
        <div class="wa-stats">
          <div class="wa-stat"><i class="fa fa-bolt"></i><b><?= e(rtrim(rtrim(number_format((float) $p['system_size_kw'], 2), '0'), '.') ?: '0') ?> kW</b><small>System size</small></div>
          <div class="wa-stat"><i class="fa fa-battery-full"></i><b><?= (int) $p['base_battery_count'] ?> × <?= e(rtrim(rtrim(number_format((float) $p['base_battery_kwh'], 2), '0'), '.') ?: '0') ?></b><small>Battery kWh</small></div>
          <div class="wa-stat"><i class="fa fa-camera"></i><b><?= count($ph) ?></b><small>Photos</small></div>
        </div>
        <?php switch_row('active', (bool) $p['is_active'], 'Show on website', 'Visitors can see and ask about it'); ?>
        <?php acc('fa-align-left', 'Description', 'Title, bill range label and order', true);
          field('Title', 'name', $p['package_name'], 'text', 'required'); field('Monthly bill (as shown)', 'bill', $p['bill_label'], 'text', 'required'); field('Display order', 'sort', $p['sort_order'], 'number', 'step="any" min="0" required'); acc_end();
        acc('fa-money', 'Price & system size', 'Bill range, kW and price');
          echo '<div class="wa-two">'; field('Lowest bill', 'min', $p['min_monthly_bill'], 'number', 'step="any" min="0" required'); field('Highest bill', 'max', $p['max_monthly_bill'], 'number', 'step="any" min="0" required'); field('System kW', 'kw', $p['system_size_kw'], 'number', 'step="any" min="0" required'); field('Price', 'price', $p['base_price'], 'number', 'step="any" min="0" required'); echo '</div>'; acc_end();
        acc('fa-battery-full', 'Battery', 'Included storage');
          echo '<div class="wa-two">'; field('Batteries', 'batteries', $p['base_battery_count'], 'number', 'step="any" min="0" required'); field('Battery kWh', 'kwh', $p['base_battery_kwh'], 'number', 'step="any" min="0" required'); echo '</div>'; acc_end();
        acc('fa-list-ul', 'Equipment', 'One item per line');
          area('Equipment (one per line)', 'specs', implode("\n", $own), 6); acc_end();
        acc('fa-picture-o', 'Photos', count($ph) . ' on this package');
          thumbs($ph); drop_zone('photos[]', 'Add photos', true); acc_end(); ?>
      </div>
      <div class="wa-panel-foot">
        <button class="wa-btn orange block">Save Changes</button>
        <?php if ($id): ?><button class="wa-btn danger block wa-sq" form="del-<?= $id ?>" title="Delete package" aria-label="Delete package" onclick="return confirm('Delete this package?')"><i class="fa fa-trash"></i></button><?php endif ?>
      </div>
    </form>
    <?php if ($id) { open_form('delpackage', $id, 'id="del-' . $id . '"'); echo '</form>'; } ?>
    </aside>
    <?php endforeach ?>
    </div>
  </div>

<?php elseif ($tab === 'content'):
    $logoNow = $s['logo'] ?? ''; ?>
  <?php open_form('content', 0, 'id="siteForm"'); ?>
  <div class="wa-toolbar">
    <div class="wa-seg" id="waDevice" role="group" aria-label="Preview size"><button type="button" class="on" data-w="desktop" title="Desktop"><i class="fa fa-desktop"></i></button><button type="button" data-w="tablet" title="Tablet"><i class="fa fa-tablet"></i></button><button type="button" data-w="mobile" title="Phone"><i class="fa fa-mobile"></i></button></div>
    <label class="wa-pagesel" title="Choose the page to edit"><i class="fa fa-file-text-o"></i>
      <select id="pageSel" aria-label="Page to edit"><?php foreach (SITE_PAGES as $pid => $pg): ?><option value="<?= $pid ?>"<?= $pid === $curPage ? ' selected' : '' ?>><?= e($pg[0]) ?></option><?php endforeach ?></select></label>
    <span class="wa-dirty" id="waDirty"><i class="fa fa-check-circle"></i> <span>All changes saved</span></span>
    <span class="wa-menuwrap"><button type="button" class="wa-btn light" id="addSecBtn" aria-haspopup="true"><i class="fa fa-plus"></i> Add section</button>
      <div class="wa-menu" id="addMenu" hidden>
        <button type="button" data-tpl="none"><i class="fa fa-align-left"></i><span><b>Text block</b><small>Heading and rich text</small></span></button>
        <button type="button" data-tpl="left"><i class="fa fa-picture-o"></i><span><b>Image left</b><small>Picture with text beside it</small></span></button>
        <button type="button" data-tpl="right"><i class="fa fa-columns"></i><span><b>Image right</b><small>Text with a picture beside it</small></span></button>
        <button type="button" data-tpl="top"><i class="fa fa-image"></i><span><b>Image on top</b><small>Banner picture above the text</small></span></button>
      </div></span>
    <span class="grow"></span>
    <a class="wa-btn light" href="index.php" target="_blank"><i class="fa fa-external-link"></i> Open site</a>
    <button class="wa-btn orange"><i class="fa fa-floppy-o"></i> Save Changes</button>
  </div>
  <div class="wa-editor">
    <div class="wa-stage">
      <div class="wa-fmt off" id="waFmt" role="toolbar" aria-label="Text formatting">
        <select data-fmt="block" title="Paragraph style"><option value="p">Paragraph</option><option value="h2">Heading</option><option value="h3">Subheading</option><option value="blockquote">Quote</option></select>
        <select data-fmt="size" title="Font size"><option value="">Size</option><?php foreach ([12, 14, 16, 18, 20, 24, 28, 32, 40, 48] as $z) echo "<option>$z</option>"; ?></select>
        <span class="sep"></span>
        <button type="button" data-cmd="bold" title="Bold"><b>B</b></button><button type="button" data-cmd="italic" title="Italic"><i>I</i></button><button type="button" data-cmd="underline" title="Underline"><u>U</u></button><button type="button" data-cmd="strikeThrough" title="Strikethrough"><s>S</s></button>
        <label class="clr" title="Text color"><i class="fa fa-font"></i><input type="color" data-fmt="color" value="#0f172a"></label>
        <label class="clr" title="Highlight color"><i class="fa fa-paint-brush"></i><input type="color" data-fmt="bg" value="#fde68a"></label>
        <span class="sep"></span>
        <button type="button" data-cmd="justifyLeft" title="Align left"><i class="fa fa-align-left"></i></button><button type="button" data-cmd="justifyCenter" title="Center"><i class="fa fa-align-center"></i></button><button type="button" data-cmd="justifyRight" title="Align right"><i class="fa fa-align-right"></i></button><button type="button" data-cmd="justifyFull" title="Justify"><i class="fa fa-align-justify"></i></button>
        <span class="sep"></span>
        <button type="button" data-cmd="insertUnorderedList" title="Bullet list"><i class="fa fa-list-ul"></i></button><button type="button" data-cmd="insertOrderedList" title="Numbered list"><i class="fa fa-list-ol"></i></button>
        <button type="button" data-fmt="link" title="Add link"><i class="fa fa-link"></i></button><button type="button" data-cmd="unlink" title="Remove link"><i class="fa fa-chain-broken"></i></button>
        <span class="sep"></span>
        <button type="button" data-cmd="undo" title="Undo"><i class="fa fa-undo"></i></button><button type="button" data-cmd="redo" title="Redo"><i class="fa fa-repeat"></i></button><button type="button" data-cmd="removeFormat" title="Clear formatting"><i class="fa fa-eraser"></i></button>
        <span class="hint">Click into the About text or a custom section to format it</span>
      </div>
      <div class="wa-browser" id="waBrowser" data-w="desktop">
        <div class="wa-bar"><i></i><i></i><i></i><span>Live preview of your website</span></div>
        <div class="wa-view" id="waView"><iframe id="sitePreview" src="<?= e(SITE_PAGES[$curPage][1]) ?>?edit=1" title="Website preview"></iframe></div>
      </div>
      <p class="wa-tip"><b>Click any text</b> on the page to edit it, or click the <b>logo</b> to change it. Package, installation and review photos are managed in their own tabs.</p>
    </div>

    <aside class="wa-side">
      <h3>Site settings</h3>
      <input type="hidden" name="layouts" value=""><input type="hidden" name="curpage" value="<?= e($curPage) ?>"><div id="cimgBox" hidden></div>
      <?php acc('fa-th-large', 'Page layout', 'Drag to reorder, show or hide sections', true); ?>
        <ul class="wa-secs" id="secList"></ul>
        <p class="wa-note">Tip: you can also drag sections in the preview by their handle. Hover a section to see it.</p>
      <?php acc_end(); ?>
      <div id="secSettings" hidden>
      <?php acc('fa-sliders', 'Section settings', 'Alignment, spacing and background', true); ?>
        <div class="wa-sname" id="secTitle">Section</div>
        <div class="wa-lbl">Alignment</div>
        <div class="wa-seg wa-seg-full" id="secAlign"><button type="button" data-align="left" title="Left"><i class="fa fa-align-left"></i></button><button type="button" data-align="center" title="Center"><i class="fa fa-align-center"></i></button><button type="button" data-align="right" title="Right"><i class="fa fa-align-right"></i></button></div>
        <div class="wa-lbl">Padding (inside space), px</div>
        <div class="wa-two"><label class="wa-field"><span>Top</span><input class="wa-input" type="number" min="0" max="300" data-s="pt"></label><label class="wa-field"><span>Bottom</span><input class="wa-input" type="number" min="0" max="300" data-s="pb"></label></div>
        <div class="wa-lbl">Margin (outside space), px</div>
        <div class="wa-two"><label class="wa-field"><span>Top</span><input class="wa-input" type="number" min="0" max="200" data-s="mt"></label><label class="wa-field"><span>Bottom</span><input class="wa-input" type="number" min="0" max="200" data-s="mb"></label></div>
        <button type="button" class="wa-btn light sm" id="secResetSpace" style="margin-top:8px">Reset spacing</button>
        <div class="wa-lbl">Background</div>
        <div class="wa-bgrow"><input class="wa-input" type="color" data-s="bg" value="#ffffff"><button type="button" class="wa-btn light sm" id="secBgClear">None</button></div>
        <div hidden><input type="checkbox" data-s="menu"><input type="text" data-s="label"></div>
        <div class="wa-lbl">Visibility</div>
        <label class="wa-check"><input type="checkbox" data-s="hidden"> Hide this section on the live site</label>
        <div id="secCustom" hidden>
          <div class="wa-lbl">Custom section</div>
          <label class="wa-field"><span>Heading</span><input class="wa-input" type="text" maxlength="120" data-c="title"></label>
          <label class="wa-field"><span>Image position</span><select class="wa-input" data-c="pos"><option value="none">No image</option><option value="left">Image left</option><option value="right">Image right</option><option value="top">Image on top</option></select></label>
          <div class="wa-acts2"><button type="button" class="wa-btn light sm" id="secImgBtn"><i class="fa fa-upload"></i> Upload image</button><button type="button" class="wa-btn light sm" id="secImgDel">Remove image</button></div>
          <button type="button" class="wa-btn danger sm" id="secDelete" style="margin-top:12px"><i class="fa fa-trash"></i> Delete section</button>
        </div>
      <?php acc_end(); ?>
      </div>
      <?php acc('fa-font', 'Page header', 'Eyebrow, title and subtitle of this page'); ?>
        <p class="wa-note" id="pgHome">The Home page header is the <b>Hero</b> panel below.</p>
        <?php foreach (SITE_PAGE_COPY as $pid => $c): echo '<div data-pgbox="' . $pid . '" hidden>';
            field('Eyebrow (small label)', "pg_{$pid}_eyebrow", $s["pg_{$pid}_eyebrow"]); field('Title', "pg_{$pid}_title", $s["pg_{$pid}_title"]);
            field('Highlighted words', "pg_{$pid}_hl", $s["pg_{$pid}_hl"], 'text', '', 'Must appear inside the title. They get the yellow color.'); area('Subtitle', "pg_{$pid}_sub", $s["pg_{$pid}_sub"], 3);
            echo '</div>'; endforeach; ?>
      <?php acc_end(); acc('fa-bars', 'Menu & pages', 'Choose which pages appear in the menu'); ?>
        <?php foreach (SITE_PAGES as $pid => $pg): $on = ($s["nav_{$pid}_off"] ?? '') !== '1'; ?>
          <div class="wa-navrow"><label class="wa-check"><input type="checkbox" name="nav_<?= $pid ?>_on" <?= $on ? 'checked' : '' ?> <?= $pid === 'home' ? 'disabled' : '' ?>> <?= e($pg[1]) ?></label>
            <input class="wa-input" type="text" name="nav_<?= $pid ?>" maxlength="30" placeholder="<?= e($pg[0]) ?>" value="<?= e($s["nav_{$pid}"] ?? '') ?>" aria-label="Menu label for <?= e($pg[0]) ?>"></div>
        <?php endforeach ?>
        <p class="wa-note">Untick a page to hide it from the menu. The page still exists at its web address.</p>
      <?php acc_end(); acc('fa-map-marker', 'Service areas list', 'Cards on the Service Areas page');
        area('Areas', 'areas_list', $s['areas_list'], 6, '', 'One per line: Place | Short description'); ?>
      <?php acc_end(); ?>
      <?php acc('fa-picture-o', 'Logo & name', 'Logo, size and website name'); ?>
        <div class="wa-logo">
          <div class="wa-logo-prev"><img id="logoPrev" src="<?= e($logoNow) ?>" alt="" <?= $logoNow ? '' : 'hidden' ?>><span class="gear" <?= $logoNow ? 'hidden' : '' ?>>✱</span></div>
          <div><label class="wa-btn light sm" for="logoFile"><i class="fa fa-upload"></i> Upload logo</label><input type="file" id="logoFile" name="logo" accept="image/*" hidden><small class="wa-note" style="display:block">JPG, PNG or WEBP</small></div>
        </div>
        <label class="wa-field"><span>White logo (used at the top of the page)</span><input class="wa-input" type="file" name="logo_light" accept="image/png,image/webp"><small>PNG or WEBP with a transparent background.</small></label>
        <?php if (($s['logo_light'] ?? '') !== ''): ?><div style="background:#0F172A;border-radius:10px;padding:10px;margin-bottom:6px"><img src="<?= e($s['logo_light']) ?>" alt="White logo" style="height:44px"></div>
        <label class="wa-check"><input type="checkbox" name="nologolight"> Remove white logo</label><?php endif ?>
        <?php field('Logo size', 'logosize', $s['logosize'], 'range', 'min="24" max="96"'); field('Website name', 'name', $s['name']); field('Browser tab title', 'tab', $s['tab']); ?>
        <label class="wa-check"><input type="checkbox" name="showname" <?= $s['showname'] ? 'checked' : '' ?>> Show name beside logo</label>
        <label class="wa-check"><input type="checkbox" name="nologo"> Remove logo</label>
      <?php acc_end(); acc('fa-tint', 'Colors', 'Main and accent colors');
        echo '<div class="wa-colors">'; field('Main color', 'navy', $s['navy'], 'color'); field('Accent color', 'sun', $s['sun'], 'color'); echo '</div>'; ?>
        <label class="wa-check"><input type="checkbox" name="oldlook"> Restore original colors and icon</label>
      <?php acc_end(); acc('fa-header', 'Hero', 'Headline and subtitle');
        field('Hero title', 'title', $s['title']); field('Highlighted words', 'highlight', $s['highlight'], 'text', '', 'Must appear inside the hero title. They get the yellow brush underline.'); area('Hero subtitle', 'sub', $s['sub'], 3); acc_end();
      acc('fa-film', 'Hero background', 'Cover image or looping video');
        $hT = $s['hero_type'] ?? 'default'; $hM = $s['hero_media'] ?? '';
        $rg = function (string $lbl, string $n, int $lo, int $hi, int $d, string $u) use ($s) { $v = is_numeric($s[$n] ?? '') ? (int) $s[$n] : $d;
            echo '<label class="wa-field wa-range"><span>' . e($lbl) . ' <em data-out="' . $n . '" data-u="' . $u . '">' . $v . $u . '</em></span><input type="range" name="' . $n . '" min="' . $lo . '" max="' . $hi . '" value="' . $v . '"></label>'; };
        echo '<div class="wa-lbl">Cover type</div><div class="wa-seg" id="heroType">';
        foreach (['default' => 'Default art', 'image' => 'Image', 'video' => 'Video'] as $k => $l) echo '<label><input type="radio" name="hero_type" value="' . $k . '" ' . ($hT === $k ? 'checked' : '') . '><span>' . $l . '</span></label>';
        echo '</div>';
        echo '<label class="wa-field"><span>Upload cover</span><input class="wa-input" type="file" id="heroFile" name="hero_file" accept="image/*,video/mp4,video/webm"><small>Photo: JPG, PNG or WEBP (up to 8 MB). Video: MP4 (H.264) or WEBM, up to 60 MB. Videos play silently and loop automatically.</small></label>';
        if ($hM) echo '<p class="wa-note" id="heroCur">Current cover: ' . e(basename($hM)) . '</p><label class="wa-check"><input type="checkbox" name="hero_nomedia"> Remove cover and use the default art</label>';
        echo '<div class="wa-lbl">Adjust</div>';
        $rg('Overlay darkness', 'hero_overlay', 0, 90, 70, '%'); $rg('Focus left / right', 'hero_x', 0, 100, 50, '%'); $rg('Focus up / down', 'hero_y', 0, 100, 78, '%'); $rg('Hero height', 'hero_height', 320, 900, 640, 'px');
        $dm = $s['hero_dim'] ?? 'side';
        echo '<label class="wa-field"><span>Overlay style</span><select class="wa-input" name="hero_dim"><option value="side" ' . ($dm === 'side' ? 'selected' : '') . '>Darker on the text side</option><option value="full" ' . ($dm === 'full' ? 'selected' : '') . '>Even across the whole cover</option></select></label>';
      acc_end();
      acc('fa-briefcase', 'Services', 'The three "What we do" cards');
        field('Heading', 'svc_title', $s['svc_title']); area('Intro', 'svc_sub', $s['svc_sub'], 2);
        area('Services', 'services', $s['services'], 7, '', 'One service per line: Title | Description | Link text'); acc_end();
      acc('fa-comments-o', 'Client experiences', 'Featured result and reviews intro');
        field('Featured result', 'case_metric', $s['case_metric']); area('Featured quote', 'case_quote', $s['case_quote'], 3); field('Featured customer', 'case_by', $s['case_by']);
        echo '<label class="wa-field"><span>Customer proof image (for example a bill comparison)</span><input class="wa-input" type="file" name="caseimg" accept="image/*"></label>';
        echo '<label class="wa-check"><input type="checkbox" name="nocase"> Remove proof image</label>';
        field('Reviews intro', 'reviews', $s['reviews']); acc_end();
      acc('fa-file-text-o', 'Page sections', 'About, installations, battery promo');
        area('About', 'about', $s['about'], 3); field('Installations intro', 'projects', $s['projects']);
        area('Battery promo', 'promo', $s['promo'], 3, '', '{price} shows the add-on price.'); field('Add-on battery price', 'addon', $s['addon'], 'number'); acc_end();
      acc('fa-question-circle', 'FAQ', 'Questions and answers');
        area('Questions', 'faq', $s['faq'], 10, '', 'One per line: Question | Answer'); acc_end();
      acc('fa-phone', 'Contact & footer', 'Phone, email, address, hours');
        field('Contact banner heading', 'cta_title', $s['cta_title']); field('Service areas', 'areas', $s['areas']); field('Phone', 'phone', $s['phone']); field('Email', 'email', $s['email']);
        field('Address', 'address', $s['address']); field('Business hours', 'hours', $s['hours']); area('Footer bio', 'bio', $s['bio'], 3); field('Footer tagline', 'tagline', $s['tagline']); acc_end(); ?>
      <button class="wa-btn orange block" style="margin-top:12px">Save Changes</button>
    </aside>
  </div>
  </form>

<?php elseif ($tab === 'photos'):
    $gal = rows('SELECT * FROM site_photos WHERE package_id IS NULL ORDER BY id DESC');
    $places = array_values(array_unique(array_filter(array_column($gal, 'place')))); sort($places); ?>
  <div class="wa-toolbar">
    <div class="wa-search"><i class="fa fa-search"></i><input type="search" id="waSearch" placeholder="Search photos" aria-label="Search photos"></div>
    <select class="wa-select" id="waGroup" aria-label="Filter by area"><option value="">All areas</option><?php foreach ($places as $pl): ?><option value="<?= e($pl) ?>"><?= e($pl) ?></option><?php endforeach ?></select>
    <span class="grow"></span>
    <button type="button" class="wa-btn dark" data-open="up"><i class="fa fa-plus"></i> Upload photos</button>
  </div>
  <div class="wa-tabs"><button type="button" class="on" data-tab="all">All Photos <i>(<?= count($gal) ?>)</i></button></div>
  <div class="wa-split">
    <div>
      <?php open_form('removephotos', 0, 'id="bulkForm"'); ?>
        <div class="wa-grid" id="waGrid">
        <?php foreach ($gal as $g): ?>
          <article class="wa-card wa-photo" tabindex="0" data-open="ph-<?= (int) $g['id'] ?>" data-state="all" data-group="<?= e($g['place']) ?>" data-q="<?= e($g['place'] . ' ' . $g['caption']) ?>">
            <label class="wa-pick" title="Select to delete" onclick="event.stopPropagation()"><input type="checkbox" name="remove[]" value="<?= (int) $g['id'] ?>"><span><i class="fa fa-check"></i></span></label>
            <div class="wa-thumbbox"><img src="<?= e($g['path']) ?>" alt="" loading="lazy"></div>
            <h4><?= e($g['place']) ?></h4>
            <div class="wa-code"><i class="fa fa-camera"></i> <?= e($g['caption'] ?: 'No caption') ?></div>
          </article>
        <?php endforeach ?>
          <article class="wa-card wa-card-add" tabindex="0" data-open="up" data-keep><i class="fa fa-plus-circle"></i> Upload photos</article>
        </div>
        <div class="wa-empty" id="waEmpty"><i class="fa fa-search"></i><br>No photos match your search.</div>
        <div class="wa-bulk" id="waBulk" hidden><span><b id="waPicked">0</b> selected</span><button class="wa-btn" onclick="return confirm('Delete the ticked photos?')"><i class="fa fa-trash"></i> Delete ticked photos</button></div>
      </form>
    </div>
    <div>
      <?php foreach ($gal as $g): panel_head('ph-' . (int) $g['id'], 'Edit Installation Photo'); open_form('editphoto', $g['id'], 'class="wa-pf"'); ?>
        <div class="wa-panel-body">
          <div class="wa-hero"><div class="wa-hero-main tall"><img src="<?= e($g['path']) ?>" alt=""></div></div>
          <?php field('Area or location', 'place', $g['place'], 'text', 'required'); field('Caption', 'caption', $g['caption']); drop_zone('photo', 'Replace this photo (optional)', false); ?>
        </div>
        <div class="wa-panel-foot">
          <button class="wa-btn orange block">Save Changes</button>
          <button class="wa-btn danger block wa-sq" form="delph-<?= (int) $g['id'] ?>" title="Delete photo" aria-label="Delete photo" onclick="return confirm('Delete this photo?')"><i class="fa fa-trash"></i></button>
        </div>
      </form>
      <?php open_form('removephotos', 0, 'id="delph-' . (int) $g['id'] . '"'); echo '<input type="hidden" name="remove[]" value="' . (int) $g['id'] . '"></form></aside>'; endforeach ?>
      <?php panel_head('up', 'Upload Photos'); open_form('photos', 0, 'class="wa-pf"'); ?>
        <div class="wa-panel-body">
          <?php field('Area or location', 'place', '', 'text', 'required'); field('Caption', 'caption'); drop_zone('photos[]', 'Choose photos or drop them here', true, true); ?>
        </div>
        <div class="wa-panel-foot"><button class="wa-btn orange block"><i class="fa fa-upload"></i> Upload</button></div>
      </form></aside>
    </div>
  </div>

<?php elseif ($tab === 'reviews'):
    $revs = rows('SELECT * FROM site_reviews ORDER BY id DESC');
    $pub = count(array_filter($revs, fn($r) => $r['status'] === 'Published')); ?>
  <div class="wa-toolbar">
    <div class="wa-search"><i class="fa fa-search"></i><input type="search" id="waSearch" placeholder="Search reviews" aria-label="Search reviews"></div>
    <span class="grow"></span>
    <button type="button" class="wa-btn dark" data-open="rv"><i class="fa fa-plus"></i> Add review</button>
  </div>
  <div class="wa-tabs">
    <button type="button" class="on" data-tab="all">All Reviews <i>(<?= count($revs) ?>)</i></button>
    <button type="button" data-tab="published">Published <i>(<?= $pub ?>)</i></button>
    <button type="button" data-tab="pending">Pending <i>(<?= count($revs) - $pub ?>)</i></button>
  </div>
  <div class="wa-split">
    <div>
      <div class="wa-grid" id="waGrid">
      <?php foreach ($revs as $r): $isPub = $r['status'] === 'Published'; ?>
        <article class="wa-card wa-review" data-state="<?= $isPub ? 'published' : 'pending' ?>" data-q="<?= e($r['name'] . ' ' . $r['place'] . ' ' . $r['review']) ?>">
          <div class="wa-top"><span class="wa-stars"><?= stars_html((int) $r['rating']) ?></span><span class="wa-badge <?= $isPub ? 'green' : 'orange' ?>" style="position:static"><?= e($r['status']) ?></span></div>
          <p><?= e($r['review']) ?></p>
          <?php if ($r['photo']): ?><div class="wa-thumbbox"><img src="<?= e($r['photo']) ?>" alt="" loading="lazy"></div><?php endif ?>
          <div class="wa-who"><span class="wa-av"><?= e(strtoupper(substr($r['name'], 0, 1)) ?: '?') ?></span><span><b><?= e($r['name']) ?></b><small><?= e($r['place']) ?: 'No town given' ?></small></span></div>
          <div class="wa-acts">
            <button type="button" class="wa-btn light sm" data-open="rv<?= (int) $r['id'] ?>"><i class="fa fa-pencil"></i> Edit</button>
            <?php open_form('togglereview', $r['id']); echo '<button class="wa-btn light sm"><i class="fa ' . ($isPub ? 'fa-eye-slash' : 'fa-check') . '"></i> ' . ($isPub ? 'Hide' : 'Approve') . '</button></form>';
            open_form('delreview', $r['id']); echo '<button class="wa-btn danger sm" title="Delete review" aria-label="Delete review" onclick="return confirm(\'Delete this review?\')"><i class="fa fa-trash"></i></button></form>'; ?>
          </div>
        </article>
      <?php endforeach ?>
        <article class="wa-card wa-card-add" tabindex="0" data-open="rv" data-keep><i class="fa fa-plus-circle"></i> Add a customer review</article>
      </div>
      <div class="wa-empty" id="waEmpty"><i class="fa fa-search"></i><br>No reviews match your search.</div>
    </div>
    <div>
      <?php panel_head('rv', 'Add Customer Review'); open_form('addreview', 0, 'class="wa-pf"'); ?>
        <div class="wa-panel-body">
          <?php field('Customer name', 'name', '', 'text', 'required'); field('Town or area', 'place'); field('Stars (1-5)', 'rating', 5, 'number', 'min="1" max="5"'); area('Review', 'review', '', 5, 'required maxlength="600"'); drop_zone('photo', 'Add a photo (optional)', false); ?>
        </div>
        <div class="wa-panel-foot"><button class="wa-btn orange block">Publish review</button></div>
      </form></aside>
      <?php foreach ($revs as $r): panel_head('rv' . (int) $r['id'], 'Edit Review'); open_form('editreview', $r['id'], 'class="wa-pf"'); ?>
        <div class="wa-panel-body">
          <?php field('Customer name', 'name', $r['name'], 'text', 'required maxlength="100"'); field('Town or area', 'place', $r['place'], 'text', 'maxlength="100"'); field('Stars (1-5)', 'rating', $r['rating'], 'number', 'min="1" max="5" required'); area('Review', 'review', $r['review'], 5, 'required maxlength="600"'); ?>
          <?php if ($r['photo']): ?>
          <div class="wa-thumbbox"><img src="<?= e($r['photo']) ?>" alt="Photo from <?= e($r['name']) ?>" loading="lazy"></div>
          <label style="font-weight:400"><input type="checkbox" name="nophoto"> Remove this photo</label>
          <?php endif ?>
          <?php drop_zone('photo', $r['photo'] ? 'Replace the photo' : 'Add a photo', false); ?>
        </div>
        <div class="wa-panel-foot"><button class="wa-btn orange block">Save changes</button></div>
      </form></aside>
      <?php endforeach ?>
    </div>
  </div>
<?php endif ?>
</div>

<script>
(function () {
  var root = document.getElementById('wa'); if (!root) return;
  var grid = document.getElementById('waGrid');
  function $all(s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); }

  /* ---- side panel ---- */
  function closePanels(keepHash) {
    $all('.wa-panel').forEach(function (p) { p.hidden = true; });
    $all('.wa-card.sel').forEach(function (c) { c.classList.remove('sel'); });
    root.classList.remove('has-panel');
    if (!keepHash && history.replaceState) history.replaceState(null, '', location.pathname + location.search);
  }
  function openPanel(id) {
    var p = document.getElementById(id); if (!p) return;
    closePanels(true); p.hidden = false; root.classList.add('has-panel');
    $all('.wa-card[data-open="' + id + '"]').forEach(function (c) { if (!c.hasAttribute('data-keep')) c.classList.add('sel'); });
    var b = p.querySelector('.wa-panel-body'); if (b) b.scrollTop = 0;
    if (history.replaceState) history.replaceState(null, '', '#' + id);
  }
  root.addEventListener('click', function (e) {
    var c = e.target.closest('[data-close]'); if (c) { closePanels(); return; }
    var o = e.target.closest('[data-open]');
    if (o && !e.target.closest('a,.wa-pick,input,select,textarea')) { if (o.tagName === 'BUTTON') e.preventDefault(); openPanel(o.getAttribute('data-open')); }
    var th = e.target.closest('.wa-hero-thumbs button');
    if (th) { var h = th.closest('.wa-hero'); h.querySelector('[data-hero]').src = th.dataset.src; $all('button', th.parentNode).forEach(function (b) { b.classList.toggle('on', b === th); }); }
  });
  root.addEventListener('keydown', function (e) {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.wa-card[data-open]')) { e.preventDefault(); openPanel(e.target.getAttribute('data-open')); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanels(); });
  if (location.hash.length > 1 && document.getElementById(location.hash.slice(1))) openPanel(location.hash.slice(1));
  // a required field hidden inside a closed section must open that section so the browser can show the message
  root.addEventListener('invalid', function (e) { var d = e.target.closest('details'); if (d) d.open = true; }, true);

  /* ---- search / tabs / sort (cards only, nothing is submitted) ---- */
  if (grid) {
    var state = 'all', q = '', grp = '';
    var cards = $all('.wa-card[data-q]', grid), empty = document.getElementById('waEmpty');
    function apply() {
      var n = 0;
      cards.forEach(function (c) {
        var ok = (state === 'all' || c.dataset.state === state) && (!grp || c.dataset.group === grp) && (!q || c.dataset.q.toLowerCase().indexOf(q) > -1);
        c.classList.toggle('hide', !ok); if (ok) n++;
      });
      var add = grid.querySelector('.wa-card-add'); if (add) add.classList.toggle('hide', !!q || !!grp || (state !== 'all' && state !== 'shown' && state !== 'published'));
      if (empty) empty.classList.toggle('show', n === 0);
    }
    $all('.wa-tabs button').forEach(function (b) { b.addEventListener('click', function () { $all('.wa-tabs button').forEach(function (x) { x.classList.toggle('on', x === b); }); state = b.dataset.tab; apply(); }); });
    var s = document.getElementById('waSearch'); if (s) s.addEventListener('input', function () { q = s.value.trim().toLowerCase(); apply(); });
    var g = document.getElementById('waGroup'); if (g) g.addEventListener('change', function () { grp = g.value; apply(); });
    var so = document.getElementById('waSort');
    if (so) so.addEventListener('change', function () {
      var k = so.value;
      cards.slice().sort(function (a, b) {
        return k === 'plow' ? a.dataset.price - b.dataset.price : k === 'phigh' ? b.dataset.price - a.dataset.price : k === 'kw' ? a.dataset.kw - b.dataset.kw : a.dataset.order - b.dataset.order;
      }).forEach(function (c, i) { c.style.order = i; });
      var add = grid.querySelector('.wa-card-add'); if (add) add.style.order = 999;
    });
  }

  /* ---- selected photos bar ---- */
  var bulk = document.getElementById('waBulk');
  if (bulk) root.addEventListener('change', function (e) {
    if (!e.target.matches('.wa-pick input')) return;
    e.target.closest('.wa-photo').classList.toggle('picked', e.target.checked);
    var n = $all('.wa-pick input:checked').length; document.getElementById('waPicked').textContent = n; bulk.hidden = n === 0;
  });

  /* ---- upload previews ---- */
  root.addEventListener('change', function (e) {
    var f = e.target; if (!f.matches('input[data-preview]')) return;
    var box = f.closest('.wa-drop').nextElementSibling; if (!box) return; box.innerHTML = '';
    Array.prototype.slice.call(f.files).slice(0, 8).forEach(function (file) { var i = document.createElement('img'); i.src = URL.createObjectURL(file); box.appendChild(i); });
  });
})();
</script>

<?php if ($tab === 'content'): ?>
<script>window.SITE_BUILDER = {heroMedia: <?= json_encode((string) ($s['hero_media'] ?? '')) ?>, defaults: <?= json_encode(array_map(fn($d) => [$d[1], $d[2]], SITE_SECTIONS)) ?>,
  page: <?= json_encode($curPage) ?>, pages: <?= json_encode(array_map(fn($pg) => ['label' => $pg[0], 'url' => $pg[1]], SITE_PAGES)) ?>,
  layouts: <?= json_encode(array_combine(array_keys(SITE_PAGES), array_map(fn($pid) => layout_get($s, $pid) ?? layout_clean([], $pid), array_keys(SITE_PAGES))), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>,
  oldLogo: <?= json_encode($logoNow) ?> };</script>
<script src="custom/js/site-builder.js?v=2"></script>
<?php endif;
require_once 'includes/footer.php';
