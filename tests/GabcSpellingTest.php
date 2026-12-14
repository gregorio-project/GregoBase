<?php
use PHPUnit\Framework\TestCase;

// Spelling options of the GABC download (include/gabc_spelling.php)
final class GabcSpellingTest extends TestCase
{
	public function testJ(): void
	{
		$this->assertSame('(c4) JE(f)su(g) e(h)jus(g) cu(f)jus(g) ad(f)ju(g)tor(h) E{ja}(f)', gb_spelling_j('(c4) IE(f)su(g) e(h)ius(g) cu(f)ius(g) ad(f)iu(g)tor(h) E{ia}(f)'));
		// Vowel i: Ma-rí-a, allelúia, quia, quiéscit, Venántii
		$g = 'Ma(f)rí(g)a(h) al(f)le(g)lú(h)ia.(g) Al(f)le(g)lu(h)ia(g) qui(f)a(g) quí(f)es(g)cit(h) Ve(f)nán(g)ti(h)i(g) fi(f)lii(g)';
		$this->assertSame($g, gb_spelling_j($g));
		$this->assertSame('<b>J</b>am(f)', gb_spelling_j('<b>I</b>am(f)'));
	}

	public function testI(): void
	{
		$this->assertSame('Ie(f)sus(g) e(h)ius(g) <i>ij.</i>(::) iij.(g)', gb_spelling_i('Je(f)sus(g) e(h)jus(g) <i>ij.</i>(::) iij.(g)'));
	}

	public function testV(): void
	{
		$this->assertSame('vos(f) no(g)vus(h) sil(f)vae(g) vul(h)tus(g) Ve(f)ni(g)', gb_spelling_v('uos(f) no(g)uus(h) sil(f)uae(g) uul(h)tus(g) Ue(f)ni(g)'));
		$g = 'qui(f) san(g)guis(h) su(f)á(g)vis(h) tu(f)us(g) lin(f)gua(g)';
		$this->assertSame($g, gb_spelling_v($g));
	}

	public function testU(): void
	{
		// <v> (verbatim TeX) and <sp>V/</sp> stay
		$this->assertSame('uos(f) <v>\vspace{1em}</v> <sp>V/</sp>.(::) U(f)ir(g)', gb_spelling_u('vos(f) <v>\vspace{1em}</v> <sp>V/</sp>.(::) V(f)ir(g)'));
	}

	public function testLigatures(): void
	{
		$this->assertSame('cæ(f)lum(g) sǽ(f)cu(g)la(h) PRÆ(f)sta(g) cœ(f)pit(g) obœ́(f)di(g)unt(h)', gb_spelling_lig('cae(f)lum(g) saé(f)cu(g)la(h) PRAE(f)sta(g) coe(f)pit(g) oboé(f)di(g)unt(h)'));
		// Not across syllables, nor across a tag
		$g = 'Mi(f)cha(g)el(h) po(f)é(g)ta(h) <b>A</b>e(f)';
		$this->assertSame($g, gb_spelling_lig($g));
	}

	public function testNoLigatures(): void
	{
		$this->assertSame('caelum(f) saé(f)cu(g)la(h) PRAE(f)sta(g) Prae(f)sta(g) coe(f)pit(g) Ma(f)ríae(g) caé(g)li(h)', gb_spelling_nolig("cælum(f) sǽ(f)cu(g)la(h) PRÆ(f)sta(g) Præ(f)sta(g) cœ(f)pit(g) Ma(f)rí<sp>ae</sp>(g) c<sp>'ae</sp>(g)li(h)"));
	}

	public function testAccents(): void
	{
		$this->assertSame("Do(f)mi(g)nus(h) sæ(f)cu(g)la(h) c<sp>ae</sp>(g)li(h)", gb_spelling_noaccents("Dó(f)mi(g)nus(h) sǽ(f)cu(g)la(h) c<sp>'ae</sp>(g)li(h)"));
		// Several syllables under one note in the psalm verses: Glória has three
		$this->assertSame('Dó(f)mi(g)nus(h) De(f)us(g) Gló(h)ria(g) Pa(f)tri,(g) e(f)ius(g) Jo(f)ánnes(g) Fí-(f) li(g)o(h) quí(f)es(g)cit(h)', gb_spelling_accents3('Dó(f)mi(g)nus(h) Dé(f)us(g) Gló(h)ria(g) Pá(f)tri,(g) é(f)ius(g) Jo(f)ánnes(g) Fí-(f) li(g)o(h) quí(f)es(g)cit(h)'));
	}

	public function testOnlyTheText(): void
	{
		// Notes, NABC, comments, <alt>, translations: unchanged
		$g = "(c4) Iam(f|vi) % iam (iam)\nae(gh[alt:ae]) Ve<alt>Iam uos</alt>(f)ni[Venit iam](g)te(h)";
		$this->assertSame("(c4) Jam(f|vi) % iam (iam)\næ(gh[alt:ae]) Ve<alt>Iam uos</alt>(f)ni[Venit iam](g)te(h)", gb_spelling_lig(gb_spelling_j($g)));
	}

	public function testLatin(): void
	{
		$this->assertTrue(gb_spelling_is_latin('(c4) Ky(f)ri(g)e(h) e(f)lé(g)i(h)son.(g) Qui(f) est(g) in(h) cæ(g)lis(f) de(g) la(h)'));
		$this->assertFalse(gb_spelling_is_latin('(c4) In(f) the(g) be(h)gin(g)ning(f) was(g) the(h) Word(g)'));
		$this->assertFalse(gb_spelling_is_latin('(c4) Gloi(f)re(g) à(h) Dieu(g)'));
	}

	public function testOptions(): void
	{
		$this->assertSame(array('j', 'v', 'lig'), gb_parse_gabc_options('lig,v,j'));
		$this->assertSame(array('j', 'lig'), gb_parse_gabc_options(array('', 'lig', 'j', '')));
		$this->assertFalse(gb_parse_gabc_options('i,j'));
		$this->assertFalse(gb_parse_gabc_options('noaccents,accents3'));
		$this->assertFalse(gb_parse_gabc_options(array(array('j'))));
		$c = array('id' => 1, 'incipit' => 'Iam', 'office-part' => '', 'mode' => '', 'mode_var' => '', 'version' => '', 'transcriber' => '', 'commentary' => '', 'copyrighted' => 0, 'gabc_verses' => '');
		$f = gb_gabc_file($c + array('gabc' => json_encode('(c4) Iam(f) uos(g)')), array(), array(), null, false, array('j', 'v'));
		$this->assertStringStartsWith("% options: j, v\n", $f);
		$this->assertStringEndsWith("%%\n(c4) Jam(f) vos(g)\n", $f);
		$f = gb_gabc_file($c + array('gabc' => json_encode('(c4) the(f) Word(g) was(h) John(g)')), array(), array(), null, false, array('j'));
		$this->assertStringStartsWith("% options: none (not applied, the text doesn't look like Latin: j)\n", $f);
		$this->assertStringEndsWith("John(g)\n", $f);
	}
}
