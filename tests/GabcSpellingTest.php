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

	public function testGuessLanguage(): void
	{
		$this->assertSame('la', gb_guess_language(gb_gabc_lyrics('(c4) Be(f)á(g)ti(h) qui(f) ha(g)bi(h)tant(g) in(f) do(g)mo(h) tu(g)a,(f) Dó(g)mi(h)ne(g)'))[0]);
		$this->assertSame('en', gb_guess_language(gb_gabc_lyrics('(c4) In(f) the(g) be(h)gin(g)ning(f) was(g) the(h) Word,(g) and(f) the(g) Word(h) was(g) with(f) God(g)'))[0]);
		$this->assertSame('fr', gb_guess_language('Voici le jour que fit le Seigneur, pour nous allégresse et joie')[0]);
		$this->assertSame('vi', gb_guess_language('Lạy Nữ Vương, Mẹ rất nhân lành')[0]);
		// O, et, de, est are Latin words too; too short: no guess
		$this->assertSame('la', gb_guess_language('O sacrum convivium in quo Christus sumitur, et mens impletur gratia')[0]);
		$this->assertNull(gb_guess_language('Ave')[0]);
		// Headers typed before %% aren't lyrics
		$this->assertSame('Kyrie', trim(gb_gabc_lyrics("name: the font with the width;\n%%\n(c4) Ky(f)rie(g)")));
	}

	public function testLanguages(): void
	{
		$this->assertSame(array('la'), gb_chant_languages(array()));
		$this->assertSame(array('la', 'fr'), gb_chant_languages(array('language' => 'la,fr')));
		$this->assertTrue(gb_chant_is_latin(array('language' => 'la')));
		$this->assertFalse(gb_chant_is_latin(array('language' => 'la,fr')));
		$this->assertSame('Latin and French', gb_languages_label(array('la', 'fr')));
		$this->assertSame('fr,la', gb_language_value(array('fr', 'la')));
		$this->assertSame('en', gb_language_value(array('en', '')));
		$this->assertSame('la', gb_language_value(array('la', 'la')));
		$this->assertSame('la', gb_language_value(''));
		$this->assertNull(gb_language_value(array('xx')));
		$this->assertNull(gb_language_value(array('la', 'fr', 'en')));
		$this->assertSame(array('fr', 'la'), gb_guess_languages('Te decet laus, te decet hymnus, tibi gloria Deo Patri et Filio, cum Sancto Spiritu, in saecula saeculorum. '
			.'A toi la louange, à toi la gloire, à toi le chant qui nous convient, à Dieu le Père et au Fils, avec le Saint-Esprit dans les siècles des siècles, pour nous et pour vous, dans le ciel et sur la terre, il est notre Dieu.'));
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
		$f = gb_gabc_file($c + array('gabc' => json_encode('(c4) Iam(f) the(f) Word(g) was(h) John(g)'), 'language' => 'la,en'), array(), array(), null, false, array('j'));
		$this->assertStringStartsWith("% options: none (not applied to a text in Latin and English: j)\n", $f);
		$this->assertStringEndsWith("John(g)\n", $f);
	}

	public function testNoNabc(): void
	{
		$this->assertSame('(c4) Al(fgh)le(e)lu(hih)ia.(f) (::)', gb_gabc_nonabc('(c4) Al(fg|vi|h|pu)le(e|tsMlsi4pe>hk)lu(hih|//to)ia.(f) (::)'));
		// Text, comments, <v> and <alt> keep their pipes; a nabc-lines header before %% goes
		$g = "name: X;\nnabc-lines: 1;\n%%\n(c4) A<v>a|b</v>(f|vi) % (g|pu)\nB<alt>x|y</alt>(g|pu)";
		$this->assertSame("name: X;\n%%\n(c4) A<v>a|b</v>(f) % (g|pu)\nB<alt>x|y</alt>(g)", gb_gabc_nonabc($g));
		$this->assertSame('(c4) A(f) B(g', gb_gabc_nonabc('(c4) A(f|vi) B(g|pu'));
		$c = array('id' => 1, 'incipit' => 'Hello', 'office-part' => '', 'mode' => '', 'mode_var' => '', 'version' => '', 'transcriber' => '', 'commentary' => '', 'copyrighted' => 0, 'gabc_verses' => '', 'language' => 'en');
		$f = gb_gabc_file($c + array('gabc' => json_encode('(c4) Hel(f|vi)lo(g|pu)')), array(), array(), null, false, gb_parse_gabc_options('nonabc'));
		$this->assertStringStartsWith("% options: nonabc\n", $f);
		$this->assertStringNotContainsString('nabc-lines', $f);
		$this->assertStringEndsWith("%%\n(c4) Hel(f)lo(g)\n", $f);
		$this->assertStringContainsString('nabc-lines: 1;', gb_gabc_file($c + array('gabc' => json_encode('(c4) Hel(f|vi)lo(g|pu)')), array(), array()));
	}

	public function testNoHeights(): void
	{
		// The forced heights go, in the notes only; the episemata, their side and the ledger lines drawn stay
		$g = '(c4) Ad(f_[oh:h]) te(g_0[uh:l]) le(h_[oh:h{]g_[oh:}]) va(e[ll:1]_ c[hl:0]) vi(f_[oh}]) (::) '
			.'A(f[oll:1]) B(g\'1.0) C(h_[oh:h+2.87mm]) D(g_[oh:m{]f_[oh:}]) % (f[oh:h])'."\n".'E<v>[oh:h]</v>(f[uh:m])';
		$this->assertTrue(gb_has_forced_heights($g));
		$this->assertSame('(c4) Ad(f_) te(g_0) le(h_g_) va(e_ c) vi(f_) (::) '
			.'A(f[oll:1]) B(g\'1.0) C(h_) D(g_f_) % (f[oh:h])'."\n".'E<v>[oh:h]</v>(f)', gb_gabc_noheights($g));
		$this->assertFalse(gb_has_forced_heights('(c4) A(f_0[oll:1]) % (f[oh:h])'));
		$this->assertSame(array('j', 'noheights'), gb_parse_gabc_options('noheights,j'));
		$c = array('id' => 1, 'incipit' => 'Hello', 'office-part' => '', 'mode' => '', 'mode_var' => '', 'version' => '', 'transcriber' => '', 'commentary' => '', 'copyrighted' => 0, 'gabc_verses' => 'V(f[ll:1]_)', 'language' => 'en');
		$f = gb_gabc_file($c + array('gabc' => json_encode('(c4) Hel(f_[oh:h])lo(g)')), array(), array(), null, false, gb_parse_gabc_options('noheights'));
		$this->assertStringStartsWith("% options: noheights\n", $f);
		$this->assertStringEndsWith("%%\n(c4) Hel(f_)lo(g)\nV(f_)\n", $f);
	}

	public function testUserOptions(): void
	{
		$this->assertSame(array('j', 'lig', 'noheights'), gb_user_gabc_options(array('gabc_options' => 'noheights,lig,j')));
		$this->assertSame(array('v'), gb_user_gabc_options(array('gabc_options' => 'v,gone')));
		$this->assertSame(array(), gb_user_gabc_options(array('gabc_options' => 'i,j')));
		$this->assertSame(array(), gb_user_gabc_options(array('gabc_options' => '')));
		$html = gb_gabc_options_selects(array('j'), array('ij' => array('i' => 'I', 'j' => 'J'), 'rhythm' => array('noheights' => 'X')));
		$this->assertStringContainsString('<option value="j" selected="selected">J</option>', $html);
		$this->assertStringContainsString('<option value="">Rhythmic signs: as is</option>', $html);
		$this->assertSame(2, substr_count($html, '<select'));
	}

	public function testNoRhythm(): void
	{
		$g = "(c4) Ad(f_[oh:h]) te(g_0[uh:l]) le(h_g_') va(e.[ll:1] c..) vi(f'0_1.1) (::) "
			."A(f[alt:a_b.c]) B(g/[0.5]h) C(h[ob:1;6.0mm]) D(gf|vi.|g'|pu) % (f.)\nE<v>a.b</v>(f.0) F(fe.)";
		$this->assertTrue(gb_has_rhythmic_signs($g));
		$this->assertSame("(c4) Ad(f) te(g) le(hg) va(e c) vi(f) (::) "
			."A(f[alt:a_b.c]) B(g/[0.5]h) C(h[ob:1;6.0mm]) D(gf|vi.|g|pu) % (f.)\nE<v>a.b</v>(f) F(fe)", gb_gabc_norhythm($g));
		$this->assertFalse(gb_has_rhythmic_signs('(c4) A(f) B(g/[0.5]h) (,) (;) (::)'));
		$this->assertFalse(gb_parse_gabc_options('noheights,norhythm'));
	}
}
