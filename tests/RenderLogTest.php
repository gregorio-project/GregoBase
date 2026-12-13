<?php
use PHPUnit\Framework\TestCase;

class RenderLogTest extends TestCase {
	public function testInvalidUtf8IsReplaced() {
		// gregorio quotes the first byte of a character it doesn't recognize
		$log = gb_render_log_text(array("error:unrecognized character: \"\xC2\"", 'é'));
		$this->assertTrue(mb_check_encoding($log, 'UTF-8'));
		$this->assertStringEndsWith("\né", $log);
	}

	public function testLongLogsAreCutBetweenCharacters() {
		$log = gb_render_log_text(array(str_repeat('é', 15000)));
		$this->assertTrue(mb_check_encoding($log, 'UTF-8'));
		$this->assertLessThanOrEqual(20000 + 6, strlen($log));
		$this->assertStringEndsWith("\n[...]", $log);
	}
}
