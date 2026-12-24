<?php
use PHPUnit\Framework\TestCase;

// Advanced search (include/search.php)
final class SearchTest extends TestCase
{
	private function chant($gabc, $fields = array()) {
		return $fields + array('gabc' => json_encode($gabc), 'gabc_verses' => '');
	}

	public function testLyrics(): void {
		$this->assertSame('tamquam spónsus dóminus', gb_search_lyrics($this->chant('(c4) TAm(f)quam(g) spón(h)sus,(g) *(;) Dó(f)mi(g)nus.(f) (::)')));
		$this->assertSame('iesu caelum praesta', gb_search_lyrics($this->chant("(c4) Je(f)su(g) cæ(f)lum(g)\npr<sp>'ae</sp>(f)<i>sta</i>(g) <sp>V/</sp>.(::)")));
		$this->assertSame("a b\nc", gb_search_lyrics($this->chant(array(array('gabc', '(c4) A(f) b(g)', array()), array('tex', 'text', array()), array('gabc', '(c4) C(f)', array())))));
		$this->assertSame("a\n2 b", gb_search_lyrics($this->chant('(c4) A(f)', array('gabc_verses' => '2.() B(g)'))));
		$this->assertSame('', gb_search_lyrics(array('gabc' => null)));
	}

	public function testMelodyIsTheSameUnderAnyClef(): void {
		// La do do si do, re fa fa mi fa
		$this->assertSame('C0aA', gb_search_melody_typed('(c4) h j j i j'));
		$this->assertSame('C0aA', gb_search_melody_typed('(f3) f h h g h'));
		$this->assertSame('C0aA', gb_search_melody_typed('hjjij'));
		$this->assertSame('C0aA', gb_search_melody_typed('(c4) Al(h)le(jj)lu(i_)ia.(j.)'));
		// A tone is not a semitone: do re mi, re mi fa
		$this->assertSame('BB', gb_search_melody_typed('(c4) c d e'));
		$this->assertSame('BA', gb_search_melody_typed('(c4) d e f'));
		$this->assertSame('', gb_search_melody_typed('(c4) h'));
		$this->assertSame('', gb_search_melody_typed('(c4)'));
	}

	public function testHeights(): void {
		// The same C under each clef, and the C an octave higher
		foreach(array('c1' => 'd', 'c2' => 'f', 'c3' => 'h', 'c4' => 'j') as $clef => $note) {
			$this->assertSame(array(0), gb_gabc_heights("($clef) a($note)"), $clef);
		}
		$this->assertSame(array(5, 12), gb_gabc_heights('(f3) a(hl)'));
		$this->assertSame(array(9, 11), gb_gabc_heights('(c2) a(kl)'));
		$this->assertSame(array(11, 12), gb_gabc_heights('(c3) a(np)')); // no letter o
		// A new clef: the same height
		$this->assertSame(array(0, 0), gb_gabc_heights('(c4) a(j) (z0::c3) b(h)'));
	}

	public function testShapesOfTheNotes(): void {
		$plain = gb_gabc_heights('(c4) a(fghgf)');
		foreach(array('(f_g\'h.GF)', '(f/g!hv//g~f<)', '(f[ll:1]g[oh:h]hgf)', '(fg|vi|hgf|pu)', '(fghgf+f)', '(@[fg]hgf)', '(-fgwhGFf+)') as $notes) {
			$this->assertSame($plain, array_slice(gb_gabc_heights('(c4) a'.$notes), 0, 5), $notes);
		}
		$this->assertSame(gb_gabc_heights('(c4) a(hhh gg)'), gb_gabc_heights('(c4) a(hsss gvv)'));
		$this->assertCount(2, gb_gabc_heights("% (comment)\n(c4) <v>\\x(abc)</v>a(f)<alt>(abc)</alt>b(g)"));
	}

