<?php
use PHPUnit\Framework\TestCase;

class SourcePdfTest extends TestCase {
	public function testLabelsFromRules() {
		// pages before the first rule have no label; the number goes up until the next rule
		$rules = array(array('from' => 3, 'label' => '1'), array('from' => 6, 'label' => '1*'), array('from' => 8, 'label' => '<5>'));
		$this->assertSame(array('', '', 1, 2, 3, '1*', '2*', '<5>', '<6>'), gb_pdf_labels(9, $rules));
		// digits as strings, as some sources keep them
		$this->assertSame(array('1', '2'), gb_pdf_labels(2, array(array('from' => 1, 'label' => '1')), true));
	}

	public function testLabelsKeepTheirForm() {
		// leading zeros, text around the number, a label without number repeated, a blank page
		$this->assertSame(array('008', '009', '010'), gb_pdf_labels(3, array(array('from' => 1, 'label' => '008'))));
		$this->assertSame(array('[12]', '[13]'), gb_pdf_labels(2, array(array('from' => 1, 'label' => '[12]'))));
		$this->assertSame(array('p. 9a', 'p. 10a'), gb_pdf_labels(2, array(array('from' => 1, 'label' => 'p. 9a'))));
		$this->assertSame(array('Tab.', 'Tab.', ''), gb_pdf_labels(3, array(array('from' => 1, 'label' => 'Tab.'), array('from' => 3, 'label' => ''))));
		$this->assertSame(array(), gb_pdf_labels(0, array(array('from' => 1, 'label' => '1'))));
	}

	public function testParseRules() {
		list($rules, $errors) = gb_pdf_parse_rules(array('10', '', '2'), array('1*', '', '(blank)'));
		$this->assertSame(array(), $errors);
		$this->assertSame(array(array('from' => 2, 'label' => ''), array('from' => 10, 'label' => '1*')), $rules);
		list(, $errors) = gb_pdf_parse_rules(array('0', 'x', '3', '3'), array('1', '1', '1', '2'));
		$this->assertCount(3, $errors); // page 0, not a number, page 3 twice
		list(, $errors) = gb_pdf_parse_rules(array('8'), array('1'), 7);
		$this->assertCount(1, $errors); // beyond the PDF
		list(, $errors) = gb_pdf_parse_rules(array('1'), array(str_repeat('9', GB_SOURCE_PAGE_MAX + 1)));
		$this->assertCount(1, $errors);
	}

	public function testInsertion() {
		// labels inserted before the image 1 (from 0); beyond the labels: pages without label up to there
		$this->assertSame(array('i', 1, 2, 'ii', 'iii'), gb_pdf_insert_labels(array('i', 'ii', 'iii'), 1, array(1, 2)));
		$this->assertSame(array('i', '', '', 1), gb_pdf_insert_labels(array('i'), 3, array(1)));
		$this->assertSame(array(1), gb_pdf_insert_labels(null, 0, array(1)));
		// images without label count: none is left behind
		$this->assertSame(7, gb_pdf_slots(array(1, 2, 3, 4, 5), 7));
		$this->assertSame(5, gb_pdf_slots(array(1, 2, 3, 4, 5), 0));
	}

	public function testGeneratedLabelsNotTooLong() {
		$labels = gb_pdf_labels(2, array(array('from' => 1, 'label' => str_repeat('9', GB_SOURCE_PAGE_MAX))));
		$this->assertNotNull(gb_pdf_check_labels(array('id' => 0, 'pages' => '[]'), 'insert', $labels));
		$this->assertNull(gb_pdf_check_labels(array('id' => 0, 'pages' => '[]'), 'insert', array(1, 2)));
	}

	public function testChunkSize() {
		$this->assertSame(1048576, gb_pdf_chunk_size('2M', '8M'));
		$this->assertSame(8388608, gb_pdf_chunk_size('1G', '1G'));
		$this->assertSame(262144, gb_pdf_chunk_size('100K', '8M'));
		$this->assertTrue(gb_pdf_digits_as_strings(array('i', '1', '2')));
		$this->assertFalse(gb_pdf_digits_as_strings(array('i', 1, '2')));
		$this->assertFalse(gb_pdf_digits_as_strings(array()));
	}
}
