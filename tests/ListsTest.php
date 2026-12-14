<?php
use PHPUnit\Framework\TestCase;

// Lists of the /scores and /tags pages: languages, tags by letter (include/language.php, include/tags.php)
final class ListsTest extends TestCase
{
	public function testLanguageCounts(): void
	{
		$counts = gb_language_counts(array(
			array('language' => 'la', 'n' => '100'),
			array('language' => 'la,fr', 'n' => '3'),
			array('language' => 'fr', 'n' => '2'),
			array('language' => 'en', 'n' => '5'),
			array('language' => null, 'n' => '1'),
		));
		$this->assertSame(array('la' => 104, 'en' => 5, 'fr' => 5), $counts);
	}

	public function testSortKeyAndLetter(): void
	{
		$this->assertSame('aeterna', gb_sort_key('Æterna'));
		$this->assertSame('in praesentatione', gb_sort_key('In Præsentatione'));
		$this->assertSame('annuntiatione domini', gb_sort_key('Annuntiatione Dómini'));
		$this->assertSame('A', gb_index_letter('Ædes'));
		$this->assertSame('E', gb_index_letter('Español'));
		$this->assertSame('#', gb_index_letter('1/1 ad Off. lect. A1'));
		$this->assertSame('#', gb_index_letter(''));
	}

	public function testTagsByLetter(): void
	{
		$groups = gb_tags_by_letter(array(
			array('tag' => 'Ad Laudes'), array('tag' => 'Æterna'), array('tag' => '40 hours'), array('tag' => 'Benedicamus'),
		));
		$this->assertSame(array('#', 'A', 'B'), array_keys($groups));
		$this->assertCount(2, $groups['A']);
	}
}
