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

	public function testCjkFallbackOnlyForCjkChants() {
		// The gabc column is JSON, with \uXXXX escapes
		$zh = array('gabc' => json_encode('(c4)天(f) 皇(g)'), 'language' => 'zh');
		$this->assertSame(array('Noto Serif CJK TC:mode=node;'), gb_font_fallbacks($zh));
		$this->assertStringContainsString('fallback=gbfallback', gb_main_font_tex($zh));
		$ja = array('gabc' => json_encode(array(array('gabc', '(c4)あ(f)'))), 'language' => 'ja');
		$this->assertSame(array('Noto Serif CJK JP:mode=node;'), gb_font_fallbacks($ja));
		$vi = array('gabc' => json_encode('(c4)Bao(e) miệng(e)'), 'language' => 'vi');
		$this->assertSame(array(), gb_font_fallbacks($vi));
		$this->assertSame('\setmainfont{Libertinus Serif}', gb_main_font_tex($vi));
	}

	public function testMissingCharactersOfTheLog() {
		$log = tempnam(sys_get_temp_dir(), 'log');
		file_put_contents($log, "Missing character: There is no 天 (U+5929) in font LibertinusSerif:mode=node;!\n"
			."Missing character: There is no 天 (U+5929) in font LibertinusSerif:mode=node;!\nother\n"
			."Missing character: There is no x (U+0078) in font nullfont!\n"
			."Missing character: There is no - (U+002D) in font greciliae!\n"
			."Missing character: There is no - (U+002D) in font [/usr/share/fonts/LibertinusSerif-Italic.otf]:mode=node;!\n");
		$this->assertSame(array('天 (U+5929) in LibertinusSerif', '- (U+002D) in greciliae, LibertinusSerif-Italic'), tex_log_missing_chars($log));
		unlink($log);
	}

	public function testWaitText() {
		$this->assertSame('less than a minute', gb_duration_text(30));
		$this->assertSame('about 1 minute', gb_duration_text(70));
		$this->assertSame('about 3 minutes', gb_duration_text(170));
		$this->assertSame('about 2 hours', gb_duration_text(7000));
		$this->assertSame('about 3 days', gb_duration_text(260000));
		$this->assertSame('Waiting to be rendered (12 scores before it, about 2 minutes)… This page will reload by itself once it is done.',
			gb_render_wait_text('queued', 12, 130));
		$this->assertStringStartsWith('Waiting to be rendered…', gb_render_wait_text('queued', 0, 10));
		$this->assertStringStartsWith('Rendering in progress', gb_render_wait_text('running', 0, 5));
		$this->assertSame('', gb_render_wait_text('done', 0, 0));
	}

	public function testRenderStatusRoute() {
		$this->assertSame(array('chant_render_status', array('id' => '5')), gb_route('chant/5/render-status'));
		$this->assertSame(array('robots', array()), gb_route('robots.txt'));
		$this->assertStringContainsString("Disallow: /\n", gb_robots_txt(true));
		$this->assertStringNotContainsString("Disallow: /", gb_robots_txt(false));
	}

	public function testDirectluaWithoutActiveCharacters() {
		// babel (latin) makes " and ~ active in the document: a \directlua that has one fails, and LuaTeX
		// goes on without it (the sandbox was never loaded that way)
		preg_match_all('/\\\\directlua\{.*\}/', (string)file_get_contents(__DIR__.'/../include/render.php'), $m);
		$this->assertNotEmpty($m[0]);
		foreach($m[0] as $lua) {
			$this->assertDoesNotMatchRegularExpression('/["~]/', $lua);
		}
	}
}
