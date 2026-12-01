<?php

final class StoreRepository
{
	private static function dataPath(string $file): string
	{
		return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . $file . '.json';
	}

	private static function read(string $file): array
	{
		$path = self::dataPath($file);
		$handle = fopen($path, 'c+');
		if ($handle === false) {
			throw new RuntimeException('ไม่สามารถเปิดไฟล์ข้อมูล ' . $file . ' ได้');
		}
		if (!flock($handle, LOCK_SH)) {
			fclose($handle);
			throw new RuntimeException('ไม่สามารถล็อกไฟล์ข้อมูล ' . $file . ' ได้');
		}
		$content = stream_get_contents($handle);
		flock($handle, LOCK_UN);
		fclose($handle);
		if ($content === false || trim($content) === '') {
			return [];
		}
		try {
			$data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $exception) {
			throw new RuntimeException('ไฟล์ข้อมูล ' . $file . ' มีรูปแบบไม่ถูกต้อง', 0, $exception);
		}
		if (!is_array($data)) {
			throw new RuntimeException('โครงสร้างไฟล์ข้อมูล ' . $file . ' ไม่ถูกต้อง');
		}
		return $data;
	}

	private static function write(string $file, array $data): void
	{
		$path = self::dataPath($file);
		$handle = fopen($path, 'c+');
		if ($handle === false) {
			throw new RuntimeException('ไม่สามารถเปิดไฟล์ข้อมูล ' . $file . ' เพื่อบันทึกได้');
		}
		if (!flock($handle, LOCK_EX)) {
			fclose($handle);
			throw new RuntimeException('ไม่สามารถล็อกไฟล์ข้อมูล ' . $file . ' เพื่อบันทึกได้');
		}
		$encoded = json_encode(array_values($data), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($encoded === false || !ftruncate($handle, 0) || !rewind($handle)) {
			flock($handle, LOCK_UN);
			fclose($handle);
			throw new RuntimeException('ไม่สามารถเตรียมบันทึกไฟล์ข้อมูล ' . $file . ' ได้');
		}
		$written = fwrite($handle, $encoded . PHP_EOL);
		$flushed = fflush($handle);
		flock($handle, LOCK_UN);
		fclose($handle);
		if ($written === false || !$flushed || $written !== strlen($encoded . PHP_EOL)) {
			throw new RuntimeException('บันทึกไฟล์ข้อมูล ' . $file . ' ไม่สำเร็จ');
		}
	}

	public static function products(): array
	{
		return self::read('products');
	}

	public static function saveProducts(array $products): void
	{
		self::write('products', $products);
	}

	public static function orders(): array
	{
		return self::read('orders');
	}

	public static function saveOrders(array $orders): void
	{
		self::write('orders', $orders);
	}
}
