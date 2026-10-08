<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

/**
 * SQL Server has no default LIKE escape, and reads [a-z] as a set of characters.
 */
class LikeModeSqlServerTest extends TestCase
{
    public function test_sql_server_gets_an_explicit_escape_and_a_literal_bracket(): void
    {
        $this->withQueryGrammar(SqlServerGrammar::class, function (): void {
            $query = Post::query();

            LikeMode::Any->apply($query, 'title', '100%[a]');

            $this->assertStringContainsString('like ? escape ?', strtolower($query->toSql()));
            $this->assertSame(['%100\\%\\[a]%', '\\'], $query->getBindings());
        });
    }
}
