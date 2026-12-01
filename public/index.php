<?php
require_once dirname(__DIR__) . '/app/Repositories/StoreRepository.php';
$allProducts = StoreRepository::products();
$products = [];
foreach ($allProducts as $product) {
	if (!is_array($product) || !isset($product['id'], $product['name'], $product['price'], $product['image'], $product['category'], $product['stock'])) {
		throw new RuntimeException('ข้อมูลสินค้าใน storage/data/products.json ไม่ครบถ้วน');
	}
	$products[$product['id']] = $product;
}
$perfumes = array_values(array_filter($allProducts, static function (array $product): bool {
	return $product['category'] === 'น้ำหอม';
}));
$giftSets = array_values(array_filter($allProducts, static function (array $product): bool {
	return $product['category'] === 'ชุดและเสื้อ';
}));
$giftPacks = array_values(array_filter($allProducts, static function (array $product): bool {
	return $product['category'] === 'แพ็คของขวัญ';
}));

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_set_cookie_params([
		'httponly' => true,
		'samesite' => 'Lax',
		'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
	]);
	session_start();
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
	$_SESSION['cart'] = [];
}
if (!isset($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$page = $_GET['page'] ?? 'home';
if (!in_array($page, ['home', 'cart', 'checkout', 'admin', 'login', 'register', 'logout'], true)) {
	$page = 'home';
}

require_once dirname(__DIR__) . '/app/Controllers/Storefront/AuthController.php';
$authState = StorefrontAuthController::handle($page);
$customer = Auth::customer();

if (($page === 'home') && isset($_GET['product'])) {
	$productId = (string) $_GET['product'];
	if (isset($products[$productId])) {
		$selectedProduct = $products[$productId];
	}
}

if ($page === 'admin') {
	require_once dirname(__DIR__) . '/app/Controllers/Admin/DashboardController.php';
	AdminDashboardController::run($products);
	exit;
}

$getCartSummary = static function (array $cart) use ($products): array {
	$items = [];
	$total = 0;
	$count = 0;
	foreach ($cart as $productId => $quantity) {
		if (!isset($products[$productId]) || !is_int($quantity) || $quantity < 1) {
			continue;
		}
		$product = $products[$productId];
		$lineTotal = $product['price'] * $quantity;
		$items[] = [
			'id' => $productId,
			'name' => $product['name'],
			'price' => $product['price'],
			'image' => $product['image'],
			'stock' => $product['stock'],
			'quantity' => $quantity,
			'line_total' => $lineTotal,
		];
		$total += $lineTotal;
		$count += $quantity;
	}
	return ['items' => $items, 'total' => $total, 'count' => $count];
};

$sendJson = static function (array $data, int $status = 200): void {
	http_response_code($status);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
};

if (($_GET['action'] ?? '') === 'cart-data') {
	if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
		$sendJson(['error' => 'ไม่สามารถเรียกดูตะกร้าด้วยวิธีนี้ได้'], 405);
	}
	$sendJson($getCartSummary($_SESSION['cart']));
}

if (($_GET['action'] ?? '') === 'cart') {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		$sendJson(['error' => 'ไม่สามารถแก้ไขตะกร้าด้วยวิธีนี้ได้'], 405);
	}
	if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
		$sendJson(['error' => 'คำขอหมดอายุ กรุณาลองใหม่อีกครั้ง'], 403);
	}

	$operation = $_POST['operation'] ?? '';
	$productId = (string) ($_POST['product_id'] ?? '');
	if ($operation === 'clear') {
		$_SESSION['cart'] = [];
	} elseif (!isset($products[$productId])) {
		$sendJson(['error' => 'ไม่พบสินค้าที่เลือก'], 422);
	} elseif ($operation === 'add') {
		$currentQuantity = (int) ($_SESSION['cart'][$productId] ?? 0);
		if ($currentQuantity >= min(99, (int) $products[$productId]['stock'])) {
			$sendJson(['error' => 'สินค้าในสต็อกไม่เพียงพอ'], 422);
		}
		$_SESSION['cart'][$productId] = $currentQuantity + 1;
	} elseif ($operation === 'update') {
		$quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
		if ($quantity === false || $quantity < 0 || $quantity > min(99, (int) $products[$productId]['stock'])) {
			$sendJson(['error' => 'จำนวนสินค้าที่ระบุไม่ถูกต้อง'], 422);
		}
		if ($quantity === 0) {
			unset($_SESSION['cart'][$productId]);
		} else {
			$_SESSION['cart'][$productId] = $quantity;
		}
	} elseif ($operation === 'remove') {
		unset($_SESSION['cart'][$productId]);
	} else {
		$sendJson(['error' => 'ไม่รู้จักคำสั่งแก้ไขตะกร้า'], 422);
	}

	$summary = $getCartSummary($_SESSION['cart']);
	if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
		$sendJson($summary);
	}
	header('Location: ?page=cart', true, 303);
	exit;
}

$checkoutValues = [
	'name' => '',
	'phone' => '',
	'address_line' => '',
	'subdistrict' => '',
	'district' => '',
	'province' => '',
	'postal_code' => '',
];
$checkoutErrors = [];
$successOrder = null;

if ($page === 'checkout' && isset($_SESSION['checkout_success'])) {
	$successOrder = $_SESSION['checkout_success'];
	unset($_SESSION['checkout_success']);
}

