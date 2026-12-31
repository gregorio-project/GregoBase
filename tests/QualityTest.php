<?php
use PHPUnit\Framework\TestCase;

// Rules of data quality checked on a score (include/quality.php)
final class QualityTest extends TestCase {
	private function chant($gabc, $fields = array()) {
		return $fields + array('id' => 1, 'incipit' => 'Kyrie', 'office-part' => 'ky', 'language' => 'la', 'gabc' => json_encode($gabc), 'gabc_verses' => '');
	}

	public function testDisabledChecksAreLeftOut(): void {
		$this->assertArrayHasKey('euouae', gb_quality_all_checks());
		$this->assertArrayNotHasKey('euouae', gb_quality_checks());
	}

	public function testEveryCheckIsComplete(): void {
		foreach(gb_quality_all_checks() as $name => $check) {
			$this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $name); // address /data-quality/<name>
			$this->assertNotEmpty($check['title']);
			$this->assertNotEmpty($check['description']);
			$this->assertIsInt($check['version']);
			$this->assertTrue(isset($check['chant']) xor isset($check['failing']), $name);
			foreach(array('chant', 'failing', 'refresh') as $f) {
				if(isset($check[$f])) $this->assertTrue(is_callable($check[$f]), $name.' '.$f);
			}
		}
	}

	public function testPitchNames(): void {
		$this->assertSame('B', gb_gabc_pitch_name('c4', 'i'));
		$this->assertSame('B', gb_gabc_pitch_name('c4', 'b'));
		$this->assertSame('E', gb_gabc_pitch_name('c4', 'e'));
		$this->assertSame('B', gb_gabc_pitch_name('c3', 'g'));
		$this->assertSame('E', gb_gabc_pitch_name('c3', 'c'));
		$this->assertSame('B', gb_gabc_pitch_name('c2', 'e'));
		$this->assertSame('E', gb_gabc_pitch_name('c2', 'h'));
		$this->assertSame('B', gb_gabc_pitch_name('f3', 'd'));
		$this->assertSame('B', gb_gabc_pitch_name('f3', 'k'));
		$this->assertSame('E', gb_gabc_pitch_name('f3', 'g'));
		$this->assertSame('F', gb_gabc_pitch_name('f3', 'h'));
		$this->assertSame('B', gb_gabc_pitch_name('f2', 'i'));
	}

	public function testAlterations(): void {
		$this->assertSame(array(), gb_quality_alterations($this->chant('(c4) Ky(ixhi)ri(g)e(eyf) (::) (c3) e(gxg)')));
		$this->assertSame(array('c3: ix (D♭) ×2'), gb_quality_alterations($this->chant('(c3) Ky(ixhi)ri(ixi)e(g)')));
		// The clef changes; the brackets, the neumes and <v> are left out
		$this->assertSame(array('c4: gx (G♭)'), gb_quality_alterations($this->chant('(c3) a(gx) (z0::c4) b(gxg[alt:hx]) c(f|hx) <v>(hx)</v>(f)')));
		// A natural on a C or an F after a sharp on that note, at any octave, even in a former element
		$this->assertSame(array(), gb_quality_alterations($this->chant('(c4) a(f#f) b(g) c(fyf) d(j#j) e(cyc)')));
		$this->assertSame(array('c4: fy (F♮)', 'c4: jx (C♭)'), gb_quality_alterations($this->chant('(c4) a(fyf) b(f#f) c(fy) d(jxj)')));
		$this->assertSame(array('c4: cy (C♮)'), gb_quality_alterations($this->chant('(c4) a(f#f) b(cyc)')));
		$this->assertSame(array(), gb_quality_alterations($this->chant(array(array('gabc', '(c3) a(h#h)', array()), array('gabc', '(c4) b(cyc)', array())))));
		// The verses go on with the clef of the last element
		$this->assertSame(array('c3: iy (D♮)'), gb_quality_alterations($this->chant('(c3) a(g)', array('gabc_verses' => 'b(iyi)'))));
		$mgabc = array(array('tex', '\gresetinitiallines{0}', array()), array('gabc', '(c4) a(hx)', array()));
		$this->assertSame(array('element 2: c4: hx (A♭)'), gb_quality_alterations($this->chant($mgabc)));
	}

	public function testClef(): void {
		$this->assertSame(array(), gb_quality_clef($this->chant("name: x;\n%%\n% comment f(g)\n(c4) Ky(f)")));
		$this->assertSame(array(), gb_quality_clef($this->chant('<c>T.P.</c>() (cb3) a(g)')));
		$this->assertSame(array('no clef before the first note'), gb_quality_clef($this->chant('Ky(f)ri(g)e (c4)')));
		$this->assertSame(array('the clef c4 is outside the parentheses: c4()'), gb_quality_clef($this->chant('c4() Ky(f)')));
		$this->assertSame(array(), gb_quality_clef($this->chant('')));
		$mgabc = array(array('gabc', '(c4) a(f)', array()), array('tex', 'x', array()), array('gabc', 'b(g)', array()));
		$this->assertSame(array('element 3: no clef before the first note'), gb_quality_clef($this->chant($mgabc)));
	}

	public function testUsageAndIncipit(): void {
		$this->assertSame(array(), gb_quality_usage($this->chant('')));
		$this->assertSame(array('no usage'), gb_quality_usage($this->chant('', array('office-part' => null))));
		$this->assertSame(array('unknown usage "xx"'), gb_quality_usage($this->chant('', array('office-part' => 'xx'))));
		$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('')));
		$this->assertSame(array('characters æ é'), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Cæli é æ'))));
		$this->assertSame(array('characters ,'), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Justi... Parasti, 2'))));
		// Dots: "..." and abbreviations, not the end of a sentence
		foreach(array('Amen a. d. vobis', 'Justi... Parasti', 'Alleluia T.P.', 'In sermonibus... Ps. Cantate', 'Kyrie IV.', 'Ecce sacerdos V. Non est', 'Ant. 5. x') as $ok) {
			$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('', array('incipit' => $ok))), $ok);
		}
		$this->assertSame(array('dot after "Adoremus"'), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Venite Adoremus.'))));
		$this->assertSame(array('dot after "Alleluia"'), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Alleluia. (Dixit Dominus)'))));
		$this->assertSame(array('characters ,', 'dot after "ergo"'), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Tantum ergo. II, Mozarab'))));
		// Anything inside parentheses; only Latin
		$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Ave Maria (Dvořák, op. 19)'))));
		$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Kyrie-Gloria IV/V (Cunctipotens (Fons bonitatis), 1)'))));
		$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Venite exsultemus IV**'))));
		$this->assertSame(array('characters ('), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Kyrie (Orbis'))));
		$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Lạy Chúa', 'language' => 'vi'))));
		$this->assertSame(array('characters ý'), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Kýrie', 'language' => 'la,en'))));
		$this->assertSame(array(), gb_quality_incipit_ascii($this->chant('', array('incipit' => 'Kýrie', 'language' => 'en,la'))));
	}

	public function testEuouae(): void {
		$ant = '(c4) Al(g)le(h)lú(g){ia}.(f.) (::) ';
		$this->assertSame(array(), gb_quality_euouae($this->chant($ant.'<eu>E(h) u(h) o(g) u(f) a(gh) e.</eu>(g.) (::)')));
		$this->assertSame(array(), gb_quality_euouae($this->chant($ant.'<eu>E(h) u(h) o(g) u(f) a(gh) e.(g.) (::)</eu>()')));
		$this->assertSame(array(), gb_quality_euouae($this->chant($ant.'<eu>(::) E(h) u(h) o(g) u(f) a(gh) e.(g.) </eu>(::)')));
		$this->assertSame(array('EUOUAE without <eu> </eu>'), gb_quality_euouae($this->chant($ant.'E(h) u(h) o(g) u(f) a(gh) e.(g.) (::)')));
		$this->assertSame(array('EUOUAE without <eu> </eu>'), gb_quality_euouae($this->chant($ant.'e(h) U(h) o,(g) u(f) A(gh) e(g.) (::)')));
		$this->assertSame(array('EUOUAE without <eu> before it'), gb_quality_euouae($this->chant($ant.'E(h) u(h) o(g) u(f) a(gh) e</eu>(g.) (::)')));
		$this->assertSame(array('EUOUAE without </eu> after it'), gb_quality_euouae($this->chant($ant.'<eu>E(h) u(h) o(g) u(f) a(gh) e(g.) (::)')));
		// A double bar inside a group of notes
		$this->assertSame(array('EUOUAE without <eu> </eu>'), gb_quality_euouae($this->chant('(c4) a(f.::) E(h) u(h) o(g) u(f) a(gh) e.(g.::)')));
		// Not the last section, or other words
		$this->assertSame(array(), gb_quality_euouae($this->chant($ant.'E(h) u(h) o(g) u(f) a(gh) e.(g.) (::) <i>T. P.</i> Al(g)le(h)lú(g){ia}.(f.) (::)')));
		$this->assertSame(array(), gb_quality_euouae($this->chant($ant.'Sæ(h)cu(h)ló(g)rum(f) A(gh)men.(g.) (::)')));
		$this->assertSame(array('verses: EUOUAE without <eu> </eu>'), gb_quality_euouae($this->chant($ant, array('gabc_verses' => '(::) E(h) u(h) o(g) u(f) a(gh) e.(g.) (::)'))));
	}

	public function testTags(): void {
		foreach(array('(c4) <i><c>a</c></i>(f)', '<i>a(f) b</i>(g)', '(c4) <clear>*(,) <i>ij.</i>(f)', '<v>\textit{(</v>1<v>)}</v>(f) <v><i></v>()',
			"<sp>'ae</sp>(f)", '<alt>(<i>bis</i>)</alt>(f)', 'a(f<) b(hw<i/j>) c(f<i>)', 'a(f<nlba>g</nlba>)', "name: <i>;\n%%\na(f) % <b>\nb(g)", '< id est >(f)', '') as $ok) {
			$this->assertSame(array(), gb_quality_tags($this->chant($ok)), $ok);
		}
		$this->assertSame(array('<i> not closed'), gb_quality_tags($this->chant('<i>a(f)')));
		$this->assertSame(array('<v> not closed'), gb_quality_tags($this->chant('<v>a(f)')));
		$this->assertSame(array('</i> without <i> before it ×2'), gb_quality_tags($this->chant('a</i>(f) b</i>(f)')));
		$this->assertSame(array('</i> without <i> before it', '<i> not closed'), gb_quality_tags($this->chant('</i>a<i>(f)')));
		$this->assertSame(array('</i> before the end of <c>'), gb_quality_tags($this->chant('<i><c>a</i></c>(f)')));
		$this->assertSame(array('</i> without <i> before it', '<i> not closed'), gb_quality_tags($this->chant('<i><alt>a</i></alt>(f)')));
		$this->assertSame(array('<sc> inside the notes', '</sc> inside the notes'), gb_quality_tags($this->chant('a(f<sc>g</sc>)')));
		$this->assertSame(array('<i> inside the notes', '</i> without <i> before it'), gb_quality_tags($this->chant('(<i>f)a</i>(g)')));
		// A tag isn't closed in another element, nor in the verses
		$mgabc = array(array('gabc', '<i>a(f)', array()), array('tex', '<b>', array()), array('gabc', 'b</i>(g)', array()));
		$this->assertSame(array('element 1: <i> not closed', 'element 3: </i> without <i> before it', 'verses: <c> not closed'),
			gb_quality_tags($this->chant($mgabc, array('gabc_verses' => '<c>a(f)'))));
	}

	public function testFirstWord(): void {
		$problems = function($gabc) { return gb_quality_first_word($this->chant($gabc)); };
		foreach(array('(c4) Dó(f)mi(g)nus(h) DI(g)xit(f)', '(c4) O(f) Sing(g)', "name: X;\n%%\n(c4) Al(f)le(g)", '(c4) <sp>\'Ae</sp>(f)', '(c4) (f) DO(g)',
			'(c4) O Lord(f)', '(c4) <sp>V/</sp>. Ky(f)ri(g)e', "(c4) L'An(f)ge(g)", '(c4)<v>\textcolor{red}{A}</v>(h)gnes(g)', 'Ἄ(c4f)ξι(g)ον', '') as $gabc) {
			$this->assertSame(array(), $problems($gabc), $gabc);
		}
		$this->assertSame(array('capitals after the first letter of "DOmine"'), $problems('(c4) DO(f)mi(g)ne(h) sal(g)'));
		$this->assertSame(array('capitals after the first letter of "ALLELÚIA"'), $problems('(c4) AL(f)LE(g)LÚ(h)IA(g)'));
		$this->assertSame(array('capitals after the first letter of "EGo"'), $problems('(c4) E(f)Go(g) sum(h)'));
		$this->assertSame(array('capitals after the first letter of "LORD"'), $problems('(c4) O LORD(f)'));
		$this->assertSame(array('no capital at the start of "dóminus"'), $problems('(c4) dó(f)mi(g)nus(h)'));
		$this->assertSame(array('no capital at the start of "ætérne"'), $problems('(c4) <sp>ae</sp>(f)tér(g)ne(h)'));
		$this->assertSame(array('no capital at the start of "dOmine"', 'capitals after the first letter of "dOmine"'), $problems('(c4) dO(f)mi(g)ne(h)'));
		// A translation doesn't cut the word; the initial in colour is a letter of it
		$this->assertSame(array('capitals after the first letter of "SIGNUM"'), $problems('(c3) SI[Um sinal](ef)GNUM(f)'));
		$this->assertSame(array('capitals after the first letter of "AGnes"'), $problems('(c4)<v>\textcolor{red}{A}</v>(h)Gnes(g)'));
		// Only the first GABC element
		$this->assertSame(array(), $problems(array(array('tex', 'X', array()), array('gabc', '(c4) Ky(f)', array()), array('gabc', '(c4) CHri(f)', array()))));
	}

	public function testMode(): void {
		$problems = function($usage, $mode, $gabc) { return gb_quality_mode($this->chant($gabc, array('office-part' => $usage, 'mode' => $mode))); };
		// Without a mode
		$this->assertSame(array('no mode'), $problems('an', null, '(c4) A(d)'));
		$this->assertSame(array('no mode'), $problems('hy', '', ''));
		foreach(array('ky', 'rb', 'pr', 'va', null) as $usage) $this->assertSame(array(), $problems($usage, null, '(c4) A(d)'));
		// The last note: the final, or another one accepted for the mode
		foreach(array(array('1', 'd'), array('1', 'h'), array('4', 'e'), array('4', 'h'), array('4', 'i'), array('6', 'f'), array('6', 'j'), array('8', 'g')) as $ok) {
			$this->assertSame(array(), $problems('hy', $ok[0], '(c4) A(f) (;) men.('.$ok[1].'.) (::)'), implode(' ', $ok));
		}
		$this->assertSame(array('mode 8, but ends on F'), $problems('hy', '8', '(c4) A(g)men.(gf..) (::)'));
		$this->assertSame(array('mode 7, but ends on F'), $problems('rb', '7', '(c4) A(g)men.(gf) (::)'));
		$this->assertSame(array(), $problems('ky', '7', '(c4) A(g)men.(gf) (::)'));
		// The other usages and modes aren't checked, nor a score without notes
		$this->assertSame(array(), $problems('ps', '8', '(c4) A(g)men.(gf) (::)'));
		$this->assertSame(array(), $problems('an', 'p', '(c4) A(g)men.(gf) (::)'));
		$this->assertSame(array(), $problems('an', '8', ''));
		// A responsory may be transposed, on some notes only with a B flat
		foreach(array('1g', '8j') as $t) {
			$this->assertNotSame(array(), $problems('hy', $t[0], '(c4) A(ixi)men.('.$t[1].')'), $t);
			$this->assertSame(array(), $problems('re', $t[0], '(c4) A(ixi)men.('.$t[1].')'), $t);
			$this->assertSame(array(), $problems('re', $t[0], '(cb4) A(i)men.('.$t[1].')'), $t);
		}
		$this->assertSame(array('mode 1, but ends on G'), $problems('re', '1', '(c4) A(i)men.(g)'));
		$this->assertSame(array(), $problems('re', '8', '(c4) A(i)men.(j)'));
		$this->assertSame(array('mode 3, but ends on A'), $problems('re', '3', '(c4) A(i)men.(h)'));
		$this->assertSame(array(), $problems('re', '3', '(c4) A(ixi)men.(h)'));
		$this->assertSame(array('mode 3, but ends on B'), $problems('re', '3', '(c4) A(ixi)men.(iyi)'));
		// Several double bars before V/: the refrain ends at the last one, but not after its cue
		$re = '(c4) Vir(f)tú(g)te(h) (::) ma(h)gna(g) (;) A(g)pó(h)sto(h)li(i) (::) Te(f)sti(j)um(g) (;) ja.(ged) ';
		$this->assertSame(array(), $problems('re', '1', $re.'(::) <sp>V/</sp>. Re(h)ple(f)ti(e) (::) Te(f)sti(j) (::)'));
		$this->assertSame(array(), $problems('re', '1', '(c4) Vir(f)tú(g)te(h) (,) ma(h)gna.(d) (::) Vir(f)tú(g)te.(g) <sp>V/</sp>.(::) Re(h)ple(f)ti(e) (::)'));
		$this->assertSame(array(), $problems('re', '1', $re.'<sp>V/</sp>.(::) Re(h)ple(f)ti(e) (::)'));
		// The custos, the brackets, the neumes and <nlba> aren't notes
		$this->assertSame(array(), $problems('hy', '8', '(c4) A(f)men.(g[ob:1;6mm]|ta) (::) (f+) (z0::c3)'));
		$this->assertSame(array(), $problems('hy', '8', '(c4) A(f)men.(<nlba>hg</nlba>)'));
		// The refrain: up to the first verse, psalm or EUOUAE
		$ant = '(c4) Al(g)le(h)lú(g){ia},(f) (,) al(g)le(h)lú(gh){ia}.(g.) ';
		foreach(array('(::) <eu>E(h) u(h) o(g) u(f) a(gh) e.</eu>(f.) (::)', '(::) <sp>V/</sp>. Di(f)xit(d) (::)', '<sp>V/</sp>.(::) Di(f)xit(d) (::)',
			'<i>Ps.</i>(::) Di(f)xit(d) (::)', '(::) 2. Di(f)xit(d) (::)', '(::) <sp>+</sp> <eu> E(h) u(h) o(g) u(f) a(gh) e.</eu>(f.) (::)', '(::) <sp>R/</sp>. Di(f)xit(d) (::)', '(;) E(h) u(h) o(g) u(f) a(gh) e.(f.)') as $verse) {
			$this->assertSame(array(), $problems('an', '8', $ant.$verse), $verse);
			$this->assertSame(array('mode 2, but ends on G'), $problems('an', '2', $ant.$verse), $verse);
		}
		// A hymn is sung to its end, or its Amen, before the versicle
		$this->assertSame(array('mode 8, but ends on D'), $problems('hy', '8', $ant.'(::) 2. Di(f)xit(d) (::)'));
		$this->assertSame(array(), $problems('hy', '8', $ant.'(::) 2. Di(f)xit(g) (::) A(g)men.(g) (::) <sp>V/</sp>. O(h)ra(f) (::) <sp>R/</sp>. Ut(h) di(f) (::)'));
		$this->assertSame(array(), $problems('hy', '8', $ant.'(::) <sp>V/</sp>. O(h)ra(f) (::) <sp>R/</sp>. Ut(h) di(f) (::)'));
		// Its end may be in the verses, with the clef of the score
		$verses = function($gabc, $verses) { return gb_quality_mode($this->chant($gabc, array('office-part' => 'hy', 'mode' => '8', 'gabc_verses' => $verses))); };
		$this->assertSame(array(), $verses('(c3) Te(e) De(f)um(f) (::)', '2. Non(f) con(f)fun(e)dar(e) (::)'));
		$this->assertSame(array('mode 8, but ends on A'), $verses('(c4) Te(g) (::)', '2. Non(g) (::) A(g)men.(gh) (::)'));
		// Unless it has a refrain: before the verse 1, or given again after the verses
		$this->assertSame(array(), $problems('hy', '8', '(c4) Glo(f)ri(g)a(g) (::) 1. Is(f)ra(h)el(h) (::) 2. Coe(f)tus(h) (::)'));
		$this->assertSame(array(), $problems('hy', '8', '(c4) Pu(f)er:(h) (::) Gau(f)de(g)a(g)mus(g) om(f)nes.(g) (::) 2. As(f)sump(h)sit(h) (::) Gau(f)de(g)a(f)mus,(f) (::)'));
		// Not a word sung twice in a row
		$this->assertSame(array(), $problems('hy', '8', '(c4) San(f)ctus(h) (::) San(f)ctus(h) (::) San(f)ctus(h) De(f)us(g) (::)'));
		// An antiphon without a verse is sung to its end, as is one given again after each group of verses
		$this->assertSame(array(), $problems('an', '8', '(c4) Sal(f)ve,(;) Re(g)gi(f)na.(f) (::) Ad(g) te(f) (::) Ei(g)a(h) (::) O(f) cle(f)mens(g) (::)'));
		$this->assertSame(array(), $problems('an', '8', '(c4) Sal(f)ve,(;) Re(g)gi(f)na.(g) (::) Ad(g) te(f) (::) O(h)re(h)mus(h) (::) A(h)men.(h) (::)'));
		$ubi = 'U(f)bi(g) (,) ca(h)ri(h)tas.(h) (::) ';
		$this->assertSame(array(), $problems('an', '8', '(c4) '.$ubi.'<sp>V/</sp>. Con(f)gre(g) (::) <i>Ant.</i> '.$ubi.'<sp>V/</sp>. Si(f)mul(g) (::) <i>Ant.</i> '.$ubi.'<sp>V/</sp>. Sæ(f)cu(g)la(g) (::) A(f)men.(g) (::)'));
		// The double bar of the intonation, of an asterisk, or inside a sentence
		foreach(array('(c4) Al(f)le(f)lú(g)ia.(h) (::) (hg) (;) (fg) <sp>V/</sp>.(::) Di(d)', '(c4) Li(f)be(;) ra(h) *(::) me.(g) (::) <sp>V/</sp>. Di(d)',
			'(c4) Jam(g) (;) hi(f)ems(f) (::) sur(f)ge(g) (::) <sp>V/</sp>. Di(d)', '(c4) Por(g)ta(f) (,) ma(f)nes,(f) (::) Et(f) stel(g)la(g) (::) <sp>V/</sp>. Di(d)',
			'(c4) Gra(g)tis(f) (;) di(f)xit:(f) (::) Me(g) (::) <sp>V/</sp>. Di(d)', '(c4) Au(g)di(f)te(f) (;) di(f)te(f) (::) * Ec(f)ce(g) (::) <sp>V/</sp>. Di(d)',
			// An intonation, then the jubilus, without text
			'(c4) Al(g)le(f) (,) Laus(g) ti(f)bi(f) (::) (gh) (;) (hg) (::) <sp>V/</sp>. Di(d)', '(c4) Al(g)le(f) (,) ia.(f) (::) <i>Repetitur</i>(gh) (;) (hg) (::) <sp>V/</sp>. Di(d)',
			// R/ with the double bar, the small bars of the Dominican books, <eu> without EUOUAE
			'(c4) Al(g) (;) le(f) <sp>R/</sp>(::) Al(g)le(g) (::) <sp>V/</sp>. Di(d)', '(c4) Al(g) (;1) le(f) (::) Al(gvFE;4fg)le(g) (;) ia(g) (::) <sp>V/</sp>. Di(d)',
			'(c4) Al(g) (;) le(g) (::) <eu>Et(f) sic(f) fi(f)ni(f)a(f)tur(f)</eu> (::)') as $gabc) {
			$this->assertSame(array(), $problems('al', '8', $gabc), $gabc);
		}
		// A verse in the next element
		$this->assertSame(array(), $problems('in', '8', array(array('gabc', $ant.'(::)', array()), array('gabc', '(c4) Di(f)xit(d)', array()))));
	}

	public function testRunGivesEveryChantCheck(): void {
		$r = gb_quality_run($this->chant('Ky(f)', array('incipit' => 'Kýrie')));
		// 'sources' reads the database, which the tests don't load: it fails to run, and is left out
		$this->assertSame(array_values(array_diff(array_keys(array_filter(gb_quality_checks(), function($c) { return isset($c['chant']); })), array('sources'))), array_keys($r));
		$this->assertSame(array('clef', 'incipit-ascii'), array_keys(array_filter($r)));
	}

	public function testSources(): void {
		$row = function($seq, $ext, $page = '12') { return array('source' => '3', 'title' => 'Liber', 'page' => $page, 'sequence' => $seq, 'extent' => $ext); };
		$this->assertSame(array(), gb_quality_sources_problems(array($row('1', '2'), $row('3', '1', '13')), array()));
		$this->assertSame(array('Liber, p. 12: sequence not given', 'Liber, p. 12: extent 0, not a whole number from 1 up'),
			gb_quality_sources_problems(array($row('0', '0')), array('3|12|0' => array(5))));
		$this->assertSame(array('Liber, p. 12: extent -1, not a whole number from 1 up'), gb_quality_sources_problems(array($row('2', '-1')), array()));
		$this->assertSame(array('Liber, p. 12: sequence 2 also that of the score 7'), gb_quality_sources_problems(array($row('2', '1')), array('3|12|2' => array(7))));
		$this->assertSame(array('Liber, p. 12: sequence 2 also that of the scores 5, 9'), gb_quality_sources_problems(array($row('2', '1')), array('3|12|2' => array(9, 5))));
		// Without a page, nothing tells that they are on the same one
		$this->assertSame(array(), gb_quality_sources_problems(array($row('1', '1', '')), array('3||1' => array(7))));
		$this->assertSame(array('Liber: sequence not given'), gb_quality_sources_problems(array($row('0', '1', '')), array()));
		// another page or another sequence: no problem
		$this->assertSame(array(), gb_quality_sources_problems(array($row('2', '1')), array('3|13|2' => array(7), '3|12|1' => array(8))));
	}

	public function testSameIncipit(): void {
		$this->assertTrue(gb_quality_same_incipit('Haec dies... Dextera', 'Haec dies... Lapidem'));
		$this->assertTrue(gb_quality_same_incipit('Te Deum (tonus monasticus)', 'Te Deum'));
		$this->assertTrue(gb_quality_same_incipit('Gloria laus', 'Gloria Laus'));
		$this->assertFalse(gb_quality_same_incipit('Exaudi nos Domine', 'Exaudi nos'));
		$this->assertFalse(gb_quality_same_incipit('Caritas Dei cum Alleluia', 'Caritas Dei sine Alleluia'));
		// Nothing to compare
		$this->assertFalse(gb_quality_same_incipit('', null));
		$this->assertFalse(gb_quality_same_incipit('(I)', '... II'));
	}
}
