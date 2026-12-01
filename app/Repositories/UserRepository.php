<?php

final class UserRepository
{
	private static function dataPath(): string
	{
		return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'users.json';
	}

	private static function withLock(int $mode, callable $callback): mixed
	{
		$handle = fopen(self::dataPath(), 'c+');
		if ($handle === false) {
			throw new RuntimeException('ไม่สามารถเปิดไฟล์ข้อมูลผู้ใช้ได้');
		}
		if (!flock($handle, $mode)) {
			fclose($handle);
			throw new RuntimeException('ไม่สามารถล็อกไฟล์ข้อมูลผู้ใช้ได้');
		}

		try {
			return $callback($handle);
		} finally {
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	private static function readUsers($handle): array
	{
		if (!rewind($handle)) {
			throw new RuntimeException('ไม่สามารถอ่านไฟล์ข้อมูลผู้ใช้ได้');
		}
		$content = stream_get_contents($handle);
		if ($content === false) {
			throw new RuntimeException('ไม่สามารถอ่านไฟล์ข้อมูลผู้ใช้ได้');
		}
		if (trim($content) === '') {
			return [];
		}

		try {
			$users = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $exception) {
			throw new RuntimeException('ไฟล์ข้อมูลผู้ใช้มีรูปแบบไม่ถูกต้อง', 0, $exception);
		}
		if (!is_array($users)) {
			throw new RuntimeException('โครงสร้างไฟล์ข้อมูลผู้ใช้ไม่ถูกต้อง');
		}

		foreach ($users as $user) {
			if (
				!is_array($user)
				|| !isset($user['id'], $user['name'], $user['email'], $user['password_hash'])
				|| !is_string($user['id'])
				|| !is_string($user['name'])
				|| !is_string($user['email'])
				|| !is_string($user['password_hash'])
			) {
				throw new RuntimeException('ข้อมูลบัญชีผู้ใช้ในไฟล์ไม่ถูกต้อง');
			}
		}

		return $users;
	}

	private static function writeUsers($handle, array $users): void
	{
		$encoded = json_encode(array_values($users), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
		$content = $encoded . PHP_EOL;
		if (!ftruncate($handle, 0) || !rewind($handle)) {
			throw new RuntimeException('ไม่สามารถเตรียมบันทึกข้อมูลผู้ใช้ได้');
		}
		$written = fwrite($handle, $content);
		if ($written !== strlen($content) || !fflush($handle)) {
			throw new RuntimeException('บันทึกข้อมูลผู้ใช้ไม่สำเร็จ');
		}
	}

	public static function findByEmail(string $email): ?array
	{
		return self::withLock(LOCK_SH, static function ($handle) use ($email): ?array {
			foreach (self::readUsers($handle) as $user) {
				if (strcasecmp($user['email'], $email) === 0) {
					return $user;
				}
			}
			return null;
		});
	}

	public static function create(string $name, string $email, string $passwordHash): ?array
	{
		return self::withLock(LOCK_EX, static function ($handle) use ($name, $email, $passwordHash): ?array {
			$users = self::readUsers($handle);
			foreach ($users as $user) {
				if (strcasecmp($user['email'], $email) === 0) {
					return null;
				}
			}

			$user = [
				'id' => bin2hex(random_bytes(16)),
				'name' => $name,
				'email' => $email,
				'password_hash' => $passwordHash,
				'created_at' => date(DATE_ATOM),
			];
			$users[] = $user;
			self::writeUsers($handle, $users);
			return $user;
		});
	}
}
