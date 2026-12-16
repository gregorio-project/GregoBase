<?php
use PHPUnit\Framework\TestCase;

// List of the administrators and editors on the page /roles (include/pages.php)
final class TeamTest extends TestCase {
	public function testListsByRoleWithTheDisplayName(): void {
		$html = gb_team_html(array(
			array('login' => 'a', 'display_name' => 'Anne <A>', 'role' => 'admin'),
			array('login' => 'bob', 'display_name' => ' ', 'role' => 'editor'),
			array('login' => 'c', 'display_name' => 'C', 'role' => 'contributor'),
		));
		$this->assertStringContainsString('<li>Anne &lt;A&gt;</li>', $html);
		$this->assertStringContainsString('<li>bob</li>', $html);
		$this->assertStringNotContainsString('<li>C</li>', $html);
		$this->assertLessThan(strpos($html, 'Editors'), strpos($html, 'Administrators'));
	}

	public function testEmptyRole(): void {
		$this->assertStringContainsString('None for now.', gb_team_html(array()));
	}
}
