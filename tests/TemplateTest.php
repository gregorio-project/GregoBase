<?php
use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase {
	public function testTemplatesEscapeValues() {
		$html = template_html('scores', array(
			'letters' => array('A', '<'),
			'usages' => array('an' => 'Antiphona & co'),
			'tags' => array(array('id' => '5', 'tag' => '<script>x</script>')),
			'source_list' => array(),
			'no_source' => false,
			'updates' => array('2026-12-13' => array(array('id' => '1', 'incipit' => 'Ad te', 'comment' => '"<b>"'))),
		));
		$this->assertStringContainsString('<a href="tag.php?id=5">&lt;script&gt;x&lt;/script&gt;</a>', $html);
		$this->assertStringContainsString('Antiphona &amp; co', $html);
		$this->assertStringContainsString('incipit.php?letter=%3C">&lt;</a>', $html);
		$this->assertStringContainsString('<i>&quot;&lt;b&gt;&quot;</i>', $html);
		$this->assertStringNotContainsString('<script>', $html);
	}

	public function testTemplateNamesAreChecked() {
		$this->expectException(InvalidArgumentException::class);
		template('../include/config');
	}

	public function testSelected() {
		$this->assertSame(' selected="selected"', selected(1, '1'));
		$this->assertSame('', selected(null, '0'));
	}
}
