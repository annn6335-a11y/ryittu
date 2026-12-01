<?php
$escape = static function ($value): string {
	return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$csrf = $escape($_SESSION['csrf_token'] ?? '');
$isAuthenticated = (bool) ($_SESSION['admin_authenticated'] ?? false);
if (!$isAuthenticated):
?>
<!doctype html>
<html lang="th">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>เข้าสู่ระบบแอดมิน | VELORIA</title>
	<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-login-page">
	<main class="login-card">
		<a class="login-brand" href="?">VELORIA <small>ADMIN</small></a>
		<h1>เข้าสู่ระบบหลังบ้าน</h1>
		<p>จัดการสินค้าและคำสั่งซื้อของร้านค้า</p>
		<?php if ($error !== ''): ?><div class="admin-alert admin-alert-error" role="alert"><?= $escape($error) ?></div><?php endif; ?>
		<form method="post" action="?page=admin">
			<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
			<input type="hidden" name="admin_action" value="login">
			<label>ชื่อผู้ใช้
				<input type="text" name="username" autocomplete="username" required>
			</label>
			<button class="admin-button admin-button-primary" type="submit">เข้าสู่ระบบ</button>
		</form>
		<a class="login-back" href="?">กลับไปหน้าร้าน</a>
	</main>
</body>
</html>
<?php
	return;
endif;
?>
<!doctype html>
<html lang="th">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="csrf-token" content="<?= $csrf ?>">
	<title><?= $escape($pageTitle) ?> | VELORIA Admin</title>
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Noto+Serif+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="assets/css/admin.css">
</head>
<body class="admin-page">
	<div class="admin-shell">
		<aside class="admin-sidebar">
			<a class="admin-brand" href="?page=admin"><span>VELORIA</span><small>FRAGRANCE HOUSE</small></a>
			<p class="sidebar-caption">จัดการร้านค้า</p>
			<nav aria-label="เมนูผู้ดูแลระบบ">
				<a class="<?= $section === 'overview' ? 'is-active' : '' ?>" href="?page=admin"><span>▦</span> ภาพรวม</a>
				<a class="<?= in_array($section, ['products', 'product-form'], true) ? 'is-active' : '' ?>" href="?page=admin&amp;section=products"><span>◇</span> สินค้า</a>
				<a class="<?= $section === 'orders' ? 'is-active' : '' ?>" href="?page=admin&amp;section=orders"><span>▤</span> คำสั่งซื้อ</a>
			</nav>
			<div class="sidebar-bottom">
				<a href="?">← กลับไปหน้าร้าน</a>
				<form method="post" action="?page=admin">
					<input type="hidden" name="csrf_token" value="<?= $csrf ?>">
					<input type="hidden" name="admin_action" value="logout">
					<button type="submit">ออกจากระบบ</button>
				</form>
			</div>
		</aside>

		<main class="admin-main">
			<header class="admin-topbar">
				<div><p>VELORIA / ADMIN</p><h1><?= $escape($pageTitle) ?></h1></div>
				<span class="admin-user"><span aria-hidden="true">●</span> ผู้ดูแลระบบ</span>
				<form class="topbar-logout" method="post" action="?page=admin">
					<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="admin_action" value="logout">
					<button class="admin-button admin-button-muted" type="submit">ออกจากระบบ</button>
				</form>
			</header>

			<?php if ($flash !== null): ?>
				<div class="admin-alert admin-alert-<?= $escape($flash['type']) ?>" role="status"><?= $escape($flash['message']) ?></div>
			<?php endif; ?>
			<?php if ($error !== ''): ?>
				<div class="admin-alert admin-alert-error" role="alert"><?= $escape($error) ?></div>
			<?php endif; ?>

			<?php if ($section === 'overview'): ?>
				<section class="metric-grid" aria-label="สรุปภาพรวมร้านค้า">
					<article class="metric-card"><span class="metric-icon">฿</span><p>ยอดขายรวม</p><strong>฿<?= number_format($metrics['revenue']) ?></strong><small>ไม่รวมคำสั่งซื้อที่ยกเลิก</small></article>
					<article class="metric-card"><span class="metric-icon">▤</span><p>คำสั่งซื้อทั้งหมด</p><strong><?= number_format($metrics['orders']) ?></strong><small>รายการ</small></article>
					<article class="metric-card"><span class="metric-icon">◷</span><p>รอจัดส่ง</p><strong><?= number_format($metrics['pending']) ?></strong><small>รายการ</small></article>
					<article class="metric-card"><span class="metric-icon">◇</span><p>สินค้าในร้าน</p><strong><?= number_format($metrics['products']) ?></strong><small>รายการ</small></article>
				</section>
				<section class="admin-panel">
					<div class="panel-heading"><div><p class="panel-eyebrow">LATEST ACTIVITY</p><h2>คำสั่งซื้อล่าสุด</h2></div><a class="admin-text-link" href="?page=admin&amp;section=orders">ดูคำสั่งซื้อทั้งหมด →</a></div>
					<div class="table-scroll">
						<table class="admin-table">
							<thead><tr><th>เลขที่คำสั่งซื้อ</th><th>ลูกค้า</th><th>วันที่สั่ง</th><th>ยอดรวม</th><th>สถานะ</th></tr></thead>
							<tbody>
								<?php if ($orders === []): ?>
									<tr><td class="table-empty" colspan="5">ยังไม่มีคำสั่งซื้อ</td></tr>
								<?php else: foreach (array_slice(array_reverse($orders), 0, 6) as $order): ?>
									<tr>
										<td><strong><?= $escape($order['number'] ?? '') ?></strong></td>
										<td><?= $escape($order['address']['name'] ?? '') ?><small><?= $escape($order['address']['phone'] ?? '') ?></small></td>
										<td><?= $escape(isset($order['created_at']) ? date('d/m/Y H:i', strtotime($order['created_at'])) : '-') ?></td>
										<td>฿<?= number_format((int) ($order['total'] ?? 0)) ?></td>
										<td><span class="status-chip status-<?= $escape($order['status'] ?? 'pending') ?>"><?= $escape($statusLabels[$order['status'] ?? 'pending'] ?? 'รอตรวจสอบ') ?></span></td>
									</tr>
								<?php endforeach; endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php elseif ($section === 'products'): ?>
				<section class="admin-panel">
					<div class="panel-heading"><div><p class="panel-eyebrow">CATALOG</p><h2>รายการสินค้าทั้งหมด <span class="heading-count"><?= count($products) ?></span></h2></div><a class="admin-button admin-button-primary" href="?page=admin&amp;section=product-form">＋ เพิ่มสินค้า</a></div>
					<div class="table-scroll">
						<table class="admin-table product-table">
							<thead><tr><th>สินค้า</th><th>หมวดหมู่</th><th>ราคา</th><th>สต็อก</th><th>จัดการ</th></tr></thead>
							<tbody>
								<?php if ($products === []): ?>
									<tr><td class="table-empty" colspan="5">ยังไม่มีสินค้าในร้าน</td></tr>
								<?php else: foreach ($products as $product): ?>
									<tr>
										<td><div class="table-product"><img src="<?= $escape($product['image']) ?>" alt=""><span><strong><?= $escape($product['name']) ?></strong><small><?= $escape($product['description']) ?></small></span></div></td>
										<td><?= $escape($product['category']) ?></td>
										<td>฿<?= number_format((int) $product['price']) ?></td>
										<td><span class="<?= (int) $product['stock'] <= 5 ? 'stock-low' : '' ?>"><?= number_format((int) $product['stock']) ?></span></td>
										<td><div class="table-actions">
											<a class="action-link" href="?page=admin&amp;section=product-form&amp;id=<?= rawurlencode($product['id']) ?>">แก้ไข</a>
											<form method="post" action="?page=admin" onsubmit="return confirm('ยืนยันลบสินค้านี้ออกจากหน้าร้าน?')">
												<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="admin_action" value="delete_product"><input type="hidden" name="id" value="<?= $escape($product['id']) ?>">
												<button class="action-link action-danger" type="submit">ลบ</button>
											</form>
										</div></td>
									</tr>
								<?php endforeach; endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php elseif ($section === 'product-form'): ?>
				<?php
				$formProduct = $editingProduct ?? [];
				$formValue = static function (string $field) use ($formProduct): string {
					return htmlspecialchars((string) ($_POST[$field] ?? $formProduct[$field] ?? ''), ENT_QUOTES, 'UTF-8');
				};
				?>
				<section class="admin-panel product-edit-panel">
					<div class="panel-heading"><div><p class="panel-eyebrow">PRODUCT DETAILS</p><h2><?= $editingProduct === null ? 'ข้อมูลสินค้าใหม่' : 'แก้ไขข้อมูลสินค้า' ?></h2></div><a class="admin-text-link" href="?page=admin&amp;section=products">← กลับไปรายการสินค้า</a></div>
					<form class="product-form" method="post" action="?page=admin&amp;section=product-form<?= $editingProduct === null ? '' : '&amp;id=' . rawurlencode($editingProduct['id']) ?>" enctype="multipart/form-data">
						<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="admin_action" value="save_product"><input type="hidden" name="id" value="<?= $escape($editingProduct['id'] ?? '') ?>">
						<div class="form-grid">
							<label class="form-span-2">ชื่อสินค้า<input name="name" required maxlength="150" value="<?= $formValue('name') ?>"></label>
							<label>หมวดหมู่<select name="category" required>
								<option value="น้ำหอม" <?= $formValue('category') === 'น้ำหอม' || ($formValue('category') === '' && ($formProduct['category'] ?? '') === 'น้ำหอม') ? 'selected' : '' ?>>น้ำหอม</option>
								<option value="ชุดและเสื้อ" <?= $formValue('category') === 'ชุดและเสื้อ' || ($formValue('category') === '' && ($formProduct['category'] ?? '') === 'ชุดและเสื้อ') ? 'selected' : '' ?>>ชุดและเสื้อ</option>
								<option value="แพ็คของขวัญ" <?= $formValue('category') === 'แพ็คของขวัญ' || ($formValue('category') === '' && ($formProduct['category'] ?? '') === 'แพ็คของขวัญ') ? 'selected' : '' ?>>แพ็คของขวัญ</option>
							</select></label>
							<label>ราคา (บาท)<input name="price" type="number" min="1" max="999999999" step="1" required value="<?= $formValue('price') ?>"></label>
							<label>จำนวนสต็อก<input name="stock" type="number" min="0" max="999999" step="1" required value="<?= $formValue('stock') ?>"></label>
							<label class="form-span-2">รายละเอียดสินค้า<textarea name="description" rows="4" maxlength="2000" required><?= $formValue('description') ?></textarea></label>
							<label class="form-span-2">ลิงก์รูปภาพ <span class="input-hint">ไม่บังคับ ใช้ลิงก์ http(s) หรือเลือกอัปโหลดไฟล์ หากไม่ระบุจะใช้ภาพตัวอย่าง</span><input name="image_url" type="url" placeholder="https://example.com/product.jpg" value="<?= preg_match('/^https?:\/\//i', $formValue('image')) ? $formValue('image') : '' ?>"></label>
							<label class="form-span-2">อัปโหลดรูปภาพ<input name="image_upload" type="file" accept="image/jpeg,image/png,image/webp,image/gif"><span class="input-hint">ไม่บังคับ รองรับ JPG, PNG, WEBP, GIF ขนาดไม่เกิน 5 MB</span></label>
						</div>
						<div class="form-actions"><a class="admin-button admin-button-muted" href="?page=admin&amp;section=products">ยกเลิก</a><button class="admin-button admin-button-primary" type="submit">บันทึกสินค้า</button></div>
					</form>
				</section>
			<?php elseif ($section === 'orders'): ?>
				<section class="admin-panel">
					<div class="panel-heading"><div><p class="panel-eyebrow">CUSTOMER ORDERS</p><h2>คำสั่งซื้อ <span class="heading-count"><?= count($filteredOrders) ?></span></h2></div></div>
					<form class="order-filters" method="get" action="">
						<input type="hidden" name="page" value="admin"><input type="hidden" name="section" value="orders">
						<label class="search-field"><span aria-hidden="true">⌕</span><input name="q" value="<?= $escape($query) ?>" placeholder="ค้นหาชื่อลูกค้าหรือเลขออเดอร์"></label>
						<select name="status" aria-label="กรองตามสถานะ">
							<option value="">ทุกสถานะ</option>
							<?php foreach ($statusLabels as $key => $label): ?><option value="<?= $escape($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?>
						</select>
						<button class="admin-button admin-button-muted" type="submit">ค้นหา</button>
					</form>
					<div class="order-list">
						<?php if ($filteredOrders === []): ?>
							<p class="table-empty">ไม่พบคำสั่งซื้อที่ตรงกับเงื่อนไข</p>
						<?php else: foreach ($filteredOrders as $order): ?>
							<article class="order-card">
								<header class="order-card-header">
									<div><p class="panel-eyebrow">ORDER</p><h3><?= $escape($order['number'] ?? '') ?></h3><small><?= $escape(isset($order['created_at']) ? date('d/m/Y H:i', strtotime($order['created_at'])) : '-') ?></small></div>
									<span class="status-chip status-<?= $escape($order['status'] ?? 'pending') ?>"><?= $escape($statusLabels[$order['status'] ?? 'pending'] ?? 'รอตรวจสอบ') ?></span>
								</header>
								<div class="order-details-grid">
									<div><h4>ข้อมูลลูกค้า</h4><p><strong><?= $escape($order['address']['name'] ?? '') ?></strong><br><?= $escape($order['address']['phone'] ?? '') ?></p></div>
									<div><h4>ที่อยู่จัดส่ง</h4><p><?= $escape($order['address']['address_line'] ?? '') ?><br><?= $escape($order['address']['subdistrict'] ?? '') ?> <?= $escape($order['address']['district'] ?? '') ?> <?= $escape($order['address']['province'] ?? '') ?> <?= $escape($order['address']['postal_code'] ?? '') ?></p></div>
									<div><h4>รายการสินค้า</h4><ul class="order-item-list"><?php foreach ($order['items'] ?? [] as $item): ?><li><?= $escape($item['name']) ?> × <?= number_format((int) $item['quantity']) ?> <strong>฿<?= number_format((int) $item['line_total']) ?></strong></li><?php endforeach; ?></ul><p class="order-total">ยอดรวม <strong>฿<?= number_format((int) ($order['total'] ?? 0)) ?></strong></p></div>
								</div>
								<form class="order-update-form" method="post" action="?page=admin&amp;section=orders">
									<input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="admin_action" value="update_order"><input type="hidden" name="order_number" value="<?= $escape($order['number'] ?? '') ?>">
									<label>สถานะ<select name="status"><?php foreach ($statusLabels as $key => $label): ?><option value="<?= $escape($key) ?>" <?= ($order['status'] ?? 'pending') === $key ? 'selected' : '' ?>><?= $escape($label) ?></option><?php endforeach; ?></select></label>
									<label>เลขพัสดุ<input name="tracking_number" maxlength="100" value="<?= $escape($order['tracking_number'] ?? '') ?>" placeholder="กรอกเลข Tracking"></label>
									<button class="admin-button admin-button-primary" type="submit">บันทึก</button>
								</form>
							</article>
						<?php endforeach; endif; ?>
					</div>
				</section>
			<?php endif; ?>
		</main>
	</div>
</body>
</html>