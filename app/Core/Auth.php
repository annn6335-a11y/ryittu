<?php

final class Auth
{
	public static function customer(): ?array
	{
		$customer = $_SESSION['customer'] ?? null;
		if (
			!is_array($customer)
			|| !isset($customer['id'], $customer['name'], $customer['email'])
			|| !is_string($customer['id'])
			|| !is_string($customer['name'])
			|| !is_string($customer['email'])
		) {
			return null;
		}

		return [
			'id' => $customer['id'],
			'name' => $customer['name'],
			'email' => $customer['email'],
		];
	}

	public static function login(array $user): void
	{
		if (!isset($user['id'], $user['name'], $user['email'])) {
			throw new InvalidArgumentException('ข้อมูลบัญชีผู้ใช้ไม่ครบถ้วน');
		}
		if (!session_regenerate_id(true)) {
			throw new RuntimeException('ไม่สามารถเริ่มเซสชันผู้ใช้ได้');
		}

		$_SESSION['customer'] = [
			'id' => (string) $user['id'],
			'name' => (string) $user['name'],
			'email' => (string) $user['email'],
		];
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}

	public static function logout(): void
	{
		unset($_SESSION['customer']);
		if (!session_regenerate_id(true)) {
			throw new RuntimeException('ไม่สามารถปิดเซสชันผู้ใช้ได้');
		}
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}
}