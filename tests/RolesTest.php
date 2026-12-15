<?php
use PHPUnit\Framework\TestCase;

// Roles and rights (include/auth.php, pages/roles.md)
final class RolesTest extends TestCase {
	private function user($role, $id = 7) {
		return (object)array('ID' => $id, 'role' => $role);
	}

	public function testEachRoleHasTheRightsOfTheOnesBefore(): void {
		$this->assertFalse(gb_can($this->user('contributor'), 'editorial'));
		$this->assertFalse(gb_can($this->user('contributor'), 'accounts'));
		$this->assertTrue(gb_can($this->user('editor'), 'editorial'));
		$this->assertFalse(gb_can($this->user('editor'), 'accounts'));
		$this->assertTrue(gb_can($this->user('admin'), 'editorial'));
		$this->assertTrue(gb_can($this->user('admin'), 'accounts'));
	}

	public function testRowsOfTheUsersTable(): void {
		$this->assertTrue(gb_can(array('id' => 3, 'role' => 'editor'), 'editorial'));
		$this->assertFalse(gb_can(array('id' => 3, 'role' => 'contributor'), 'editorial'));
	}

	public function testNobodyElse(): void {
		$this->assertFalse(gb_can(null, 'editorial'));
		$this->assertFalse(gb_can($this->user('admin', 0), 'accounts')); // logged out
		$this->assertFalse(gb_can($this->user('owner'), 'editorial'));   // unknown role
		$this->assertFalse(gb_can($this->user('admin'), 'no-such-right'));
	}

	public function testEveryRightNeedsAKnownRole(): void {
		foreach(GB_RIGHTS as $right => $role) $this->assertArrayHasKey($role, GB_ROLES, $right);
	}
}
