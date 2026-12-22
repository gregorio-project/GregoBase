<?php
use PHPUnit\Framework\TestCase;

class RenderVersesTest extends TestCase {
	public function testVersesOfTheRenderings() {
		$c = array('gabc_verses' => 'gv', 'tex_verses' => 'tv');
		// Both: the noted verses in the full rendering, the TeX ones in "1st verse only"
		$this->assertSame(array('gv', ''), gb_render_verses($c));
		$this->assertSame(array('', 'tv'), gb_render_verses($c, true));
		// Only gabc_verses
		$c['tex_verses'] = null;
		$this->assertSame(array('gv', ''), gb_render_verses($c));
		$this->assertSame(array('', ''), gb_render_verses($c, true));
		// Only tex_verses
		$c = array('gabc_verses' => '', 'tex_verses' => 'tv');
		$this->assertSame(array('', 'tv'), gb_render_verses($c));
		$this->assertSame(array('', ''), gb_render_verses($c, true));
		// None
		$this->assertSame(array('', ''), gb_render_verses(array('gabc_verses' => null, 'tex_verses' => null), true));
	}
}