	public function testAlterations(): void {
		$b = fn($gabc) => array_map(fn($h) => $h + 1, gb_gabc_heights('(c4) '.$gabc)); // B: 0, B flat: -1
		$this->assertSame(array(0), $b('a(i)'));
		$this->assertSame(array(-1, -1), $b('a(ixi)b(i)'));         // the same word
		$this->assertSame(array(-1, 0), $b('a(ixi) b(i)'));         // the next word
		$this->assertSame(array(-1, 0), $b('a(ixi,i)'));            // a bar
		$this->assertSame(array(-1, 0), $b('a(ixiiyi)'));           // a natural
		$this->assertSame(array(-1, 0), $b('a(iXiiYi)'));           // soft ones count as well
		$this->assertSame(array(0, -1, 0), $b('a(i) (ix) b(i) c(i)')); // a flat alone before a word
		$this->assertSame(array(-2, -1, -2), gb_gabc_heights('(cb4) a(i)b(iyi) c(i)')); // a flat in the clef
	}

	public function testMelodyOfAChant(): void {
		$c = $this->chant(array(array('gabc', '(c4) A(cd)', array()), array('gabc', '(c3) B(hi)', array())), array('gabc_verses' => 'C(h)'));
		$this->assertSame("B\nBb", gb_search_melody($c));
		$this->assertSame('0Zz', gb_search_intervals(array(0, 0, 40, 0)));
	}

	public function testEveryFieldIsComplete(): void {
		foreach(gb_search_fields() as $name => $field) {
			$this->assertMatchesRegularExpression('/^[a-z-]+$/', $name);
			$this->assertNotSame('', $field['label']);
			$q = isset($field['values']) ? (string)array_key_first($field['values']) : ($name === 'melody' ? 'fg' : '1');
			$condition = call_user_func($field['sql'], $q);
			$this->assertIsArray($condition, $name);
			$this->assertSame(substr_count($condition[0], '?'), count($condition[1]), $name);
		}
	}

	public function testCriteriaFromTheAddress(): void {
		$get = array('field' => array('incipit', 'nothing', 'mode'), 'q' => array(' Ave ', 'x', '1'), 'op' => array('AND', 'OR', 'xor'),
			'open' => array('((', '', 'x'), 'close' => array('(', '', ')'));
		$this->assertSame(array(
			array('op' => 'AND', 'open' => '((', 'field' => 'incipit', 'q' => 'Ave', 'close' => ''),
			array('op' => 'AND', 'open' => '', 'field' => 'mode', 'q' => '1', 'close' => ')'),
		), gb_search_criteria($get));
		$this->assertSame(array(), gb_search_criteria(array()));
		$this->assertSame(array(), gb_search_criteria(array('field' => 'incipit', 'q' => 'x')));
		$this->assertSame(array(), gb_search_criteria(array('field' => array(array('incipit')), 'q' => array(array('x')))));
	}

	// Each criterion: operator, field, text, and the parentheses around it, if any
	private function where(...$criteria) {
		return gb_search_where(array_map(fn($c) => array('op' => $c[0], 'field' => $c[1], 'q' => $c[2], 'open' => $c[3] ?? '', 'close' => $c[4] ?? ''), $criteria));
	}

	public function testAndGoesBeforeOr(): void {
		list($sql, $params, $errors, $words) = $this->where(array('AND', 'mode', '1'), array('AND', 'language', 'fr'), array('OR', 'id', '132'));
		$this->assertSame('(((c.`mode` = ?) AND (FIND_IN_SET(?, c.language))) OR (c.id = ?)) AND c.duplicateof IS NULL', $sql);
		$this->assertSame(array('1', 'fr', 132), $params);
		$this->assertSame(array(), $errors);
		$this->assertSame('(Mode "1" AND Language "French") OR Number "132"', $words);
	}

