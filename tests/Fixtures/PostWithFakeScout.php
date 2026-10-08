<?php

namespace Datalogix\DataTable\Tests\Fixtures;

/**
 * InteractsWithSearch::applyScoutSearch() only checks method_exists($model, 'search')
 * before calling $model::search(...)->keys() - it never actually requires the real
 * Laravel\Scout\Searchable trait. Since laravel/scout isn't installed in this project
 * (only "suggested"), this fixture fakes just enough of that shape to exercise the
 * success path without adding a real dependency.
 */
class PostWithFakeScout extends Post
{
    protected $table = 'posts';

    public static ?string $lastSearchTerm = null;

    public static array $keys = [];

    public static function search(string $term): FakeScoutBuilder
    {
        static::$lastSearchTerm = $term;

        return new FakeScoutBuilder(static::$keys);
    }
}
