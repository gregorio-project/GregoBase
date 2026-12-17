<?php
use PHPUnit\Framework\TestCase;

class TemplateTest extends TestCase {
	public function testTemplatesEscapeValues() {
		$html = template_html('scores', array(
			'letters' => array('A', '<'),
			'usages' => array('Office' => array('an' => 'Antiphona & co')),
			'languages' => array('fr' => 3),
			'nabc' => 2,
			'tags' => array(array('id' => '5', 'tag' => '<script>x</script>', 'n' => '7')),
			'tag_count' => 300,
			'source_list' => array(9 => array('period' => '', 'year' => 1912, 'editor' => 'Vatican', 'title' => 'A &amp; B', 'description' => '<i>"d"</i>', 'count' => 4)),
			'no_source' => false,
			'updates' => array('2026-12-13' => array(array('id' => '1', 'incipit' => 'Ad te', 'comment' => '"<b>"'))),
		));
		$this->assertStringContainsString('<a href="/tag/5">&lt;script&gt;x&lt;/script&gt;</a> <span class="count">7</span>', $html);
		$this->assertStringContainsString('<a href="/tags">All the 300 tags</a>', $html);
		$this->assertStringContainsString('<a href="/language/fr">French</a>', $html);
		$this->assertStringContainsString('<a href="/feature/nabc">', $html);
		$this->assertStringContainsString('title="&quot;d&quot;"><a href="/source/9"><span class="year">1912</span> A &amp; B</a>', $html);
		$this->assertStringContainsString('Antiphona &amp; co', $html);
		$this->assertStringContainsString('/incipit/%3C">&lt;</a>', $html);
		$this->assertStringContainsString('<i>&quot;&lt;b&gt;&quot;</i>', $html);
		$this->assertStringNotContainsString('<script>', $html);
	}

	public function testTagsTemplate() {
		$html = template_html('tags', array(
			'groups' => gb_tags_by_letter(array(array('id' => '1', 'tag' => 'Ædes', 'n' => 2), array('id' => '2', 'tag' => '1/1 <x>', 'n' => 1))),
			'count' => 2,
		));
		$this->assertStringContainsString('<h3 id="letter-A">A</h3>', $html);
		$this->assertStringContainsString('<h3 id="letter-other">#</h3>', $html);
		$this->assertStringContainsString('1/1 &lt;x&gt;', $html);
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
