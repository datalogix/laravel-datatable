<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

uses(TestCase::class);

test('sql server gets an explicit escape and a literal bracket', function () {
    $this->withQueryGrammar(SqlServerGrammar::class, function (): void {
        $query = Post::query();

        LikeMode::Any->apply($query, 'title', '100%[a]');

        $this->assertStringContainsString('like ? escape ?', strtolower($query->toSql()));
        expect($query->getBindings())->toBe(['%100\\%\\[a]%', '\\']);
    });
});
