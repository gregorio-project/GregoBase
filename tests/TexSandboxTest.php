<?php
use PHPUnit\Framework\TestCase;

/*
 * include/tex_sandbox.lua in a real LuaLaTeX, without GB_TEX_WRAPPER (skipped when lualatex isn't installed).
 */
class TexSandboxTest extends TestCase {
	public function testFilesOfTheSiteAreOutOfReach() {
		if(!trim((string)shell_exec('command -v lualatex'))) $this->markTestSkipped('lualatex not installed');
		$site = dirname(__DIR__);
		$read = $site.'/composer.json';
		$write = $site.'/scores/sandbox-test.txt';
		$cwd = getcwd();
		$GLOBALS['GB_RENDER'] = array('id' => 0, 'dir' => null, 'log' => array(), 'gregorio_version' => null);
		$dir = workdir();
		file_put_contents($dir.'/t.lua', "
			local function result(name, f, ...)
				local ok, v = pcall(f, ...)
				texio.write_nl('log', 'RESULT '..name..' '..((ok and v) and 'allowed' or 'refused'))
			end
			result('io.open', io.open, '$read')
			result('io.loaddata', io.loaddata, '$read')
			result('gzip.open', gzip.open, '$read')
			result('io.open-w', io.open, '$write', 'w')
			result('io.savedata', io.savedata, '$write', 'x')
			result('gzip.open-w', gzip.open, '$write', 'w')
			result('os.execute', os.execute, 'true')
			result('own-directory', io.savedata, 'own.txt', 'x')
			result('own-directory-read', io.loaddata, 'own.txt')
		");
		file_put_contents($dir.'/t.tex', "\\documentclass{article}\n\\begin{document}\n"
			."\\directlua{dofile(os.getenv('GB_SANDBOX_LUA'))}\n\\directlua{dofile('t.lua')}\nx\n\\end{document}\n");
		try {
			tex_exec('lualatex --no-shell-escape --nosocket --interaction=nonstopmode t.tex', $out, false);
			preg_match_all('/^RESULT (\S+) (\w+)/m', (string)@file_get_contents($dir.'/t.log'), $m);
			$this->assertFileExists($dir.'/t.pdf', implode("\n", array_slice($out, -15)));
			$this->assertFileDoesNotExist($write);
		} finally {
			chdir($cwd);
			remove_workdir($dir);
			$GLOBALS['GB_RENDER']['dir'] = null;
			@unlink($write);
		}
		$this->assertSame(array(
			'io.open' => 'refused', 'io.loaddata' => 'refused', 'gzip.open' => 'refused',
			'io.open-w' => 'refused', 'io.savedata' => 'refused', 'gzip.open-w' => 'refused',
			'os.execute' => 'refused', 'own-directory' => 'allowed', 'own-directory-read' => 'allowed',
		), array_combine($m[1], $m[2]));
	}
}
