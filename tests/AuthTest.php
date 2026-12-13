<?php
use PHPUnit\Framework\TestCase;

// Passwords (include/auth.php): current hashes and those imported from WordPress
final class AuthTest extends TestCase
{
	public function testCurrentHash(): void
	{
		$h = gb_hash_password('Kyrie eleison');
		$this->assertTrue(gb_check_password('Kyrie eleison', $h));
		$this->assertFalse(gb_check_password('Kyrie eleisoN', $h));
		$this->assertFalse(gb_password_needs_rehash($h));
	}

	public function testPhpass(): void
	{
		// Reference hashes made with passlib (phpass "portable" hashes of WordPress before 6.8)
		$this->assertTrue(gb_check_password('Kyrie eleison', '$P$BabcdefghZHe5n2HaBEaRk8Ys8nxSU.'));
		$this->assertFalse(gb_check_password('Kyrie eleisoN', '$P$BabcdefghZHe5n2HaBEaRk8Ys8nxSU.'));
		$this->assertTrue(gb_check_password('pässwörd', '$P$612345678n2j1AbxM7nVNCZuaU0uGr/'));
		$this->assertTrue(gb_password_needs_rehash('$P$BabcdefghZHe5n2HaBEaRk8Ys8nxSU.'));
		// Malformed settings never match
		$this->assertFalse(gb_check_password('x', '$P$Babc'));
		$this->assertFalse(gb_check_password('x', '$P$!abcdefghZHe5n2HaBEaRk8Ys8nxSU.'));
	}

	public function testWordPress68(): void
	{
		// WordPress 6.8+: "$wp" + bcrypt of base64(HMAC-SHA384(password, "wp-sha384"))
		$pre = base64_encode(hash_hmac('sha384', 'Gloria Patri', 'wp-sha384', true));
		$h = '$wp'.password_hash($pre, PASSWORD_BCRYPT, array('cost' => 4));
		$this->assertTrue(gb_check_password('Gloria Patri', $h));
		$this->assertFalse(gb_check_password('Gloria patri', $h));
		$this->assertTrue(gb_password_needs_rehash($h));
	}

	public function testMd5(): void
	{
		$this->assertTrue(gb_check_password('test', md5('test')));
		$this->assertFalse(gb_check_password('Test', md5('test')));
		$this->assertTrue(gb_password_needs_rehash(md5('test')));
	}

	public function testRefused(): void
	{
		$this->assertFalse(gb_check_password('', ''));
		$this->assertFalse(gb_check_password(str_repeat('a', 4097), gb_hash_password(str_repeat('a', 4097))));
	}

	public function testPasswordProblems(): void
	{
		$this->assertNotSame('', gb_password_problem('short'));
		$this->assertNotSame('', gb_password_problem('Benedictus', 'benedictus'));
		$this->assertSame('', gb_password_problem('Benedictus qui venit', 'benedictus'));
	}

	public function testSafeRedirect(): void
	{
		$_SERVER['SCRIPT_NAME'] = '/index.php';
		$this->assertSame('/scores', gb_safe_redirect_target('https://evil.example/'));
		$this->assertSame('/scores', gb_safe_redirect_target('//evil.example/'));
		$this->assertSame('chant.php?id=3', gb_safe_redirect_target('chant.php?id=3'));
	}
}
