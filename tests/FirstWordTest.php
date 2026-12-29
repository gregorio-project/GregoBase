<?php
use PHPUnit\Framework\TestCase;

class FirstWordTest extends TestCase {
	public function testValues(): void {
		$this->assertSame('solesmes', gb_first_word_value('solesmes', 1));
		$this->assertSame('', gb_first_word_value('solesmes', 0));
		$this->assertSame('sc', gb_first_word_value('sc', '0'));
		$this->assertSame('', gb_first_word_value('unknown', 1));
		$this->assertSame('', gb_first_word_value(null, 1));
		$this->assertSame('', validate_chant_fields(array('initial' => '0', 'first_word' => 'solesmes'))['first_word']);
		$this->assertSame('solesmes', validate_chant_fields(array('initial' => '2', 'first_word' => 'solesmes'))['first_word']);
		$this->assertArrayNotHasKey('first_word', validate_chant_fields(array('initial' => '2')));
	}

	/** @return array<string, array<int, string|int>> */
	public static function styles(): array {
		$g = '(c4) Dó(f)mi(g)nus,(h) me(g)us(f) (::)';
		return array(
			'as typed' => array($g, '', 1, $g),
			'solesmes' => array($g, 'solesmes', 1, '(c4) DO(f)mi(g)nus,(h) me(g)us(f) (::)'),
			'solesmes without initial' => array($g, 'solesmes', 0, $g),
			'caps' => array($g, 'caps', 1, '(c4) DO(f)MI(g)NUS,(h) me(g)us(f) (::)'),
			'sc' => array($g, 'sc', 1, '(c4) D<sc>o</sc>(f)<sc>mi</sc>(g)<sc>nus</sc>,(h) me(g)us(f) (::)'),
			// The first syllable is the initial alone: gregorio has no letter after it
			'solesmes, E-go' => array('(c4) E(f)go(g) sum(h)', 'solesmes', 1, '(c4) E(f)go(g) sum(h)'),
			// A word of one syllable and three letters at most is all in capitals
			'solesmes, Dum' => array('(c4) Dum(f) me(g)', 'solesmes', 1, '(c4) DUM(f) me(g)'),
			'solesmes, notes without text' => array('(c4) Dum,(f)(g) (,) me(g)', 'solesmes', 1, '(c4) DUM,(f)(g) (,) me(g)'),
			'solesmes, Hæc' => array('(c4) Hæc(f) di(g)es(h)', 'solesmes', 1, '(c4) HÆC(f) di(g)es(h)'),
			'solesmes, Quae' => array('(c4) Quae(f) est(g)', 'solesmes', 1, '(c4) QUAE(f) est(g)'),
			"solesmes, H<sp>'ae</sp>c" => array("(c4) H<sp>'ae</sp>c(f) di(g)", 'solesmes', 1, '(c4) HÆC(f) di(g)'),
			'solesmes, Nunc' => array('(c4) Nunc(f) di(g)', 'solesmes', 1, '(c4) NUnc(f) di(g)'),
			'solesmes, two syllables' => array('(c4) De(f)o(g) gra(h)', 'solesmes', 1, '(c4) DE(f)o(g) gra(h)'),
			'solesmes, two words in a syllable' => array('(c4) Et a(f) me(g)', 'solesmes', 1, '(c4) ET a(f) me(g)'),
			'solesmes, short word without initial' => array('(c4) Dum(f) me(g)', 'solesmes', 0, '(c4) Dum(f) me(g)'),
			// The letter after the initial, wherever it is
			'letter' => array($g, 'letter', 1, '(c4) DO(f)mi(g)nus,(h) me(g)us(f) (::)'),
			'letter without initial' => array($g, 'letter', 0, $g),
			'letter, E-go' => array('(c4) E(f)go(g) sum(h)', 'letter', 1, '(c4) E(f)Go(g) sum(h)'),
			'letter, short word' => array('(c4) Dum(f) me(g)', 'letter', 1, '(c4) DUm(f) me(g)'),
			'letter, Hæc' => array("(c4) H<sp>'ae</sp>c(f) di(g)", 'letter', 1, '(c4) HÆc(f) di(g)'),
			'letter, accent' => array('(c4) E(f)ó(g)dem(h) a(g)', 'letter', 1, '(c4) E(f)O(g)dem(h) a(g)'),
			'letter in the next word' => array('(c4) O,(f) (,) quam(g) pul(h)chra(g)', 'letter', 1, '(c4) O,(f) (,) Quam(g) pul(h)chra(g)'),
			'letter, already in capitals' => array('(c4) O(f) Lord(g) my(h)', 'letter', 1, '(c4) O(f) Lord(g) my(h)'),
			'letter, only one' => array('(c4) O(f) (::)', 'letter', 1, '(c4) O(f) (::)'),
			'initial typed in lower case' => array('(c4) a(f)men(g)', 'caps', 1, '(c4) a(f)MEN(g)'),
			'no initial' => array('(c4) a(f)men(g)', 'caps', 0, '(c4) A(f)MEN(g)'),
			'already in capitals' => array('(c4) KY(f)RI(g)E(h) e(f)', 'sc', 1, '(c4) KY(f)RI(g)E(h) e(f)'),
			// The ligatures, typed or not
			'ligature' => array("(c4) L<sp>'ae</sp>(f)t<sp>oe</sp>(g) x(f)", 'caps', 1, '(c4) LÆ(f)TŒ(g) x(f)'),
			'ligature in small capitals' => array("(c4) L<sp>'ae</sp>(f)ta(g)", 'sc', 1, '(c4) L<sc><sp>ae</sp></sc>(f)<sc>ta</sc>(g)'),
			'accent in TeX' => array("(c4) K<v>\\'y</v>(f)ri(g)e(h)", 'solesmes', 1, '(c4) KY(f)ri(g)e(h)'),
			// The styled letters lose their accent, but not the others
			'accent after the letter' => array('(c4) Spí(f)ri(g)tus(h)', 'solesmes', 1, '(c4) SPí(f)ri(g)tus(h)'),
			'accent on the initial' => array('(c4) Ó(f)cu(g)li(h)', 'caps', 1, '(c4) Ó(f)CU(g)LI(h)'),
			'accent without initial' => array('(c4) Ó(f)cu(g)li(h)', 'caps', 0, '(c4) O(f)CU(g)LI(h)'),
			'accent in the word' => array('(c4) Ex(f)al(g)tá(h)bo(h) té(g)', 'caps', 1, '(c4) EX(f)AL(g)TA(h)BO(h) té(g)'),
			'combining accent' => array("(c4) Cœ\u{301}(f)li(g)tum(h)", 'solesmes', 1, '(c4) CŒ(f)li(g)tum(h)'),
			// What isn't a letter of the text stays
			'versicle' => array('(c4) <sp>V/</sp>. De(f)us(g) in(h)', 'caps', 0, '(c4) <sp>V/</sp>. DE(f)US(g) in(h)'),
			'versicle in small capitals' => array('(c4) <sp>V/</sp>. De(f)us(g) in(h)', 'sc', 0, '(c4) <sp>V/</sp>. D<sc>e</sc>(f)<sc>us</sc>(g) in(h)'),
			'<v>, <alt>, translation' => array('(c4) <alt>all</alt>Sa<v>\kern 1mm</v>[holy](f)nc(g) x(h)', 'caps', 0, '(c4) <alt>all</alt>SA<v>\kern 1mm</v>[holy](f)NC(g) x(h)'),
			// Braces and tags
			'braces' => array('(c4) Al(f)l{ú}(g){ia}.(h)', 'sc', 1, '(c4) A<sc>l</sc>(f)<sc>l{u}</sc>(g)<sc>{ia}</sc>.(h)'),
			'crossing braces' => array('(c4) S{an}c(f)', 'sc', 1, '(c4) S<sc>{an}c</sc>(f)'),
			'brace on the first letter' => array('(c4) {S}an(f)ctus(g)', 'solesmes', 1, '(c4) {S}an(f)ctus(g)'),
			'color' => array('(c4) <c>S</c>an(f)ctus(g)', 'solesmes', 1, '(c4) <c>S</c>An(f)ctus(g)'),
			'small capitals already there' => array('(c4) S<sc>an(f)ctus</sc>(g)', 'sc', 1, '(c4) S<sc>an(f)ctus</sc>(g)'),
			// End of the word: a space right after the notes, as for gregorio
			'spaces in the first syllables' => array('(c4) Gló(f)ria Pa(g)tri(h) et(h)', 'caps', 1, '(c4) GLO(f)RIA PA(g)TRI(h) et(h)'),
			'notes without text' => array('(c4) Ky(f)(g)ri(h)e(f) (,) e(g)', 'caps', 1, '(c4) KY(f)(g)RI(h)E(f) (,) e(g)'),
			'comment' => array("(c4) Ky(f)% a\nri(h) e(g)", 'caps', 1, "(c4) KY(f)% a\nri(h) e(g)"),
			// GregorioTeX has no style when the first notes have no text
			'no text' => array('(c4) (f) San(f)ctus(g)', 'caps', 1, '(c4) (f) San(f)ctus(g)'),
			'without clef' => array('San(f)ctus(g) x(h)', 'caps', 1, 'SAN(f)CTUS(g) x(h)'),
			'two spaces' => array('(c4)  San(f)ctus(g) x(h)', 'solesmes', 1, '(c4)  SAn(f)ctus(g) x(h)'),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider('styles')]
	public function testGabc(string $gabc, string $style, int $initial, string $expected): void {
		$this->assertSame($expected, gb_first_word_gabc($gabc, $style, $initial));
	}

	// The accents of the other languages are part of the spelling
	public function testAccentsOfOtherLanguages(): void {
		$this->assertSame('(c4) SÉ(f)rie(g)', gb_first_word_gabc('(c4) Sé(f)rie(g)', 'solesmes', 1, false));
		$this->assertSame('(c4) S<sc>é</sc>(f)<sc>rie</sc>(g)', gb_first_word_gabc('(c4) Sé(f)rie(g)', 'sc', 1, false));
		$this->assertStringContainsString('[243] = 111', gb_first_word_tex('caps')[0]);
		$this->assertStringNotContainsString('[243] = 111', gb_first_word_tex('caps', false)[0]);
	}

	public function testDownload(): void {
		$c = array('id' => 1, 'incipit' => 'Kyrie', 'office-part' => '', 'mode' => '', 'mode_var' => '', 'version' => '', 'transcriber' => '', 'commentary' => '',
			'copyrighted' => 0, 'gabc_verses' => '', 'language' => 'la', 'initial' => 1, 'first_word' => 'solesmes', 'gabc' => json_encode('(c4) Ky(f)ri(g)e(h) (::)'));
		// The style of the chant without option, another one with an option
		$f = gb_gabc_file($c, array(), array());
		$this->assertStringEndsWith("%%\n(c4) KY(f)ri(g)e(h) (::)\n", $f);
		$this->assertStringNotContainsString('% options', $f);
		$f = gb_gabc_file($c, array(), array(), null, false, array('firstword-none'));
		$this->assertStringStartsWith("% options: firstword-none\n", $f);
		$this->assertStringEndsWith("%%\n(c4) Ky(f)ri(g)e(h) (::)\n", $f);
		$this->assertStringEndsWith("%%\n(c4) KY(f)RI(g)E(h) (::)\n", gb_gabc_file($c, array(), array(), null, false, array('firstword-caps')));
		// Without initial, no letter in capitals
		$this->assertStringStartsWith("% options: firstword-none\n", gb_gabc_file(array('initial' => 0, 'first_word' => '') + $c, array(), array(), null, false, array('firstword-solesmes')));
		// After the options on the text
		$c['gabc'] = json_encode('(c4) Iam(f) (::)');
		$this->assertStringEndsWith("%%\n(c4) JAM(f) (::)\n", gb_gabc_file(array('first_word' => 'caps') + $c, array(), array(), null, false, gb_parse_gabc_options('j')) ?? '');
		$this->assertFalse(gb_parse_gabc_options('firstword-caps,firstword-sc'));
		// Only the first element
		$c['gabc'] = json_encode(array(array('tex', 'x', array()), array('gabc', 'Ky(f)', array()), array('gabc', 'Chri(f)', array())));
		$this->assertStringEndsWith("%%\nKY(f)\n", gb_gabc_file($c, array(), array(), 1));
		$this->assertStringEndsWith("%%\nChri(f)\n", gb_gabc_file($c, array(), array(), 2));
		$this->assertStringNotContainsString('% options', gb_gabc_file($c, array(), array(), 2, false, array('firstword-caps')));
	}

	// The rendering has the same style as the GABC
	public function testEffective(): void {
		$this->assertSame('caps', gb_first_word_effective('(c4) Qui(f) me(g)', 'solesmes', 1));
		$this->assertSame('letter', gb_first_word_effective('(c4) Qui(f) me(g)', 'letter', 1));
		$this->assertSame('', gb_first_word_effective('(c4) Qui(f) me(g)', 'letter', 0));
		$this->assertSame('syllable', gb_first_word_effective('(c4) Laus(f) ti(g)bi(h)', 'solesmes', 1));
		$this->assertSame('', gb_first_word_effective('(c4) Qui(f) me(g)', 'solesmes', 0));
		$this->assertSame('sc', gb_first_word_effective('(c4) Qui(f) me(g)', 'sc', 0));
	}

	public function testForm(): void {
		global $GB_GABC_OPTIONS;
		$this->assertSame('First word: Solesmes style', $GB_GABC_OPTIONS['firstword-solesmes']['label']);
		$this->assertSame('First word: one letter after initial', $GB_GABC_OPTIONS['firstword-letter']['label']);
		$this->assertSame('First word: in small capitals', $GB_GABC_OPTIONS['firstword-sc']['label']);
		$this->assertStringContainsString('class="help"', gb_gabc_options_selects());
		$this->assertStringNotContainsString('class="help"', gb_gabc_options_selects(array(), array('firstword' => array('firstword-caps' => 'X'))));
	}

	public function testTex(): void {
		$this->assertSame(array('', '', ''), gb_first_word_tex(''));
		$this->assertStringContainsString('{firstsyllableinitial}{\addfontfeature{RawFeature={+gbnoacute;+gbcaps}}}', gb_first_word_tex('syllable')[1]);
		$this->assertSame(array('', '', ''), gb_first_word_tex('letter'));
		$this->assertStringContainsString('gbcaps', gb_first_word_tex('caps')[0]);
		$this->assertSame(array('', "\\grechangestyle{firstword}{\\addfontfeature{RawFeature={+smcp}}}\n", "\\grechangestyle{firstword}{}\n"), gb_first_word_tex('sc', false));
	}
}
