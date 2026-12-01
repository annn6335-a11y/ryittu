<?php

final class Csrf
{
	public static function verify(?string $token): bool
	{
		$sessionToken = $_SESSION['csrf_token'] ?? null;
		return is_string($sessionToken) && $sessionToken !== '' && is_string($token) && hash_equals($sessionToken, $token);
	}
}