	public function testParentheses(): void {
		$words = fn(...$c) => $this->where(...$c)[3];
		list($sql, $params, $errors, $w) = $this->where(array('AND', 'id', '1'), array('AND', 'id', '2', '('), array('OR', 'id', '3', '', ')'));
		$this->assertSame('((c.id = ?) AND ((c.id = ?) OR (c.id = ?))) AND c.duplicateof IS NULL', $sql);
		$this->assertSame(array(1, 2, 3), $params);
		$this->assertSame('Number "1" AND (Number "2" OR Number "3")', $w);
		// Nested ones, and useless ones
		$this->assertSame('((Number "1" OR Number "2") AND Number "3") OR Number "4"',
			$words(array('AND', 'id', '1', '(('), array('OR', 'id', '2', '', ')'), array('AND', 'id', '3', '', ')'), array('OR', 'id', '4')));
		$this->assertSame('Number "1" AND Number "2"', $words(array('AND', 'id', '1', '((', '))'), array('AND', 'id', '2', '(', ')')));
		// The criteria without text keep their parentheses and their OR
		$this->assertSame('(Number "1" OR Number "2") AND Number "3"',
			$words(array('AND', 'incipit', '', '('), array('AND', 'id', '1'), array('OR', 'id', '2'), array('OR', 'incipit', '', '', ')'), array('AND', 'id', '3')));
		$this->assertSame('Number "1" OR Number "2"', $words(array('AND', 'id', '1'), array('OR', 'incipit', ''), array('AND', 'id', '2')));
		$this->assertSame('Number "1"', $words(array('AND', 'id', '1'), array('AND', 'incipit', '', '(', ')')));
	}

	public function testUnbalancedParentheses(): void {
		foreach(array(array('(', ''), array('', ')'), array('((', ')'), array('(', '))')) as $p) {
			list($sql, , $errors) = $this->where(array('AND', 'id', '1', $p[0], $p[1]), array('AND', 'id', '2'));
			$this->assertNull($sql);
			$this->assertCount(1, $errors);
		}
	}

	public function testDuplicatesAreLeftOutUnlessSearched(): void {
		$this->assertSame('(c.duplicateof = ?)', $this->where(array('AND', 'duplicateof', '-1'))[0]);
		$this->assertStringContainsString('IS NULL', $this->where(array('AND', 'duplicateof', ''), array('AND', 'id', '1'))[0]);
	}

	public function testNothingOrInvalid(): void {
		$this->assertSame(array(null, array(), array(), ''), $this->where(array('AND', 'incipit', '')));
		foreach(array(array('lyrics', '...'), array('melody', '(c4) h'), array('id', 'x'), array('duplicateof', '-2'), array('usage', 'zzz')) as $c) {
			$this->assertCount(1, $this->where(array('AND', $c[0], $c[1]))[2], $c[0]);
		}
		$this->assertCount(1, $this->where(...array_fill(0, 21, array('AND', 'incipit', 'a')))[2]);
	}

	public function testValues(): void {
		$this->assertSame(array('an'), gb_search_values(array('an' => 'Antiphona', 're' => 'Responsorium'), 'an'));
		$this->assertSame(array('an'), gb_search_values(array('an' => 'Antiphona', 're' => 'Responsorium'), 'anti'));
		$this->assertSame(array('1'), gb_search_values(modes(), '1'));
	}

	public function testSources(): void {
		global $sources;
		$sources = array(43 => array('year' => 1250, 'period' => 'mid XIII<sup>th</sup> c.', 'title' => 'Hymnarium', 'editor' => 'Cistercian'));
		$this->assertSame(array(43 => 'mid XIIIth c. - Hymnarium (Cistercian)', 'none' => 'No source'), gb_search_fields()['source']['values']);
		$this->assertSame(array(43), $this->where(array('AND', 'source', '43'))[1]);
		$this->assertStringContainsString('NOT EXISTS', $this->where(array('AND', 'source', 'none'))[0]);
		$sources = null;
	}

	public function testTextIsEscaped(): void {
		$this->assertSame(array('%100\\%%'), gb_search_text('version', '100%')[1]);
		$this->assertSame(array('%iesu caelum%'), gb_search_text('incipit', 'Jesu Cælum')[1]);
		$this->assertSame(array('%Magn\\\\u00edficat(g)%', '%Magníficat(g)%'), gb_search_gabc_sql('Magníficat(g)')[1]);
	}
}
