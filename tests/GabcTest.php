<?php
use PHPUnit\Framework\TestCase;

// GABC files as downloaded and exported (include/gabc.php)
final class GabcTest extends TestCase
{
	private const SOURCES = array(
		3 => array('title' => 'Liber usualis', 'year' => 1961),
		7 => array('title' => 'Graduale romanum', 'year' => 1974),
	);

	private static function chant(array $c = array()): array
	{
		return $c + array(
			'id' => 42,
			'incipit' => 'Ave Maria',
			'office-part' => 'an',
			'mode' => '1',
			'mode_var' => 'f',
			'version' => '',
			'transcriber' => '',
			'commentary' => '',
			'copyrighted' => 0,
			'gabc' => json_encode('(c4) A(f)ve(g) Ma(h)ri(g)a(f) (::)'),
			'gabc_verses' => '',
		);
	}

	public function testAnnotations(): void
	{
		$this->assertSame('Ant.', gb_usage_annotation(self::chant()));
		$this->assertSame('', gb_usage_annotation(self::chant(array('office-part' => 'al'))));
		$this->assertSame('1 f.', gb_mode_annotation(self::chant()));
		$this->assertSame('T. pereg.', gb_mode_annotation(self::chant(array('mode' => 'p', 'mode_var' => ''))));
		$this->assertSame('T. irreg.', gb_mode_annotation(self::chant(array('mode' => 'i', 'mode_var' => ''))));
		$this->assertSame('D.', gb_mode_annotation(self::chant(array('mode' => 'd', 'mode_var' => ''))));
		$this->assertSame('3 b.', gb_mode_annotation(self::chant(array('mode' => '3', 'mode_var' => 'b.'))));
		$this->assertSame('', gb_mode_annotation(self::chant(array('mode' => '', 'mode_var' => ''))));
	}

	public function testFile(): void
	{
		$cs = array(array('source' => 3, 'page' => '12'), array('source' => 7, 'page' => '3'), array('source' => 99, 'page' => '1'));
		$expected = "% https://example.org/chant.php?id=42\n"
			."name: Ave Maria;\n"
			."office-part: Antiphona;\n"
			."mode: 1;\n"
			."mode-differentia: f;\n"
			."annotation: Ant.;\n"
			."annotation: 1 f.;\n"
			."book: Liber usualis, 1961, p. 12 & Graduale romanum, 1974, p. 3;\n"
			."%%\n"
			."(c4) A(f)ve(g) Ma(h)ri(g)a(f) (::)\n";
		$this->assertSame($expected, gb_gabc_file(self::chant(), $cs, self::SOURCES, null, false, array(), 'https://example.org/chant.php?id=42'));
	}

	public function testHeaderOnOneLine(): void
	{
		$f = gb_gabc_file(self::chant(array('commentary' => "Ps. 44\r\n  verse 2", 'transcriber' => 'A. B.')), array(), self::SOURCES);
		$this->assertStringContainsString("transcriber: A. B.;\ncommentary: Ps. 44 verse 2;\n", $f);
	}

	public function testNabc(): void
	{
		$f = gb_gabc_file(self::chant(array('gabc' => json_encode('(c4) A(f|vi)ve(g|ta) (::)'))), array(), self::SOURCES);
		$this->assertStringContainsString("nabc-lines: 1;\n%%\n", $f);
	}

