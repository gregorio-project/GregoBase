<?php
use PHPUnit\Framework\TestCase;

// Counting of the music of a score, so that an agent can't remove signs (include/gabc_music.php)
final class GabcMusicTest extends TestCase
{
	private static function counts(string $gabc, string $verses = ''): array
	{
		return gb_music_counts(json_encode($gabc), $verses);
	}

	public function testCountsNotesAndSigns(): void
	{
		$n = self::counts("(c4) A(f.)ve(g_h') Ma(hw~)ri(gx g)a(f) (::)");
		$this->assertSame(1, $n['clefs']);
		$this->assertSame(6, $n['notes']); // f g h h g f (gx is a flat, not a note)
		$this->assertSame(1, $n['accidentals']);
		$this->assertSame(1, $n['dots']);
		$this->assertSame(2, $n['episemas']);
		$this->assertSame(1, $n['quilismas']);
		$this->assertSame(1, $n['liquescents']);
		$this->assertSame(2, $n['bars']);
	}

	public function testSoftAccidentals(): void
	{
		// gregorio 6.1: soft flat X and natural Y (Dominican books), and a non-breaking cut !/
		$before = self::counts("(c4) Me(ixhi/hg)mo(g) (::)");
		$after = self::counts("(c4) Me(iXhi!/hg)mo(g) (::)");
		$this->assertSame(1, $after['accidentals']);
		$this->assertSame($before['notes'], $after['notes']);
		$this->assertSame(array(), gb_music_lost($before, $after));
		$this->assertSame(array('accidentals' => 1), gb_music_lost($after, self::counts("(c4) Me(ihi!/hg)mo(g) (::)")));
	}

	public function testTheTextDoesNotCount(): void
	{
		$this->assertSame(self::counts('(c4) A(f)ve.(g)'), self::counts("(c4) A, b; c: d.(f)ve.(g)"));
	}

	public function testHeadersAndAttributes(): void
	{
		$n = self::counts("name: x.;\n%%\n(c4) A(f[ll:1]{g})");
		$this->assertSame(1, $n['attributes']);
		$this->assertSame(2, $n['notes']);
		$this->assertSame(0, $n['dots']);
	}

	public function testListOfElementsAndVerses(): void
	{
		$column = json_encode(array(array('tex', '\\gresetclivisalignment{never}', array()), array('gabc', '(c4) A(f)', array())));
		$n = gb_music_counts($column, '(c4) B(g.)');
		$this->assertSame(2, $n['notes']);
		$this->assertSame(2, $n['clefs']);
		$this->assertSame(1, $n['dots']);
	}

	public function testNabc(): void
	{
		$n = self::counts('(c4) A(f|vi) B(g|pu)');
		$this->assertSame(2, $n['notes']);
		$this->assertSame(4, $n['nabc']);
		$this->assertSame(0, $n['virgas']); // "vi" is NABC, not a virga
	}

	public function testLost(): void
	{
		// A lone (.) emptied, as the automatic corrections of December 2026 did
		$before = self::counts('(c4) A(f) (.) ve(g)');
		$after = self::counts('(c4) A(f) () ve(g)');
		$this->assertSame(array('dots' => 1), gb_music_lost($before, $after));
		// A sign moved after its note: nothing lost, but the music changed
		$this->assertSame(array(), gb_music_lost(self::counts("(c4) A('f)"), self::counts("(c4) A(f')")));
		$this->assertTrue(gb_music_changed(json_encode("(c4) A('f)"), '', json_encode("(c4) A(f')"), ''));
		$this->assertFalse(gb_music_changed(json_encode('(c4) A(f)'), '', json_encode('(c4) Á(f)'), ''));
	}
}
