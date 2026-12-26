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
			'letter, with its accent back' => array('(c4) DO(f)mi(g)ne(h) a(g)', 1, 'styled', array('letter'), '(c4) Dó(f)mi(g)ne(h) a(g)'),
			'capitals, with the accent back' => array('(c4) EX(f)AL(g)TA(h)BO(h) te(g)', 1, 'styled', array('caps'), '(c4) Ex(f)al(g)tá(h)bo(h) te(g)'),
			'ligature' => array('(c4) QUǽ(f)ri(g)te(h) a(g)', 1, 'styled', array('letter'), '(c4) Quǽ(f)ri(g)te(h) a(g)'),
			// The initial has no accent in the books, and the style would keep it
			'accent on the initial' => array('(c4) AN(f)ge(g)lus(h) a(g)', 1, 'styled', array('letter'), '(c4) An(f)ge(g)lus(h) a(g)'),
			// An accent that the style doesn't take away would change the score
			'accent elsewhere' => array('(c4) MA(f)ri(g)a(h) a(g)', 1, 'styled', array('letter'), '(c4) Ma(f)ri(g)a(h) a(g)'),
			'short word' => array('(c4) ET(f) a(g)', 1, 'styled', array('letter', 'caps'), '(c4) Et(f) a(g)'),
			'A-VE' => array('(c4) A(f)VE(g) ma(g)', 1, 'styled', array('caps'), '(c4) A(f)ve(g) ma(g)'),
			'small capitals' => array('(c4) A<sc>l</sc>(f)<sc>{ma}</sc>.(g) re(g)', 1, 'styled', array('sc'), '(c4) Al(f){ma}.(g) re(g)'),
			'small capitals over the syllables' => array('(c4) <sc>Vir(f)tu(g)te(h)</sc> (::) ma(g)', 1, 'styled', array('sc'), '(c4) Vir(f)tu(g)te(h) (::) ma(g)'),
			'accent on the capitals' => array('(c4) EX(f)AL(g)TÁ(h)BO(h) te(g)', 1, 'accents', array('caps'), '(c4) Ex(f)al(g)tá(h)bo(h) te(g)'),
			'accent on the letter' => array('(c4) DÓ(f)mi(g)ne(h) a(g)', 1, 'accents', array('letter'), '(c4) Dó(f)mi(g)ne(h) a(g)'),
			'two words before the space' => array('(c4) GLo(f)ria Pa(g)tri(h) et(g)', 1, 'styled', array('letter'), '(c4) Glo(f)ria Pa(g)tri(h) et(g)'),
			// No style gives these
			'E-Go' => array('(c4) E(f)Go(g) sum(h)', 1, 'mixed', array(), null),
			'QUA-si' => array('(c4) QUA(f)si(g) a(h)', 1, 'mixed', array(), null),
			'one letter without initial' => array('(c4) DO(f)mi(g)ne(h) a(g)', 0, 'mixed', array(), null),
			'<sc> beyond the word' => array('(c4) V<sc>ir(f)go(g) ma(h)ter</sc>(g)', 1, 'mixed', array(), null),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider('scores')]
	public function testUnstyle(string $typed, int $initial, string $class, array $styles, ?string $new): void {
		$r = gb_first_word_unstyle($typed, $initial, true, self::accents());
		$this->assertSame(array($class, $styles, $new), array($r['class'], $r['styles'], $r['gabc']));
		foreach($styles as $s) {
			$this->assertSame(gb_first_word_look($typed, $class == 'accents'), gb_first_word_look(gb_first_word_gabc($new, $s, $initial), $class == 'accents'));
		}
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
