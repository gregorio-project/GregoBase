<?php
use PHPUnit\Framework\TestCase;

class SourcesEditTest extends TestCase {
	public function testPageLabels() {
		// one per line, empty lines ignored, (blank) for a page without label, digits as numbers
		$this->assertSame(array('', 'i.', 'ii.', 1, 2), gb_source_pages_from_text("(blank)\ni.\n ii. \r\n1\n\n2\n"));
		$this->assertSame("(blank)\ni.\n12", gb_source_pages_to_text(array('', 'i.', 12)));
		$this->assertSame('', gb_source_pages_to_text(null));
	}

	public function testPageLabelsKeepTheirFormerValue() {
		// unchanged labels keep their type; new digit labels follow the convention of the source
		$this->assertSame(array('I', '12', 'Z'), gb_source_pages_from_text("I\n12\nZ", array('I', '11', '12')));
		$this->assertSame(array('1', '2'), gb_source_pages_from_text("1\n2", array('1', 'x')));
		$this->assertSame(array(1, 2), gb_source_pages_from_text("1\n2", array(1, 'x')));
		$this->assertSame(array('', 3), gb_source_pages_from_text("(blank)\n3", array('', 3)));
	}

	public function testHtml() {
		$this->assertTrue(gb_source_html_ok('mid XIII<sup>th</sup> c.'));
		$this->assertTrue(gb_source_html_ok('Parts I & II'));
		$this->assertTrue(gb_source_html_ok('Scans courtesy of the <a href="http://musicasacra.com/">CMAA</a>'));
		$this->assertFalse(gb_source_html_ok('x<script>alert(1)</script>'));
		$this->assertFalse(gb_source_html_ok('<img src=x onerror=alert(1)>'));
		$this->assertFalse(gb_source_html_ok('<a href="javascript:alert(1)">x</a>'));
	}

	public function testValidate() {
		list($row, $errors) = gb_source_validate(array('title' => 'Liber', 'year' => '1961', 'pages' => "i.\n1\n2",
			'urls_prefix' => 'https://example.org/', 'urls_parts' => "a\nb\nc"));
		$this->assertSame(array(), $errors);
		$this->assertSame(1961, $row['year']);
		$this->assertNull($row['period']);
		$this->assertSame('["i.",1,2]', $row['pages']);
		$this->assertSame('["https://example.org/",["a","b","c"],""]', $row['urls']);

		list(, $errors) = gb_source_validate(array('title' => '', 'year' => 'MCM'));
		$this->assertCount(2, $errors);
		list(, $errors) = gb_source_validate(array('title' => 'x', 'pages' => "1\n2", 'urls_prefix' => 'https://e/', 'urls_parts' => 'a'));
		$this->assertCount(1, $errors);
		list(, $errors) = gb_source_validate(array('title' => 'x', 'pages' => str_repeat('a', GB_SOURCE_PAGE_MAX + 1)));
		$this->assertCount(1, $errors);
		list(, , $warnings) = gb_source_validate(array('title' => 'x', 'year' => '1900', 'pages' => "1\n1"));
		$this->assertCount(1, $warnings);
	}

	public function testFacsimileLinks() {
		// (blank) is a page without link; the start may be empty, each part being a whole address
		list($row, $errors) = gb_source_validate(array('title' => 'x', 'pages' => "1\n2\n3",
			'urls_prefix' => 'https://e.org/p/', 'urls_parts' => "10\n(blank)\n12", 'urls_suffix' => '.jpg'));
		$this->assertSame(array(), $errors);
		$urls = json_decode($row['urls'], true);
		$this->assertSame('https://e.org/p/10.jpg', gb_source_page_url($urls, 0));
		$this->assertNull(gb_source_page_url($urls, 1));
		$this->assertNull(gb_source_page_url($urls, 3));
		list(, $errors) = gb_source_validate(array('title' => 'x', 'pages' => "1\n2",
			'urls_parts' => "https://library-a.org/f1\nhttp://library-b.org/f2"));
		$this->assertSame(array(), $errors);
		// every address must be http(s), nothing that could leave the href attribute
		foreach(array("javascript:alert(1)\nhttps://a/", "https://a/\"x\nhttps://b/", "ftp://a/\nhttps://b/") as $parts) {
			list(, $errors) = gb_source_validate(array('title' => 'x', 'pages' => "1\n2", 'urls_parts' => $parts));
			$this->assertCount(1, $errors, $parts);
		}
		$this->assertNull(gb_source_page_url(null, 0));
	}

	public function testUnchangedFormChangesNothing() {
		// the values of the form of an existing row give back that row, spaces and JSON layout included
		$former = array('title' => 'Liber', 'editor' => 'Solesmes', 'year' => 1961, 'period' => null,
			'description' => "US edition\r\n", 'caption' => ' Scans', 'pages' => '["", "i.", 1, "2"]',
			'urls' => '["https://e/", [10, "11", 12, 13], "?x"]');
		list($row, $errors) = gb_source_validate(gb_source_form_values($former), $former);
		$this->assertSame(array(), $errors);
		foreach(array('title', 'editor', 'period', 'description', 'caption', 'pages', 'urls') as $f) {
			$this->assertSame($former[$f], $row[$f], $f);
		}
		$this->assertSame(1961, $row['year']);
	}

	public function testPageChants() {
		// issue #95: the chants of a page, with those begun on an earlier page that go on here
		$pages = array('1', '2', '3', '3', '4');
		$chants = array('1' => array(array(10, 1, 3), array(11, 2, 0)), '3' => array(array(12, 0, 1)));
		$ids = function($i) use($pages, $chants) {
			return array_map(function($c) { return array($c['id'], $c['part'], $c['continued'], $c['continues']); },
				gb_source_page_chants($pages, $chants, $i));
		};
		$this->assertSame(array(array(10, 1, false, true), array(11, 1, false, false)), $ids(0));
		$this->assertSame(array(array(10, 2, true, true)), $ids(1));
		$this->assertSame(array(array(10, 3, true, false), array(12, 1, false, false)), $ids(2));
		// the second page labelled 3: its chants begin there again, chant 10 is over
		$this->assertSame(array(array(12, 1, false, false)), $ids(3));
		$this->assertSame(array(), $ids(4));
		$this->assertSame(0, gb_source_page_chants($pages, $chants, 0)[1]['extent']);
	}
}
