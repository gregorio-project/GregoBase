<?php
use PHPUnit\Framework\TestCase;

// Pieces of SQL built by the code: the values always go to the parameters
final class QueryTest extends TestCase
{
	public function testModeFilter(): void
	{
		$params = array('an');
		$this->assertSame('', mode_where_clause('', $params));
		$this->assertSame('', mode_where_clause(null, $params));
		$this->assertSame(' AND (`mode` IS NULL OR `mode` = "")', mode_where_clause('none', $params));
		$this->assertSame(array('an'), $params);
		$this->assertSame(' AND `mode` = ?', mode_where_clause('8" OR 1=1 --', $params));
		$this->assertSame(array('an', '8" OR 1=1 --'), $params);
	}

	public function testPlaceholders(): void
	{
		$this->assertSame('?, ?, ?', db_placeholders(array(1, 2, 3)));
		$this->assertSame('?', db_placeholders(array()));
	}

	public function testTablePrefix(): void
	{
		$this->assertSame('gregobase_chants', db('chants'));
	}
}