if ($page === 'checkout' && $_SERVER['REQUEST_METHOD'] === 'POST' && $successOrder === null) {
	if (!hash_equals($_SESSION['csrf_token'], (string) ($_POST['csrf_token'] ?? ''))) {
		$checkoutErrors['form'] = 'คำขอหมดอายุ กรุณาลองยืนยันคำสั่งซื้ออีกครั้ง';
	} else {
		foreach ($checkoutValues as $field => $_) {
			$checkoutValues[$field] = trim((string) ($_POST[$field] ?? ''));
			if ($checkoutValues[$field] === '') {
				$checkoutErrors[$field] = 'กรุณากรอกข้อมูลนี้';
			}
		}
		$phoneDigits = preg_replace('/\D+/', '', $checkoutValues['phone']);
		if ($checkoutValues['phone'] !== '' && (!preg_match('/^[0-9\s()+-]+$/', $checkoutValues['phone']) || strlen($phoneDigits) < 9 || strlen($phoneDigits) > 10)) {
			$checkoutErrors['phone'] = 'กรุณากรอกเบอร์โทรศัพท์ 9-10 หลัก';
		}
		if ($checkoutValues['postal_code'] !== '' && !preg_match('/^\d{5}$/', $checkoutValues['postal_code'])) {
			$checkoutErrors['postal_code'] = 'กรุณากรอกรหัสไปรษณีย์ 5 หลัก';
		}
		if ($getCartSummary($_SESSION['cart'])['count'] === 0) {
			$checkoutErrors['form'] = 'ไม่พบสินค้าในตะกร้า กรุณาเลือกสินค้าก่อนสั่งซื้อ';
		}

		if ($checkoutErrors === []) {
			$summary = $getCartSummary($_SESSION['cart']);
			$updatedProducts = $allProducts;
			foreach ($summary['items'] as $item) {
				if ((int) $products[$item['id']]['stock'] < $item['quantity']) {
					$checkoutErrors['form'] = 'สินค้าบางรายการมีสต็อกไม่เพียงพอ กรุณาตรวจสอบตะกร้าอีกครั้ง';
					break;
				}
				foreach ($updatedProducts as &$product) {
					if ($product['id'] === $item['id']) {
						$product['stock'] -= $item['quantity'];
						break;
					}
				}
				unset($product);
			}

			if ($checkoutErrors === []) {
				$orderNumber = 'VL' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
				$orderItems = array_map(static function (array $item): array {
					unset($item['stock']);
					return $item;
				}, $summary['items']);
				$order = [
					'number' => $orderNumber,
					'created_at' => date(DATE_ATOM),
					'items' => $orderItems,
					'total' => $summary['total'],
					'address' => $checkoutValues,
					'status' => 'pending',
					'tracking_number' => '',
				];
				$orders = StoreRepository::orders();
				$orders[] = $order;
				$productsSaved = false;
				try {
					StoreRepository::saveProducts($updatedProducts);
					$productsSaved = true;
					StoreRepository::saveOrders($orders);
				} catch (RuntimeException $exception) {
					if ($productsSaved) {
						try {
							StoreRepository::saveProducts($allProducts);
						} catch (RuntimeException $rollbackException) {
							$checkoutErrors['form'] = 'บันทึกคำสั่งซื้อไม่สำเร็จ และไม่สามารถคืนค่าสต็อกได้: ' . $rollbackException->getMessage();
						}
					}
					if ($checkoutErrors === []) {
						$checkoutErrors['form'] = 'ไม่สามารถบันทึกคำสั่งซื้อได้: ' . $exception->getMessage();
					}
				}
				if ($checkoutErrors === []) {
					$_SESSION['checkout_success'] = [
						'number' => $order['number'],
						'created_at' => date('d/m/Y H:i'),
						'items' => $orderItems,
						'total' => $summary['total'],
						'address' => $checkoutValues,
					];
					$_SESSION['cart'] = [];
					header('Location: ?page=checkout', true, 303);
					exit;
				}
			}
		}
	}
}

$cartSummary = $getCartSummary($_SESSION['cart']);
if ($page === 'checkout' && $successOrder === null && $cartSummary['count'] === 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Location: ?page=cart', true, 303);
	exit;
}
?>
<!doctype html>
<html lang="th">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="description" content="ค้นพบน้ำหอม VELORIA กลิ่นหอมที่ถ่ายทอดตัวตน ผ่านแรงบันดาลใจจากธรรมชาติและศิลปะการปรุงกลิ่น">
	<meta name="theme-color" content="#9b2029">
	<meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
	<title><?= $page === 'login' ? 'เข้าสู่ระบบ | VELORIA' : ($page === 'register' ? 'สมัครสมาชิก | VELORIA' : 'VELORIA | Fragrance, Felt') ?></title>
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=DM+Sans:wght@400;500;600;700&family=Noto+Serif+Thai:wght@400;500;600;700&family=Playfair+Display:wght@400;500;600&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="assets/css/style.css">
	<link rel="stylesheet" href="assets/css/hero.css">
	<link rel="stylesheet" href="assets/css/auth.css">
