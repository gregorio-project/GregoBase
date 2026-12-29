<?php
use PHPUnit\Framework\TestCase;

require_once(__DIR__.'/../include/first_word_unstyle.php');

class FirstWordUnstyleTest extends TestCase {
	private static function accents(): array {
		$accents = array();
		foreach(array('Dómine', 'Exaltábo', 'Quǽrite', 'María', 'Ángelus') as $w) {
			for($i = 0; $i < 3; $i++) gb_first_word_accents_add($accents, '(c4) Et(f) '.$w.'(g) (::)');
		}
		return $accents;
	}

	/** @return array<string, array<int, mixed>> */
	public static function scores(): array {
		return array(
			// typed, initial, class, styles, new GABC
			'plain' => array('(c4) Dó(f)mi(g)ne(h) a(g)', 1, 'plain', array(), '(c4) Dó(f)mi(g)ne(h) a(g)'),
			'letter, with its accent back' => array('(c4) DO(f)mi(g)ne(h) a(g)', 1, 'styled', array('solesmes'), '(c4) Dó(f)mi(g)ne(h) a(g)'),
			'capitals, with the accent back' => array('(c4) EX(f)AL(g)TA(h)BO(h) te(g)', 1, 'styled', array('caps'), '(c4) Ex(f)al(g)tá(h)bo(h) te(g)'),
			'ligature' => array('(c4) QUǽ(f)ri(g)te(h) a(g)', 1, 'styled', array('solesmes'), '(c4) Quǽ(f)ri(g)te(h) a(g)'),
			// The initial has no accent in the books, and the style would keep it
			'accent on the initial' => array('(c4) AN(f)ge(g)lus(h) a(g)', 1, 'styled', array('solesmes'), '(c4) An(f)ge(g)lus(h) a(g)'),
			// An accent that the style doesn't take away would change the score
			'accent elsewhere' => array('(c4) MA(f)ri(g)a(h) a(g)', 1, 'styled', array('solesmes'), '(c4) Ma(f)ri(g)a(h) a(g)'),
			'short word' => array('(c4) ET(f) a(g)', 1, 'styled', array('solesmes', 'caps'), '(c4) Et(f) a(g)'),
			'short word of three letters' => array('(c4) DUM(f) a(g)', 1, 'styled', array('solesmes', 'caps'), '(c4) Dum(f) a(g)'),
			'A-VE' => array('(c4) A(f)VE(g) ma(g)', 1, 'styled', array('caps'), '(c4) A(f)ve(g) ma(g)'),
			'small capitals' => array('(c4) A<sc>l</sc>(f)<sc>{ma}</sc>.(g) re(g)', 1, 'styled', array('sc'), '(c4) Al(f){ma}.(g) re(g)'),
			'small capitals over the syllables' => array('(c4) <sc>Vir(f)tu(g)te(h)</sc> (::) ma(g)', 1, 'styled', array('sc'), '(c4) Vir(f)tu(g)te(h) (::) ma(g)'),
			'accent on the capitals' => array('(c4) EX(f)AL(g)TÁ(h)BO(h) te(g)', 1, 'accents', array('caps'), '(c4) Ex(f)al(g)tá(h)bo(h) te(g)'),
			'accent on the letter' => array('(c4) DÓ(f)mi(g)ne(h) a(g)', 1, 'accents', array('solesmes'), '(c4) Dó(f)mi(g)ne(h) a(g)'),
			'two words before the space' => array('(c4) GLo(f)ria Pa(g)tri(h) et(g)', 1, 'styled', array('solesmes'), '(c4) Glo(f)ria Pa(g)tri(h) et(g)'),
			// Other first letters
			'E-Go' => array('(c4) E(f)Go(g) sum(h)', 1, 'part', array('solesmes'), '(c4) E(f)go(g) sum(h)'),
			'QUA-si' => array('(c4) QUA(f)si(g) a(h)', 1, 'part', array('solesmes'), '(c4) Qua(f)si(g) a(h)'),
			'EX-AL-ta-bo' => array('(c4) EX(f)AL(g)ta(h)bo(h) te(g)', 1, 'part', array('solesmes'), '(c4) Ex(f)al(g)ta(h)bo(h) te(g)'),
			'DUm' => array('(c4) DUm(f) a(g)', 1, 'part', array('solesmes'), '(c4) Dum(f) a(g)'),
			'accent on a letter that is no longer a capital' => array('(c4) QUÆ(f)ri(g)te(h) a(g)', 1, 'part', array('solesmes'), '(c4) Quǽ(f)ri(g)te(h) a(g)'),
			// No style gives these
			'E-gO' => array('(c4) E(f)gO(g) sum(h)', 1, 'mixed', array(), null),
			'one letter without initial' => array('(c4) DO(f)mi(g)ne(h) a(g)', 0, 'mixed', array(), null),
			'<sc> beyond the word' => array('(c4) V<sc>ir(f)go(g) ma(h)ter</sc>(g)', 1, 'mixed', array(), null),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider('scores')]
	public function testUnstyle(string $typed, int $initial, string $class, array $styles, ?string $new): void {
		$r = gb_first_word_unstyle($typed, $initial, true, self::accents());
		$this->assertSame(array($class, $styles, $new), array($r['class'], $r['styles'], $r['gabc']));
		$this->assertSame(in_array($class, array('accents', 'part')), $r['render']);
		foreach($class == 'part' ? array() : $styles as $s) {
			$this->assertSame(gb_first_word_look($typed, $class == 'accents'), gb_first_word_look(gb_first_word_gabc($new, $s, $initial), $class == 'accents'));
		}
	}

	/** @return array<string, array<int, mixed>> */
	public static function smallCapitals(): array {
		return array(
			// typed, class, new GABC, new rendering
			'plain, with its accent back' => array('(c4) Do(f)mi(g)ne(h) a(g)', 'plain', '(c4) Dó(f)mi(g)ne(h) a(g)', true),
			'capitals' => array('(c4) EX(f)AL(g)TA(h)BO(h) te(g)', 'styled', '(c4) Ex(f)al(g)tá(h)bo(h) te(g)', true),
			'one letter' => array('(c4) DO(f)mi(g)ne(h) a(g)', 'styled', '(c4) Dó(f)mi(g)ne(h) a(g)', true),
			'small capitals already' => array('(c4) A<sc>l</sc>(f)<sc>ma</sc>(g) re(g)', 'styled', '(c4) Al(f)ma(g) re(g)', false),
			'part of the word' => array('(c4) CON(f)FI(g)TÉ(h)bor(h) a(g)', 'part', '(c4) Con(f)fi(g)té(h)bor(h) a(g)', true),
			'<sc> beyond the word' => array('(c4) V<sc>ir(f)go(g) ma(h)ter</sc>(g)', 'mixed', null, false),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider('smallCapitals')]
	public function testStyleGiven(string $typed, string $class, ?string $new, bool $render): void {
		$r = gb_first_word_unstyle($typed, 1, true, self::accents(), 'sc');
		$this->assertSame(array($class, $new === null ? array() : array('sc'), $new, $render), array($r['class'], $r['styles'], $r['gabc'], $r['render']));
	}

	// A book with the letter after the initial in capitals wherever it is (Nocturnale Romanum 2002, Wantage)
	public function testLetter(): void {
		foreach(array(
			'(c4) E(f)Go(g) sum(h)' => '(c4) E(f)go(g) sum(h)', '(c4) THe(f) lord(g)' => '(c4) The(f) lord(g)', '(c4) DO(f)mus(g) a(h)' => '(c4) Do(f)mus(g) a(h)',
			'(c4) O(f) Sing(g) un(h)to(g)' => '(c4) O(f) sing(g) un(h)to(g)', '(c4) O(f) Lord,(g) my(h)' => '(c4) O(f) Lord,(g) my(h)',
			'(c4) I(f) (,) Am(g) the(h)' => '(c4) I(f) (,) am(g) the(h)', '(c4) ET(f) a(g)' => '(c4) Et(f) a(g)',
		) as $typed => $gabc) {
			$r = gb_first_word_unstyle($typed, 1, false, array(), '', true);
			$this->assertSame(array('styled', array('letter'), $gabc, false), array($r['class'], $r['styles'], $r['gabc'], $r['render']), $typed);
			$this->assertSame($typed, gb_first_word_gabc($gabc, 'letter', 1, false));
			$this->assertNotContains('letter', gb_first_word_unstyle($typed, 1, false)['styles'], $typed);
		}
		$this->assertSame('plain', gb_first_word_unstyle('(c4) O(f) quam(g) pul(h)', 1, true, array(), '', true)['class']);
		$this->assertSame(array('caps'), gb_first_word_unstyle('(c4) DUM(f) a(g)', 1, true, array(), '', true)['styles']);
		$this->assertSame(array('letter'), gb_first_word_unstyle('(c4) GLO(f)ri(g)a(h) a(g)', 1, true, array(), '', true)['styles']);
	}

	public function testAccentUnknown(): void {
		$accents = array();
		foreach(array('ínvenit', 'invénit') as $w) for($i = 0; $i < 3; $i++) gb_first_word_accents_add($accents, 'Et(f) '.$w.'(g)');
		$r = gb_first_word_unstyle('IN(f)ve(g)nit(h) a(g)', 1, true, $accents);
		$this->assertSame(array('In(f)ve(g)nit(h) a(g)', array('accent unknown: Invenit')), array($r['gabc'], $r['notes']));
		// The other languages don't get any
		$this->assertSame('Do(f)mi(g)ne(h) a(g)', gb_first_word_unstyle('DO(f)mi(g)ne(h) a(g)', 1, false, self::accents())['gabc']);
	}
}
