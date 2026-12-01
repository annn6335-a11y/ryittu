<?php

require_once dirname(__DIR__, 2) . '/Repositories/StoreRepository.php';

final class AdminDashboardController
{
	private const STATUSES = [
		'pending' => 'รอตรวจสอบ',
		'preparing' => 'กำลังเตรียมจัดส่ง',
		'shipped' => 'จัดส่งแล้ว',
		'cancelled' => 'ยกเลิก',
	];

	private static function redirect(string $url): void
	{
		header('Location: ' . $url, true, 303);
		exit;
	}

	private static function verifyCsrf(): void
	{
		if (!hash_equals($_SESSION['csrf_token'] ?? '', (string) ($_POST['csrf_token'] ?? ''))) {
			throw new RuntimeException('คำขอหมดอายุ กรุณาลองใหม่อีกครั้ง');
		}
	}

	private static function localNoLoginEnabled(): bool
	{
		if (getenv('ADMIN_LOCAL_NO_LOGIN') !== '1') {
			return false;
		}

		$remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
		$host = strtolower((string) parse_url('http://' . (string) ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
		return in_array($remoteAddress, ['127.0.0.1', '::1'], true)
			&& in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
	}

	private static function flash(string $type, string $message): void
	{
		$_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
	}

	private static function removeUploadedImage(?string $image): void
	{
		if ($image === null || !str_starts_with($image, 'uploads/products/')) {
			return;
		}
		$public = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public';
		$path = $public . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $image);
		$root = realpath($public . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products');
		$realPath = realpath($path);
		if ($root !== false && $realPath !== false && str_starts_with($realPath, $root . DIRECTORY_SEPARATOR) && is_file($realPath)) {
			unlink($realPath);
		}
	}

	private static function productImage(array $currentProduct): string
	{
		$upload = $_FILES['image_upload'] ?? null;
		if (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
			if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5 * 1024 * 1024) {
				throw new RuntimeException('อัปโหลดรูปไม่สำเร็จ หรือไฟล์มีขนาดเกิน 5 MB');
			}
			$imageInfo = getimagesize($upload['tmp_name']);
			$extensions = [
				'image/jpeg' => 'jpg',
				'image/png' => 'png',
				'image/webp' => 'webp',
				'image/gif' => 'gif',
			];
			if ($imageInfo === false || !isset($extensions[$imageInfo['mime']])) {
				throw new RuntimeException('ไฟล์รูปต้องเป็น JPG, PNG, WEBP หรือ GIF');
			}
			$directory = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products';
			if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
				throw new RuntimeException('ไม่สามารถเตรียมโฟลเดอร์อัปโหลดรูปสินค้าได้');
			}
			$filename = bin2hex(random_bytes(16)) . '.' . $extensions[$imageInfo['mime']];
			if (!move_uploaded_file($upload['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
				throw new RuntimeException('บันทึกรูปสินค้าไม่สำเร็จ');
			}
			return 'uploads/products/' . $filename;
		}

		$imageUrl = trim((string) ($_POST['image_url'] ?? ''));
		if ($imageUrl !== '') {
			$scheme = strtolower((string) parse_url($imageUrl, PHP_URL_SCHEME));
			if (filter_var($imageUrl, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
				throw new RuntimeException('กรุณาระบุลิงก์รูปภาพที่ขึ้นต้นด้วย http:// หรือ https://');
			}
			return $imageUrl;
		}
		if ($currentProduct !== []) {
			return (string) $currentProduct['image'];
		}
		return 'assets/images/product-placeholder.svg';
	}

	private static function saveProduct(array $products): void
	{
		$id = trim((string) ($_POST['id'] ?? ''));
		$currentProduct = [];
		$currentIndex = null;
		foreach ($products as $index => $product) {
			if (($product['id'] ?? '') === $id && $id !== '') {
				$currentProduct = $product;
				$currentIndex = $index;
				break;
			}
		}
		if ($id !== '' && $currentIndex === null) {
			throw new RuntimeException('ไม่พบสินค้าที่ต้องการแก้ไข');
		}
		$name = trim((string) ($_POST['name'] ?? ''));
		$description = trim((string) ($_POST['description'] ?? ''));
		$category = (string) ($_POST['category'] ?? '');
		$price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_INT);
		$stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
		$nameLength = preg_match_all('/./us', $name);
		$descriptionLength = preg_match_all('/./us', $description);
		if ($nameLength === false || $descriptionLength === false) {
			throw new RuntimeException('ชื่อหรือรายละเอียดสินค้าต้องเป็นข้อความ UTF-8 ที่ถูกต้อง');
		}
		if ($name === '' || $nameLength > 150 || $description === '' || $descriptionLength > 2000) {
			throw new RuntimeException('กรุณากรอกชื่อสินค้าและรายละเอียดให้ครบถ้วน');
		}
		if (!in_array($category, ['น้ำหอม', 'ชุดและเสื้อ', 'แพ็คของขวัญ'], true)) {
			throw new RuntimeException('หมวดหมู่สินค้าไม่ถูกต้อง');
		}
		if ($price === false || $price < 1 || $price > 999999999 || $stock === false || $stock < 0 || $stock > 999999) {
			throw new RuntimeException('กรุณาระบุราคาและจำนวนสต็อกให้ถูกต้อง');
		}

		$image = self::productImage($currentProduct);
		$product = [
			'id' => $currentProduct['id'] ?? 'product-' . bin2hex(random_bytes(8)),
			'name' => $name,
			'family' => $category === 'ชุดและเสื้อ' ? 'GIFT SET' : ($category === 'แพ็คของขวัญ' ? 'GIFT PACK' : strtoupper($category)),
			'description' => $description,
			'price' => $price,
			'image' => $image,
			'alt' => $name,
			'label' => $currentProduct['label'] ?? ($category === 'ชุดและเสื้อ' ? 'GIFT SET' : ($category === 'แพ็คของขวัญ' ? 'GIFT PACK' : 'NEW ARRIVAL')),
			'visual' => $currentProduct['visual'] ?? 'rose',
			'category' => $category,
			'stock' => $stock,
		];
		if ($currentIndex === null) {
			$products[] = $product;
		} else {
			$products[$currentIndex] = $product;
		}
		StoreRepository::saveProducts($products);
		if ($currentProduct !== [] && $currentProduct['image'] !== $image) {
			self::removeUploadedImage($currentProduct['image']);
		}
	}

	private static function updateOrder(array &$orders, array &$products): void
	{
		$orderNumber = trim((string) ($_POST['order_number'] ?? ''));
		$status = (string) ($_POST['status'] ?? '');
		$tracking = trim((string) ($_POST['tracking_number'] ?? ''));
		if (!isset(self::STATUSES[$status]) || strlen($tracking) > 100) {
			throw new RuntimeException('สถานะหรือเลขพัสดุไม่ถูกต้อง');
		}
		foreach ($orders as &$order) {
			if (($order['number'] ?? '') !== $orderNumber) {
				continue;
			}
			$oldStatus = $order['status'] ?? 'pending';
			if ($oldStatus !== 'cancelled' && $status === 'cancelled') {
				foreach ($order['items'] as $item) {
					foreach ($products as &$product) {
						if ($product['id'] === $item['id']) {
							$product['stock'] += $item['quantity'];
							break;
						}
					}
					unset($product);
				}
			} elseif ($oldStatus === 'cancelled' && $status !== 'cancelled') {
				foreach ($order['items'] as $item) {
					foreach ($products as $product) {
						if ($product['id'] === $item['id'] && $product['stock'] < $item['quantity']) {
							throw new RuntimeException('สต็อกสินค้าไม่เพียงพอสำหรับนำออเดอร์กลับมาดำเนินการ');
						}
					}
				}
				foreach ($order['items'] as $item) {
					foreach ($products as &$product) {
						if ($product['id'] === $item['id']) {
							$product['stock'] -= $item['quantity'];
							break;
						}
					}
					unset($product);
				}
			}
			$order['status'] = $status;
			$order['tracking_number'] = $tracking;
			$order['updated_at'] = date(DATE_ATOM);
			unset($order);
			StoreRepository::saveProducts($products);
			StoreRepository::saveOrders($orders);
			return;
		}
		unset($order);
		throw new RuntimeException('ไม่พบคำสั่งซื้อที่ต้องการแก้ไข');
	}

	public static function run(array $products): void
	{
		$configuredUsername = getenv('ADMIN_USERNAME');
		if ($configuredUsername === false || $configuredUsername === '') {
			$configuredUsername = 'nana203040';
		}
		$error = '';
		$action = (string) ($_POST['admin_action'] ?? '');

		if (self::localNoLoginEnabled() && !($_SESSION['admin_authenticated'] ?? false)) {
			session_regenerate_id(true);
			$_SESSION['admin_authenticated'] = true;
		}

		if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'login') {
			try {
				self::verifyCsrf();
				$username = (string) ($_POST['username'] ?? '');
				$validUsername = hash_equals($configuredUsername, $username);
				if ($validUsername) {
					session_regenerate_id(true);
					$_SESSION['admin_authenticated'] = true;
					self::redirect('?page=admin');
				}
				$error = 'ชื่อผู้ใช้ไม่ถูกต้อง';
			} catch (RuntimeException $exception) {
				$error = $exception->getMessage();
			}
		}

		if (!($_SESSION['admin_authenticated'] ?? false)) {
			$pageTitle = 'เข้าสู่ระบบแอดมิน';
			require dirname(__DIR__, 2) . '/Views/admin/dashboard.php';
			return;
		}

		if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== 'login') {
			try {
				self::verifyCsrf();
				if ($action === 'logout') {
					unset($_SESSION['admin_authenticated']);
					session_regenerate_id(true);
					self::redirect('?page=admin');
				}
				if ($action === 'save_product') {
					self::saveProduct($products);
					self::flash('success', 'บันทึกข้อมูลสินค้าแล้ว');
					self::redirect('?page=admin&section=products');
				}
				if ($action === 'delete_product') {
					$id = (string) ($_POST['id'] ?? '');
					$remaining = [];
					$removedImage = null;
					foreach ($products as $product) {
						if ($product['id'] === $id) {
							$removedImage = $product['image'];
						} else {
							$remaining[] = $product;
						}
					}
					if (count($remaining) === count($products)) {
						throw new RuntimeException('ไม่พบสินค้าที่ต้องการลบ');
					}
					StoreRepository::saveProducts($remaining);
					self::removeUploadedImage($removedImage);
					self::flash('success', 'ลบสินค้าออกจากหน้าร้านแล้ว');
					self::redirect('?page=admin&section=products');
				}
				if ($action === 'update_order') {
					$orders = StoreRepository::orders();
					self::updateOrder($orders, $products);
					self::flash('success', 'อัปเดตคำสั่งซื้อแล้ว');
					self::redirect('?page=admin&section=orders');
				}
				throw new RuntimeException('ไม่รู้จักคำสั่งของแอดมิน');
			} catch (RuntimeException $exception) {
				$error = $exception->getMessage();
			}
		}

		$products = StoreRepository::products();
		$orders = StoreRepository::orders();
		$section = (string) ($_GET['section'] ?? 'overview');
		if (!in_array($section, ['overview', 'products', 'product-form', 'orders'], true)) {
			$section = 'overview';
		}
		$editingProduct = null;
		if ($section === 'product-form' && isset($_GET['id'])) {
			foreach ($products as $product) {
				if ($product['id'] === (string) $_GET['id']) {
					$editingProduct = $product;
					break;
				}
			}
			if ($editingProduct === null) {
				$error = 'ไม่พบสินค้าที่ต้องการแก้ไข';
				$section = 'products';
			}
		}
		$query = trim((string) ($_GET['q'] ?? ''));
		$statusFilter = (string) ($_GET['status'] ?? '');
		$filteredOrders = array_values(array_filter($orders, static function (array $order) use ($query, $statusFilter): bool {
			$customerName = (string) ($order['address']['name'] ?? '');
			$matchesQuery = $query === '' || stripos((string) ($order['number'] ?? ''), $query) !== false || stripos($customerName, $query) !== false;
			$matchesStatus = $statusFilter === '' || ($order['status'] ?? 'pending') === $statusFilter;
			return $matchesQuery && $matchesStatus;
		}));
		usort($filteredOrders, static function (array $first, array $second): int {
			return strcmp((string) ($second['created_at'] ?? ''), (string) ($first['created_at'] ?? ''));
		});
		$revenue = 0;
		$pendingOrders = 0;
		foreach ($orders as $order) {
			if (($order['status'] ?? 'pending') !== 'cancelled') {
				$revenue += (int) ($order['total'] ?? 0);
			}
			if (in_array($order['status'] ?? 'pending', ['pending', 'preparing'], true)) {
				$pendingOrders++;
			}
		}
		$metrics = [
			'revenue' => $revenue,
			'orders' => count($orders),
			'pending' => $pendingOrders,
			'products' => count($products),
		];
		$flash = $_SESSION['admin_flash'] ?? null;
		unset($_SESSION['admin_flash']);
		$statusLabels = self::STATUSES;
		$pageTitle = [
			'overview' => 'ภาพรวมร้านค้า',
			'products' => 'จัดการสินค้า',
			'product-form' => $editingProduct === null ? 'เพิ่มสินค้า' : 'แก้ไขสินค้า',
			'orders' => 'คำสั่งซื้อ',
		][$section];
		require dirname(__DIR__, 2) . '/Views/admin/dashboard.php';
	}
}