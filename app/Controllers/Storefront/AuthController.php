<?php

require_once dirname(__DIR__, 2) . '/Core/Auth.php';
require_once dirname(__DIR__, 2) . '/Core/Csrf.php';
require_once dirname(__DIR__, 2) . '/Repositories/UserRepository.php';

final class StorefrontAuthController
{
	private static function redirectToStorefront(): void
	{
		header('Location: ?page=home', true, 303);
		exit;
	}

	public static function handle(string $page): array
	{
		if ($page === 'logout') {
			if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
				self::redirectToStorefront();
			}
			if (!Csrf::verify((string) ($_POST['csrf_token'] ?? ''))) {
				http_response_code(403);
				exit('คำขอไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่อีกครั้ง');
			}
			Auth::logout();
			self::redirectToStorefront();
		}

		$state = [
			'error' => '',
			'errors' => [],
			'values' => ['name' => '', 'email' => ''],
		];
		if (!in_array($page, ['login', 'register'], true)) {
			return $state;
		}
		if (Auth::customer() !== null) {
			self::redirectToStorefront();
		}
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
			return $state;
		}
		if (!Csrf::verify((string) ($_POST['csrf_token'] ?? ''))) {
			http_response_code(403);
			$state['error'] = 'คำขอไม่ถูกต้องหรือหมดอายุ กรุณาลองใหม่อีกครั้ง';
			return $state;
		}

		$name = trim((string) ($_POST['name'] ?? ''));
		$email = strtolower(trim((string) ($_POST['email'] ?? '')));
		$password = (string) ($_POST['password'] ?? '');
		$passwordLength = preg_match_all('/./us', $password);
		$state['values'] = ['name' => $name, 'email' => $email];

		if ($page === 'register') {
			$nameLength = preg_match_all('/./us', $name);
			if ($name === '' || $nameLength === false || $nameLength > 80 || strlen($name) > 240) {
				$state['errors']['name'] = 'กรุณากรอกชื่อไม่เกิน 80 ตัวอักษร';
			}
		}
		if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$state['errors']['email'] = 'กรุณากรอกอีเมลให้ถูกต้อง';
		}
		if ($passwordLength === false || $passwordLength < 8 || strlen($password) > 72) {
			$state['errors']['password'] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร และไม่เกิน 72 ไบต์';
		}
		if ($page === 'register' && $password !== (string) ($_POST['password_confirmation'] ?? '')) {
			$state['errors']['password_confirmation'] = 'รหัสผ่านยืนยันไม่ตรงกัน';
		}
		if ($state['errors'] !== []) {
			$state['error'] = 'กรุณาตรวจสอบข้อมูลที่กรอก';
			return $state;
		}

		if ($page === 'register') {
			$passwordHash = password_hash($password, PASSWORD_DEFAULT);
			if ($passwordHash === false) {
				throw new RuntimeException('ไม่สามารถเข้ารหัสรหัสผ่านได้');
			}
			$user = UserRepository::create($name, $email, $passwordHash);
			if ($user === null) {
				$state['errors']['email'] = 'อีเมลนี้มีบัญชีผู้ใช้แล้ว';
				$state['error'] = 'ไม่สามารถสมัครสมาชิกด้วยอีเมลนี้ได้';
				return $state;
			}
			Auth::login($user);
			self::redirectToStorefront();
		}

		$user = UserRepository::findByEmail($email);
		if ($user === null || !password_verify($password, $user['password_hash'])) {
			$state['error'] = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
			return $state;
		}

		Auth::login($user);
		self::redirectToStorefront();
	}
}