</head>
<body>
	<a class="skip-link" href="#main-content">ข้ามไปยังเนื้อหาหลัก</a>

	<header class="site-header" id="home">
		<a class="brand" href="#home" aria-label="VELORIA หน้าหลัก">
			<span class="brand-name">VELORIA</span>
			<span class="brand-caption">FRAGRANCE HOUSE</span>
		</a>

		<button class="cart-trigger" id="cart-trigger" type="button" aria-label="เปิดตะกร้าสินค้า">
			<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.2 10.1a2 2 0 0 0 2 1.6h8.5a2 2 0 0 0 1.9-1.4L21 8H6"></path><circle cx="10" cy="20" r="1"></circle><circle cx="18" cy="20" r="1"></circle></svg>
			<span>ตะกร้า</span>
			<span class="cart-count" id="cart-count" aria-live="polite" <?= $cartSummary['count'] === 0 ? 'hidden' : '' ?>><?= $cartSummary['count'] ?></span>
		</button>

		<button class="menu-toggle" type="button" aria-label="เปิดเมนู" aria-expanded="false" aria-controls="primary-navigation">
			<span></span>
			<span></span>
		</button>

		<nav class="primary-navigation" id="primary-navigation" aria-label="เมนูหลัก">
			<a href="<?= $page === 'home' ? '#perfumes' : '?page=home#perfumes' ?>">น้ำหอม</a>
			<a href="<?= $page === 'home' ? '#collections' : '?page=home#collections' ?>">แพ็คของขวัญ</a>
			<a href="<?= $page === 'home' ? '#gift-sets' : '?page=home#gift-sets' ?>">ชุดและเสื้อ</a>
			<a href="<?= $page === 'home' ? '#brand-story' : '?page=home#brand-story' ?>">เรื่องราวของเรา</a>
			<?php if ($customer === null): ?>
				<a class="account-register-link" href="?page=login">เข้าสู่ระบบ</a>
				<a class="account-register-link account-register-link--primary" href="?page=register">สมัครสมาชิก</a>
			<?php else: ?>
				<span class="account-greeting">สวัสดี <?= htmlspecialchars($customer['name'], ENT_QUOTES, 'UTF-8') ?></span>
				<form class="account-logout-form" method="post" action="?page=logout">
					<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
					<button class="account-logout-button" type="submit">ออกจากระบบ</button>
				</form>
			<?php endif; ?>
		</nav>

		<a class="header-cta" href="<?= $page === 'home' ? '#perfumes' : '?page=home#perfumes' ?>">เลือกกลิ่นของคุณ <span aria-hidden="true">&#8599;</span></a>
	</header>

	<main id="main-content">
		<?php if (in_array($page, ['login', 'register'], true)): ?>
			<?php $isRegisterPage = $page === 'register'; ?>
			<section class="account-page" aria-labelledby="account-title">
				<div class="account-card">
					<aside class="account-visual">
						<p class="account-visual-eyebrow">VELORIA · FRAGRANCE HOUSE</p>
						<div>
							<p class="account-visual-mark">A scent that feels like you.</p>
							<p class="account-visual-copy">พื้นที่ส่วนตัวของคุณ เพื่อเลือกกลิ่นและสไตล์ที่เป็นตัวเอง</p>
						</div>
						<span class="account-visual-seal" aria-hidden="true">V</span>
					</aside>
					<div class="account-form-panel">
						<a class="account-brand" href="?page=home">VELORIA <span>FRAGRANCE HOUSE</span></a>
						<p class="account-eyebrow"><?= $isRegisterPage ? 'JOIN OUR WORLD' : 'WELCOME BACK' ?></p>
						<h1 id="account-title"><?= $isRegisterPage ? 'สร้างบัญชีของคุณ' : 'ยินดีต้อนรับกลับ' ?></h1>
						<p class="account-intro"><?= $isRegisterPage ? 'สมัครสมาชิกเพื่อเริ่มต้นประสบการณ์กับ VELORIA' : 'เข้าสู่ระบบเพื่อไปยังหน้าร้าน VELORIA' ?></p>

						<?php if ($authState['error'] !== ''): ?>
							<div class="account-alert" role="alert"><?= htmlspecialchars($authState['error'], ENT_QUOTES, 'UTF-8') ?></div>
						<?php endif; ?>

						<form class="account-form" method="post" action="?page=<?= $page ?>">
							<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
							<?php if ($isRegisterPage): ?>
								<label class="account-field">ชื่อผู้ใช้
									<input type="text" name="name" autocomplete="name" maxlength="80" required value="<?= htmlspecialchars($authState['values']['name'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($authState['errors']['name']) ? 'aria-invalid="true"' : '' ?>>
									<?php if (isset($authState['errors']['name'])): ?><small class="account-field-error"><?= htmlspecialchars($authState['errors']['name'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
								</label>
							<?php endif; ?>
							<label class="account-field">อีเมล
								<input type="email" name="email" autocomplete="email" maxlength="254" required value="<?= htmlspecialchars($authState['values']['email'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($authState['errors']['email']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($authState['errors']['email'])): ?><small class="account-field-error"><?= htmlspecialchars($authState['errors']['email'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label class="account-field">รหัสผ่าน
								<span class="account-password-wrap">
									<input id="account-password" type="password" name="password" autocomplete="<?= $isRegisterPage ? 'new-password' : 'current-password' ?>" minlength="8" maxlength="72" required <?= isset($authState['errors']['password']) ? 'aria-invalid="true"' : '' ?>>
									<button class="account-password-toggle" type="button" data-password-toggle aria-controls="account-password" aria-pressed="false">แสดง</button>
								</span>
								<?php if (isset($authState['errors']['password'])): ?><small class="account-field-error"><?= htmlspecialchars($authState['errors']['password'], ENT_QUOTES, 'UTF-8') ?></small><?php elseif ($isRegisterPage): ?><small class="account-field-hint">อย่างน้อย 8 ตัวอักษร และไม่เกิน 72 ไบต์</small><?php endif; ?>
							</label>
							<?php if ($isRegisterPage): ?>
								<label class="account-field">ยืนยันรหัสผ่าน
									<span class="account-password-wrap">
										<input id="account-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required <?= isset($authState['errors']['password_confirmation']) ? 'aria-invalid="true"' : '' ?>>
										<button class="account-password-toggle" type="button" data-password-toggle aria-controls="account-password-confirmation" aria-pressed="false">แสดง</button>
									</span>
									<?php if (isset($authState['errors']['password_confirmation'])): ?><small class="account-field-error"><?= htmlspecialchars($authState['errors']['password_confirmation'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
								</label>
							<?php endif; ?>
							<button class="account-submit" type="submit"><?= $isRegisterPage ? 'สมัครสมาชิก' : 'เข้าสู่ระบบ' ?></button>
						</form>

						<p class="account-switch">
							<?= $isRegisterPage ? 'มีบัญชีอยู่แล้ว?' : 'ยังไม่มีบัญชี?' ?>
							<a href="?page=<?= $isRegisterPage ? 'login' : 'register' ?>"><?= $isRegisterPage ? 'เข้าสู่ระบบ' : 'สมัครสมาชิก' ?></a>
						</p>
					</div>
				</div>
			</section>
		<?php elseif ($page === 'checkout'): ?>
			<section class="checkout-page section-wrap" aria-labelledby="checkout-title">
				<p class="eyebrow"><span></span> YOUR ORDER</p>
				<h1 id="checkout-title">ข้อมูลจัดส่ง</h1>
				<p class="checkout-intro">กรอกข้อมูลสำหรับจัดส่งสินค้าให้ครบถ้วน</p>
				<?php if (isset($checkoutErrors['form'])): ?>
					<p class="form-alert" role="alert"><?= htmlspecialchars($checkoutErrors['form'], ENT_QUOTES, 'UTF-8') ?></p>
				<?php endif; ?>

				<div class="checkout-layout">
					<form class="checkout-form" method="post" action="?page=checkout">
						<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
						<h2>ที่อยู่จัดส่ง</h2>
						<div class="checkout-fields">
							<label class="field-full">ชื่อ-นามสกุล
								<input name="name" autocomplete="name" required maxlength="150" value="<?= htmlspecialchars($checkoutValues['name'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($checkoutErrors['name']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($checkoutErrors['name'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['name'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label class="field-full">เบอร์โทรศัพท์
								<input name="phone" type="tel" autocomplete="tel" inputmode="tel" required maxlength="20" value="<?= htmlspecialchars($checkoutValues['phone'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($checkoutErrors['phone']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($checkoutErrors['phone'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['phone'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label class="field-full">บ้านเลขที่ / หมู่บ้าน / ซอย / ถนน
								<textarea name="address_line" autocomplete="street-address" rows="3" required maxlength="255" <?= isset($checkoutErrors['address_line']) ? 'aria-invalid="true"' : '' ?>><?= htmlspecialchars($checkoutValues['address_line'], ENT_QUOTES, 'UTF-8') ?></textarea>
								<?php if (isset($checkoutErrors['address_line'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['address_line'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label>แขวง / ตำบล
								<input name="subdistrict" autocomplete="address-level3" required maxlength="100" value="<?= htmlspecialchars($checkoutValues['subdistrict'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($checkoutErrors['subdistrict']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($checkoutErrors['subdistrict'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['subdistrict'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label>เขต / อำเภอ
								<input name="district" autocomplete="address-level2" required maxlength="100" value="<?= htmlspecialchars($checkoutValues['district'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($checkoutErrors['district']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($checkoutErrors['district'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['district'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label>จังหวัด
								<input name="province" autocomplete="address-level1" required maxlength="100" value="<?= htmlspecialchars($checkoutValues['province'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($checkoutErrors['province']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($checkoutErrors['province'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['province'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
							<label>รหัสไปรษณีย์
								<input name="postal_code" autocomplete="postal-code" inputmode="numeric" pattern="[0-9]{5}" required maxlength="5" value="<?= htmlspecialchars($checkoutValues['postal_code'], ENT_QUOTES, 'UTF-8') ?>" <?= isset($checkoutErrors['postal_code']) ? 'aria-invalid="true"' : '' ?>>
								<?php if (isset($checkoutErrors['postal_code'])): ?><small class="field-error"><?= htmlspecialchars($checkoutErrors['postal_code'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
							</label>
						</div>
						<button class="checkout-submit" type="submit">ยืนยันการสั่งซื้อ</button>
					</form>

					<aside class="order-summary" aria-labelledby="summary-title">
						<h2 id="summary-title">สรุปคำสั่งซื้อ</h2>
						<ul class="summary-items">
							<?php foreach ($cartSummary['items'] as $item): ?>
								<li>
									<img src="<?= htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8') ?>" alt="">
									<span><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?><small>จำนวน <?= $item['quantity'] ?> ชิ้น</small></span>
									<strong>฿<?= number_format($item['line_total']) ?></strong>
								</li>
							<?php endforeach; ?>
						</ul>
						<div class="summary-total"><span>ยอดรวมที่ต้องชำระ</span><strong>฿<?= number_format($cartSummary['total']) ?></strong></div>
						<p class="summary-note">จัดส่งฟรี · ชำระเงินปลายทาง</p>
					</aside>
				</div>
			</section>

			<?php if ($successOrder !== null): ?>
				<div class="order-success-overlay" id="order-success" role="dialog" aria-modal="true" aria-labelledby="success-title">
					<section class="order-success">
						<button class="success-close" type="button" data-close-success aria-label="ปิดหน้าต่าง">×</button>
						<p class="eyebrow"><span></span> ORDER CONFIRMED</p>
						<h2 id="success-title">สั่งซื้อสำเร็จ</h2>
						<p>ขอบคุณที่เลือก VELORIA คำสั่งซื้อของคุณคือ <strong><?= htmlspecialchars($successOrder['number'], ENT_QUOTES, 'UTF-8') ?></strong></p>
						<ul class="success-items">
							<?php foreach ($successOrder['items'] as $item): ?>
								<li><span><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?> × <?= $item['quantity'] ?></span><strong>฿<?= number_format($item['line_total']) ?></strong></li>
							<?php endforeach; ?>
						</ul>
						<p class="success-total">ยอดชำระทั้งหมด <strong>฿<?= number_format($successOrder['total']) ?></strong></p>
						<div class="success-address">
							<h3>จัดส่งไปยัง</h3>
							<p><?= htmlspecialchars($successOrder['address']['name'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($successOrder['address']['phone'], ENT_QUOTES, 'UTF-8') ?><br>
								<?= htmlspecialchars($successOrder['address']['address_line'], ENT_QUOTES, 'UTF-8') ?><br>
								<?= htmlspecialchars($successOrder['address']['subdistrict'], ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars($successOrder['address']['district'], ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars($successOrder['address']['province'], ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars($successOrder['address']['postal_code'], ENT_QUOTES, 'UTF-8') ?></p>
						</div>
						<a class="checkout-submit success-home" href="?">กลับสู่หน้าหลัก</a>
					</section>
				</div>
			<?php endif; ?>
		<?php elseif ($page === 'cart'): ?>
			<section class="cart-page section-wrap" aria-labelledby="cart-page-title">
				<p class="eyebrow"><span></span> YOUR SELECTION</p>
				<h1 id="cart-page-title">ตะกร้าสินค้า</h1>
				<?php if ($cartSummary['items'] === []): ?>
					<div class="empty-cart">
						<p>ยังไม่มีสินค้าในตะกร้า</p>
						<a class="checkout-submit" href="?">เลือกชมสินค้า</a>
					</div>
				<?php else: ?>
					<div class="cart-page-layout">
						<ul class="cart-page-items">
							<?php foreach ($cartSummary['items'] as $item): ?>
								<li class="cart-page-item">
									<img src="<?= htmlspecialchars($item['image'], ENT_QUOTES, 'UTF-8') ?>" alt="">
									<div class="cart-page-item-info">
										<h2><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></h2>
										<p>฿<?= number_format($item['price']) ?> / ชิ้น</p>
										<div class="cart-controls">
											<form method="post" action="?action=cart" data-cart-form>
												<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
												<input type="hidden" name="operation" value="update">
												<input type="hidden" name="product_id" value="<?= htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8') ?>">
												<input type="hidden" name="quantity" value="<?= $item['quantity'] - 1 ?>">
												<button type="submit" aria-label="ลดจำนวน <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>">−</button>
											</form>
											<span><?= $item['quantity'] ?></span>
											<form method="post" action="?action=cart" data-cart-form>
												<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
												<input type="hidden" name="operation" value="update">
												<input type="hidden" name="product_id" value="<?= htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8') ?>">
												<input type="hidden" name="quantity" value="<?= $item['quantity'] + 1 ?>">
												<button type="submit" aria-label="เพิ่มจำนวน <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>" <?= $item['quantity'] >= min(99, (int) $item['stock']) ? 'disabled' : '' ?>>+</button>
											</form>
											<form method="post" action="?action=cart" data-cart-form>
												<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
												<input type="hidden" name="operation" value="remove">
												<input type="hidden" name="product_id" value="<?= htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8') ?>">
												<button class="cart-remove" type="submit">ลบ</button>
											</form>
										</div>
									</div>
									<strong class="cart-line-total">฿<?= number_format($item['line_total']) ?></strong>
								</li>
							<?php endforeach; ?>
						</ul>
						<aside class="cart-page-total">
							<p><span>ยอดรวม</span><strong>฿<?= number_format($cartSummary['total']) ?></strong></p>
							<a class="checkout-submit" href="?page=checkout">ดำเนินการสั่งซื้อ</a>
							<a class="continue-shopping" href="?">เลือกซื้อสินค้าต่อ</a>
						</aside>
					</div>
				<?php endif; ?>
			</section>
		<?php else: ?>
		<section class="hero" aria-labelledby="hero-title">
			<div class="hero-image" role="img" aria-label="Red roses against a dark background"></div>
			<div class="hero-shade"></div>
			<div class="hero-content">
				<p class="eyebrow eyebrow-light"><span></span> THE ART OF PERSONAL SCENT</p>
				<h1 id="hero-title">SCENTED<br>LIKE <em>YOU</em></h1>
				<p class="hero-description">Discover a signature fragrance that reflects your story, your memories, and who you are.</p>
				<a class="button button-gold" href="#perfumes">DISCOVER YOUR SIGNATURE SCENT <span aria-hidden="true">&#8599;</span></a>
			</div>
			<p class="hero-index"><span>01</span> / FRAGRANCE, FELT</p>
			<div class="hero-seal" aria-hidden="true"><span>SCENT<br>IS A<br>MEMORY</span></div>
		</section>

		<section class="introduction section-wrap" id="introduction" aria-labelledby="introduction-title">
			<p class="eyebrow"><span></span> A STUDY IN SCENT</p>
			<div class="introduction-grid">
				<h2 id="introduction-title">บางกลิ่น<br>ไม่ต้องเอ่ยคำใด</h2>
				<div class="introduction-copy">
					<p>VELORIA เชื่อว่าน้ำหอมคือภาษาที่ใกล้ชิดที่สุด กลิ่นหนึ่งกลิ่นอาจพาคุณกลับไปหาความทรงจำ และเผยให้เห็นบางอย่างที่คำพูดบอกไม่ได้</p>
					<p>ทุกองค์ประกอบถูกเลือกอย่างตั้งใจ เพื่อสร้างกลิ่นที่อยู่กับคุณได้อย่างเป็นธรรมชาติ</p>
					<a class="text-link" href="#brand-story">รู้จักโลกของ VELORIA <span aria-hidden="true">&#8594;</span></a>
				</div>
			</div>
			<div class="intro-rule"><span>SCENT AS SIGNATURE</span><span>EST. MMXXIV</span></div>
		</section>

		<section class="brand-story section-wrap" id="brand-story" aria-labelledby="brand-story-title">
			<header class="brand-story-heading">
				<p class="eyebrow"><span></span> THE MIRROR THAT LEARNED TO LOVE</p>
				<h2 id="brand-story-title">กระจกที่เรียนรู้ที่จะรัก</h2>
			</header>
			<div class="brand-story-content">
				<p>แบรนด์ <strong>VELORIA</strong> ไม่ได้เริ่มต้นจากรันเวย์ระดับโลกหรือห้องเสื้อของดีไซเนอร์ผู้เลื่องชื่อ แต่เริ่มต้นจากห้องเล็ก ๆ หน้ากระจกบานหนึ่ง กับผู้หญิงธรรมดาคนหนึ่งที่เคยรู้สึกว่า “ตัวเองไม่สวย”</p>
				<p>ในอดีต เธอมักมองเห็นแต่จุดบกพร่องของตัวเองในกระจก รู้สึกว่าไม่โดดเด่นและไม่เป๊ะเหมือนมาตรฐานความงามที่สังคมขีดเส้นไว้ เธอเคยคิดว่าเสื้อผ้าสวย ๆ หรือชุดราตรีหรูหราถูกสร้างมาเพื่อ “คนที่สวยอยู่แล้ว” เท่านั้น ไม่ใช่สำหรับคนอย่างเธอ</p>

				<h3>จุดเปลี่ยน — The Turning Point</h3>
				<p>วันหนึ่ง เธอตัดสินใจหยุดวิ่งตามมาตรฐานของคนอื่น แล้วหันมาตั้งคำถามใหม่ว่า <em>“ทำไมเราต้องเปลี่ยนตัวเองให้เข้ากับชุด ในเมื่อเราสามารถสร้างชุดที่เกิดมาเพื่อโอบกอดตัวตนของเราได้”</em></p>
				<p>เธอเริ่มศึกษาเรื่องเนื้อผ้า โครงสร้างการตัดเย็บ และเส้นสายของงานดีไซน์ โดยตั้งปณิธานว่าทุกฝีเข็มของ <strong>VELORIA</strong> จะไม่ทำหน้าที่ปกปิดหรือบังคับรูปร่างของผู้หญิง แต่จะดึงเสน่ห์ที่ซ่อนอยู่ให้ออกมาเปล่งประกาย</p>

				<div class="brand-story-principles">
					<article>
						<h4>คัตติ้งที่โอบรับสรีระ <span>Sculpted Silhouette</span></h4>
						<p>ออกแบบมาเพื่อส่งเสริมความมั่นใจ ให้ผู้สวมใส่ยืนหลังตรงและภูมิใจในเส้นสายของตัวเอง</p>
					</article>
					<article>
						<h4>วัสดุที่นุ่มนวลแต่ทรงพลัง <span>Velvet, Silk &amp; Crepe</span></h4>
						<p>สัมผัสที่โอบอุ้มผิวอย่างอ่อนโยน เปรียบเสมือนการให้เกียรติตัวเองในวันที่รู้สึกไม่มั่นใจ</p>
					</article>
					<article>
						<h4>รายละเอียดที่พอดี <span>Minimalist Luxury</span></h4>
						<p>ไม่จำเป็นต้องประโคมสิ่งของมากมายเพื่อเรียกร้องความสนใจ เพราะความงามที่แท้จริงคือความสง่างามที่ออกมาจากข้างใน</p>
					</article>
				</div>

				<h3>ความหมายของ VELORIA ในวันนี้</h3>
				<p>ชื่อ <strong>VELORIA</strong> มาจากการผสานคำว่า <em>Velvet</em> — ความนุ่มนวลที่แข็งแกร่ง — และ <em>Gloria</em> — ความสง่างามและความรุ่งโรจน์</p>
				<p>ความหมายโดยรวมของชื่อ <strong>VELORIA</strong> จึงสื่อถึง <strong>“ความนุ่มนวลอันสง่างามและรุ่งโรจน์”</strong></p>
				<p>วันนี้ <strong>VELORIA</strong> ไม่ใช่แค่แบรนด์ชุดราตรีหรือแบรนด์ความงาม แต่เป็น <strong>“เกราะแห่งความมั่นใจ”</strong> ที่ผู้ก่อตั้งตั้งใจสร้างขึ้นเพื่อบอกผู้หญิงทุกคนที่เคยยืนหน้ากระจกแล้วสงสัยในคุณค่าของตัวเองว่า</p>
				<blockquote>“คุณไม่จำเป็นต้องสวยเหมือนใคร เพราะในวันที่คุณสวมใส่สิ่งที่เข้าใจคุณ... คุณจะกลายเป็นเวอร์ชันที่งดงามและทรงพลังที่สุดในแบบของคุณเอง”</blockquote>
			</div>
		</section>

		<section class="perfumes-section section-wrap" id="perfumes" aria-labelledby="perfumes-title">
			<div class="section-heading">
				<div>
					<p class="eyebrow"><span></span> THE VELORIA EDIT</p>
					<h2 id="perfumes-title">น้ำหอมแนะนำ</h2>
				</div>
				<a class="text-link" href="#collections">ค้นหาตามกลิ่น <span aria-hidden="true">&#8594;</span></a>
			</div>

			<div class="product-grid">
				<?php foreach ($perfumes as $index => $perfume): ?>
					<article class="product-card">
						<a class="product-image-link product-image-link--<?= htmlspecialchars($perfume['visual'], ENT_QUOTES, 'UTF-8') ?>" href="?product=<?= rawurlencode($perfume['id']) ?>#gift-detail" aria-label="ดูรายละเอียด <?= htmlspecialchars($perfume['name'], ENT_QUOTES, 'UTF-8') ?>">
							<img class="product-image" src="<?= htmlspecialchars($perfume['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($perfume['alt'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
							<span class="product-label"><?= htmlspecialchars($perfume['label'], ENT_QUOTES, 'UTF-8') ?></span>
							<span class="product-number">0<?= $index + 1 ?></span>
						</a>
						<div class="product-info">
							<div>
								<p class="product-family"><?= htmlspecialchars($perfume['family'], ENT_QUOTES, 'UTF-8') ?></p>
								<h3><?= htmlspecialchars($perfume['name'], ENT_QUOTES, 'UTF-8') ?></h3>
							</div>
							<p class="product-price">฿<?= number_format($perfume['price']) ?></p>
							<p class="product-description"><?= htmlspecialchars($perfume['description'], ENT_QUOTES, 'UTF-8') ?></p>
							<a class="product-detail-link" href="?product=<?= rawurlencode($perfume['id']) ?>#gift-detail">ดูรายละเอียดสินค้า <span aria-hidden="true">&#8594;</span></a>
							<form class="add-to-cart-form" method="post" action="?action=cart" data-cart-form>
								<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
								<input type="hidden" name="operation" value="add">
								<input type="hidden" name="product_id" value="<?= htmlspecialchars($perfume['id'], ENT_QUOTES, 'UTF-8') ?>">
								<button class="add-to-cart-button" type="submit" <?= (int) $perfume['stock'] < 1 ? 'disabled' : '' ?>><?= (int) $perfume['stock'] < 1 ? 'สินค้าหมด' : 'เพิ่มลงตะกร้า' ?></button>
							</form>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="collections-section" id="collections" aria-labelledby="collections-title">
			<div class="section-wrap">
				<div class="section-heading section-heading-light">
					<div>
						<p class="eyebrow eyebrow-light"><span></span> MADE TO BE GIFTED</p>
						<h2 id="collections-title">แพ็คของขวัญ</h2>
					</div>
					<p class="section-aside">บรรจุครบพร้อมมอบ<br>พร้อมการ์ดตามความหมาย</p>
				</div>

				<div class="collection-grid">
					<?php foreach ($giftPacks as $index => $collection): ?>
						<article class="collection-card">
							<img src="<?= htmlspecialchars($collection['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($collection['alt'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
							<div class="collection-overlay"></div>
							<div class="collection-info">
								<p>GIFT PACK 0<?= $index + 1 ?></p>
								<h3><?= htmlspecialchars($collection['name'], ENT_QUOTES, 'UTF-8') ?></h3>
								<span><?= htmlspecialchars($collection['description'], ENT_QUOTES, 'UTF-8') ?></span>
								<strong class="collection-price">฿<?= number_format((int) $collection['price']) ?></strong>
								<div class="collection-actions">
									<a class="collection-detail-link" href="?product=<?= rawurlencode($collection['id']) ?>#gift-detail">ดูรายละเอียด</a>
									<form class="add-to-cart-form" method="post" action="?action=cart" data-cart-form>
										<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
										<input type="hidden" name="operation" value="add">
										<input type="hidden" name="product_id" value="<?= htmlspecialchars($collection['id'], ENT_QUOTES, 'UTF-8') ?>">
										<button class="add-to-cart-button" type="submit" <?= (int) $collection['stock'] < 1 ? 'disabled' : '' ?>><?= (int) $collection['stock'] < 1 ? 'สินค้าหมด' : 'เพิ่มลงตะกร้า' ?></button>
									</form>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			</div>
		</section>

		<?php if (isset($selectedProduct)): ?>
		<section class="gift-detail" id="gift-detail" aria-labelledby="gift-detail-title">
			<div class="gift-detail-layout">
				<img src="<?= htmlspecialchars($selectedProduct['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($selectedProduct['alt'], ENT_QUOTES, 'UTF-8') ?>">
				<div class="gift-detail-copy">
					<p class="eyebrow"><span></span> PRODUCT DETAILS / <?= htmlspecialchars((string) $selectedProduct['category'], ENT_QUOTES, 'UTF-8') ?></p>
					<h2 id="gift-detail-title"><?= htmlspecialchars($selectedProduct['name'], ENT_QUOTES, 'UTF-8') ?></h2>
					<p><?= nl2br(htmlspecialchars($selectedProduct['description'], ENT_QUOTES, 'UTF-8')) ?></p>
					<strong class="gift-detail-price">฿<?= number_format((int) $selectedProduct['price']) ?></strong>
					<p class="product-detail-stock">คงเหลือ <?= number_format((int) $selectedProduct['stock']) ?> ชิ้น</p>
					<form class="add-to-cart-form" method="post" action="?action=cart" data-cart-form>
						<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
						<input type="hidden" name="operation" value="add">
						<input type="hidden" name="product_id" value="<?= htmlspecialchars($selectedProduct['id'], ENT_QUOTES, 'UTF-8') ?>">
						<button class="add-to-cart-button" type="submit" <?= (int) $selectedProduct['stock'] < 1 ? 'disabled' : '' ?>><?= (int) $selectedProduct['stock'] < 1 ? 'สินค้าหมด' : 'เพิ่มลงตะกร้า' ?></button>
					</form>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<section class="gifts-section section-wrap" id="gift-sets" aria-labelledby="gifts-title">
			<div class="section-heading">
				<div>
					<p class="eyebrow"><span></span> MADE TO BE REMEMBERED</p>
					<h2 id="gifts-title">ชุดและเสื้อ</h2>
				</div>
				<p class="section-aside">สำหรับวันพิเศษ<br>หรือวันที่อยากบอกว่าคิดถึง</p>
			</div>

			<div class="gift-grid">
				<?php foreach ($giftSets as $gift): ?>
					<article class="gift-card">
						<div class="gift-image-wrap gift-image-wrap--<?= htmlspecialchars($gift['visual'], ENT_QUOTES, 'UTF-8') ?>">
							<img src="<?= htmlspecialchars($gift['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($gift['alt'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
							<span class="gift-label"><?= htmlspecialchars($gift['label'], ENT_QUOTES, 'UTF-8') ?></span>
						</div>
						<div class="gift-info">
							<div>
								<h3><?= htmlspecialchars($gift['name'], ENT_QUOTES, 'UTF-8') ?></h3>
								<p><?= htmlspecialchars($gift['description'], ENT_QUOTES, 'UTF-8') ?></p>
								<a class="product-detail-link" href="?product=<?= rawurlencode($gift['id']) ?>#gift-detail">ดูรายละเอียดสินค้า <span aria-hidden="true">&#8594;</span></a>
							</div>
							<div class="gift-price-block">
								<span class="gift-price">฿<?= number_format($gift['price']) ?></span>
								<form class="add-to-cart-form" method="post" action="?action=cart" data-cart-form>
									<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
									<input type="hidden" name="operation" value="add">
									<input type="hidden" name="product_id" value="<?= htmlspecialchars($gift['id'], ENT_QUOTES, 'UTF-8') ?>">
									<button class="add-to-cart-button" type="submit" <?= (int) $gift['stock'] < 1 ? 'disabled' : '' ?>><?= (int) $gift['stock'] < 1 ? 'สินค้าหมด' : 'เพิ่มลงตะกร้า' ?></button>
								</form>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="closing-cta" id="contact" aria-labelledby="closing-title">
			<p class="eyebrow eyebrow-light"><span></span> LEAVE A LASTING IMPRESSION</p>
			<h2 id="closing-title">กลิ่นของคุณ<br>เริ่มต้นที่นี่</h2>
			<p>ค้นพบกลิ่นที่รู้สึกเหมือนเป็นของคุณมาตลอด</p>
			<a class="button button-outline" href="#perfumes">เลือกน้ำหอมซิกเนเจอร์ <span aria-hidden="true">&#8599;</span></a>
		</section>
		<?php endif; ?>
	</main>

	<div class="cart-overlay" id="cart-overlay" hidden>
		<button class="cart-backdrop" type="button" data-close-cart aria-label="ปิดตะกร้าสินค้า"></button>
		<aside class="cart-drawer" role="dialog" aria-modal="true" aria-labelledby="cart-drawer-title">
			<div class="cart-drawer-header">
				<div><p class="eyebrow"><span></span> YOUR SELECTION</p><h2 id="cart-drawer-title">ตะกร้าสินค้า <span id="drawer-count"></span></h2></div>
				<button class="cart-close" type="button" data-close-cart aria-label="ปิดตะกร้าสินค้า">×</button>
			</div>
			<p class="cart-feedback" id="cart-feedback" aria-live="polite"></p>
			<ul class="drawer-items" id="drawer-items"></ul>
			<div class="drawer-empty" id="drawer-empty" hidden>
				<p>ยังไม่มีสินค้าในตะกร้า</p>
				<a href="?">เลือกชมสินค้า</a>
			</div>
			<div class="drawer-footer" id="drawer-footer" hidden>
				<p><span>ยอดรวม</span><strong id="drawer-total">฿0</strong></p>
				<a class="checkout-submit" href="?page=checkout">ดำเนินการสั่งซื้อ</a>
				<a class="continue-shopping" href="?page=cart">ดูตะกร้าเต็ม</a>
			</div>
		</aside>
	</div>

	<footer class="site-footer">
		<a class="brand footer-brand" href="#home" aria-label="VELORIA กลับด้านบน">
			<span class="brand-name">VELORIA</span>
			<span class="brand-caption">FRAGRANCE HOUSE</span>
		</a>
		<p>กลิ่นหอมที่เป็นตัวคุณ</p>
		<nav class="footer-navigation" aria-label="เมนูท้ายเว็บไซต์">
			<a href="<?= $page === 'home' ? '#brand-story' : '?page=home#brand-story' ?>">เกี่ยวกับเรา</a>
			<a href="<?= $page === 'home' ? '#collections' : '?page=home#collections' ?>">แพ็คของขวัญ</a>
			<a href="<?= $page === 'home' ? '#contact' : '?page=home#contact' ?>">ติดต่อ</a>
			<a href="?page=admin">Admin</a>
		</nav>
		<small>&copy; <?= date('Y') ?> VELORIA. สงวนลิขสิทธิ์</small>
	</footer>
	<script src="assets/js/storefront.js" defer></script>
</body>
</html>
