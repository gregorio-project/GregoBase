<?php
use PHPUnit\Framework\TestCase;

// Sorting of the chants of a list (custom_cmp, include/functions.php)
final class SortTest extends TestCase
{
	private static function chant(string $incipit, string $usage = 'an', string $version = ''): array
	{
		return array('incipit' => $incipit, 'office-part' => $usage, 'version' => $version);
	}

	private static function sorted(array $incipits): array
	{
		$chants = array_map(fn($i) => self::chant($i), $incipits);
		usort($chants, 'custom_cmp');
		return array_column($chants, 'incipit');
	}

	public function testRomanNumbers(): void
	{
		$this->assertSame(1, RomanNumber::Roman2Int('I'));
		$this->assertSame(4, RomanNumber::Roman2Int('IV'));
		$this->assertSame(1994, RomanNumber::Roman2Int('MCMXCIV'));
		$this->assertSame(0, RomanNumber::Roman2Int('N'));
		$this->assertFalse(RomanNumber::Roman2Int('IIII'));
	}

	public static function orders(): array
	{
		return array(
			'roman numbers by value' => array(array('Dominica II', 'Dominica IV', 'Dominica IX', 'Dominica X')),
			'days of the week in order' => array(array('Feria monday', 'Feria tuesday', 'Feria friday', 'Feria saturday')),
			'hours in order' => array(array('Ad lauds', 'Ad terce', 'Ad vespers', 'Ad compline')),
			'arabic numbers by value' => array(array('Psalmus 9', 'Psalmus 10', 'Psalmus 109')),
			'numbers after a letter' => array(array('Ps 9', 'Ps 23', 'Ps 109', 'Ps 209')),
			'alphabetical, case-insensitive' => array(array('ad te levavi', 'Benedicta', 'credo')),
		);
	}

	public function testOrders(): void
	{
		foreach(self::orders() as $name => list($expected)) {
			$this->assertSame($expected, self::sorted(array_reverse($expected)), $name);
			$shuffled = $expected;
			usort($shuffled, fn($a, $b) => strcmp(md5($a), md5($b)));
			$this->assertSame($expected, self::sorted($shuffled), $name);
		}
	}

	public function testSameIncipitByUsageThenVersion(): void
	{
		$chants = array(
			self::chant('Asperges me', 'an', 'Solesmes'),
			self::chant('Asperges me', 'an', 'Monastic'),
			self::chant('Asperges me', 'al'),
		);
		usort($chants, 'custom_cmp');
		$this->assertSame(array('al', 'an', 'an'), array_column($chants, 'office-part'));
		$this->assertSame(array('', 'Monastic', 'Solesmes'), array_column($chants, 'version'));
	}

	public function testEqual(): void
	{
		$this->assertSame(0, custom_cmp(self::chant('Kyrie IV'), self::chant('Kyrie IV')));
	}

	public function testRomanNumberWithLetter(): void
	{
		// "IIIa": the number III followed by the letter a
		$this->assertSame(array('Kyrie', 'III', 'a'), custom_split('Kyrie IIIa'));
		$this->assertSame(array('Ps', '109', 'Dixit', '2', 'b'), custom_split('Ps. 109, Dixit 2b'));
		$this->assertSame(array('Tonus', 'II', 'b'), custom_split('Tonus II b'));
		$this->assertSame(array('Kyrie III', 'Kyrie IIIa', 'Kyrie IV'), self::sorted(array('Kyrie IV', 'Kyrie IIIa', 'Kyrie III')));
	}
}