	public function testVersesAfterTheLastElement(): void
	{
		// Issue #20: the verses follow the last GABC element, not each one
		$c = self::chant(array(
			'gabc' => json_encode(array(array('gabc', '(c4) A(f) (::)'), array('tex', '\\par'), array('gabc', '(c4) B(g) (::)'))),
			'gabc_verses' => '2. Se(f)cun(g)da(h) (::)',
		));
		$this->assertNull(gb_gabc_file($c, array(), self::SOURCES), 'a list of elements needs an element number');
		$this->assertStringEndsWith("%%\n(c4) A(f) (::)\n", gb_gabc_file($c, array(), self::SOURCES, 1));
		$this->assertStringEndsWith("%%\n(c4) B(g) (::)\n2. Se(f)cun(g)da(h) (::)\n", gb_gabc_file($c, array(), self::SOURCES, 2));
		$this->assertStringEndsWith("%%\n(c4) B(g) (::)\n", gb_gabc_file($c, array(), self::SOURCES, 2, true));
		$this->assertNull(gb_gabc_file($c, array(), self::SOURCES, 3));
		$this->assertSame(array('(c4) A(f) (::)', '(c4) B(g) (::)'), gb_chant_gabcs($c));
	}

	public function testNoFile(): void
	{
		$this->assertNull(gb_gabc_file(self::chant(array('copyrighted' => 1)), array(), self::SOURCES));
		$this->assertNull(gb_gabc_file(self::chant(array('gabc' => json_encode(''))), array(), self::SOURCES));
		$this->assertNull(gb_gabc_file(self::chant(array('gabc' => 'not json')), array(), self::SOURCES));
	}

	public function testOptions(): void
	{
		global $GB_GABC_OPTIONS;
		$saved = $GB_GABC_OPTIONS;
		$GB_GABC_OPTIONS['upper'] = array('label' => 'Upper case', 'apply' => fn($g, $c) => strtoupper($g));
		try {
			$this->assertSame(array('upper'), gb_parse_gabc_options(' upper,upper,'));
			$this->assertSame(array(), gb_parse_gabc_options(''));
			$this->assertFalse(gb_parse_gabc_options('upper,unknown'));
			$f = gb_gabc_file(self::chant(), array(), self::SOURCES, null, false, array('upper'));
			$this->assertStringStartsWith("% options: upper\n", $f);
			$this->assertStringEndsWith("%%\n(C4) A(F)VE(G) MA(H)RI(G)A(F) (::)\n", $f);
		} finally {
			$GB_GABC_OPTIONS = $saved;
		}
	}

	public function testFileNames(): void
	{
		$this->assertSame('an--ave_maria', gb_chant_filename(self::chant()));
		$this->assertSame('in--gaudeamus_omnes--solesmes_1961', gb_chant_filename(self::chant(array('office-part' => 'in', 'incipit' => 'Gaudeámus ómnes', 'version' => 'Solesmes 1961'))));
		$this->assertSame('salve-regina-caeli', gb_chant_filename(self::chant(array('office-part' => '', 'incipit' => 'Salve, Regína cæli', 'version' => '')), '-'));
		$this->assertSame('chant_42', gb_chant_filename(self::chant(array('office-part' => '', 'incipit' => '', 'version' => ''))));
	}

	public function testMgabcKind() {
		$std = '\\grechangedim{linepunctummorashift}{-0.02 cm}{scalable}'."\r\n".'\\gresetclivisalignment{never}';
		$k = function($list) { return gb_mgabc_kind(array('gabc' => json_encode($list))); };
		$this->assertNull(gb_mgabc_kind(array('gabc' => json_encode('(c4) A(f)'))));
		$this->assertSame('standard', $k(array(array('tex', $std, new stdClass()), array('gabc', '(c4) A(f)', new stdClass()))));
		$this->assertSame('settings', $k(array(array('tex', $std.'\\gresetlastline{justified}'), array('gabc', '(c4) A(f)'))));
		$this->assertSame('parts', $k(array(array('gabc', '(c4) A(f)'), array('gabc', '(c4) B(g)'))));
		$this->assertSame('parts', $k(array(array('tex', $std), array('gabc', '(c4) A(f)'), array('tex', $std), array('gabc', '(c4) B(g)'))));
		$this->assertSame('text', $k(array(array('tex', $std), array('gabc', '(c4) A(f)'), array('tex', '{\\it Repetitur} Crux'))));
	}
}
