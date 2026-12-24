<?php
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase {
	protected function setUp(): void {
		$_SERVER['SCRIPT_NAME'] = '/index.php';
	}

	public function testRoutes() {
		$this->assertSame(array('home', array()), gb_route(''));
		$this->assertSame(array('chant', array('id' => '132')), gb_route('chant/132'));
		$this->assertSame(array('chant_edit', array('id' => '132')), gb_route('/chant/132/edit/'));
		$this->assertSame(array('chant_edit', array()), gb_route('chant/new'));
		$this->assertSame(array('download', array('id' => '132', 'format' => 'gabc')), gb_route('chant/132/gabc'));
		$this->assertSame(array('history', array('id' => '132', 'time' => '1700000000', 'user' => '7')), gb_route('chant/132/history/1700000000/7'));
		$this->assertSame(array('incipit', array('letter' => '')), gb_route('incipit'));
		$this->assertSame(array('incipit', array('letter' => 'Æ')), gb_route('incipit/%C3%86'));
		$this->assertSame(array('source', array('id' => 'none')), gb_route('source/none'));
		$this->assertSame(array('source_edit', array()), gb_route('source/new'));
		$this->assertSame(array('quality', array('check' => '')), gb_route('data-quality'));
		$this->assertSame(array('quality', array('check' => 'incipit-ascii')), gb_route('data-quality/incipit-ascii'));
		$this->assertSame(array('source_edit', array('id' => '12')), gb_route('source/12/edit'));
		$this->assertSame(array('source_import', array('id' => '12')), gb_route('source/12/import'));
		$this->assertSame(array('suggestions', array('of' => 'tags')), gb_route('tags/suggestions'));
		$this->assertSame(array('page', array('p' => 'about')), gb_route('about'));
		$this->assertSame(array('feature', array('f' => 'nabc')), gb_route('feature/nabc'));
		$this->assertSame(array('tags', array()), gb_route('tags'));
		$this->assertSame(array('search', array()), gb_route('search'));
		$this->assertSame(array('moved', array('to' => 'participate')), gb_route('todo'));
		$this->assertSame('/participate', gb_legacy_url('page', array('p' => 'todo')));
		$this->assertSame(array('suggestions', array('of' => 'versions')), gb_route('versions/suggestions'));
		$this->assertSame(array('language', array('code' => 'fr')), gb_route('language/fr'));
		$this->assertNull(gb_route('language/French'));
		$this->assertNull(gb_route('nabc'));
		$this->assertNull(gb_route('news'));
		$this->assertNull(gb_route('chant/abc'));
		$this->assertNull(gb_route('chant/132/exe'));
	}

	public function testLinks() {
		$this->assertSame('/chant/132', u('chant/132'));
		$this->assertSame('/', u());
		$this->assertSame('/updates?user=7&days=365', u('updates', array('user' => 7, 'days' => 365)));
		$this->assertSame('/chant/1/image', u('chant/1/image', array('v' => null)));
		$_SERVER['SCRIPT_NAME'] = '/gregobase/index.php';
		$this->assertSame('/gregobase/scores', u('scores'));
	}

	public function testFormerAddresses() {
		$this->assertSame('/chant/132', gb_legacy_url('chant', array('id' => '132')));
		$this->assertSame('/scores', gb_legacy_url('chant', array('id' => 'x')));
		$this->assertSame('/chant/new?source=3&page=12', gb_legacy_url('chant_edit', array('source' => '3', 'page' => '12')));
		$this->assertSame('/feature/euouae', gb_legacy_url('euouae', array()));
		$this->assertSame('/chant/5/edit', gb_legacy_url('chant_edit', array('id' => '5')));
		$this->assertSame('/chant/5/image?force=1&back=1', gb_legacy_url('chant_img', array('id' => '5', 'force' => '1', 'back' => '1')));
		$this->assertSame('/chant/5/pdf?1verse=1', gb_legacy_url('download', array('id' => '5', 'format' => 'pdf', '1verse' => '1')));
		$this->assertNull(gb_legacy_url('download', array('id' => '5', 'format' => 'exe')));
		$this->assertSame('/chant/132/history/1700000000/7', gb_legacy_url('history', array('changeset' => '1700000000|132|7')));
		$this->assertSame('/incipit/%C3%86?mode=1', gb_legacy_url('incipit', array('letter' => 'Æ', 'mode' => '1')));
		$this->assertSame('/incipit', gb_legacy_url('incipit', array('letter' => '')));
		$this->assertSame('/tag/5?mode=8', gb_legacy_url('tag', array('id' => '5', 'mode' => '8')));
		$this->assertSame('/about', gb_legacy_url('page', array('p' => 'about')));
		$this->assertSame('/', gb_legacy_url('page', array('p' => 'news')));
		$this->assertSame('/lost-password?key=abc', gb_legacy_url('lostpassword', array('key' => 'abc')));
		$this->assertSame('/register', gb_legacy_url('wp-login', array('action' => 'register')));
		$this->assertSame('/login?redirect_to=%2Fchant%2F1', gb_legacy_url('wp-login', array('redirect_to' => '/chant/1')));
		$this->assertSame('/updates?days=30', gb_legacy_url('updates', array('days' => '30')));
		$this->assertSame('/pleasefix', gb_legacy_url('pleasefix', array()));
		$this->assertSame('/data-quality/gregorio', gb_legacy_url('gregorio-errors', array()));
		$this->assertNull(gb_legacy_url('nothing', array()));
	}
}
