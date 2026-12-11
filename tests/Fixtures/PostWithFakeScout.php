<?php

namespace Datalogix\DataTable\Tests\Fixtures;

/**
 * InteractsWithSearch::applyScoutSearch() only checks method_exists($model, 'search') before calling
 * $model->search(), and only uses the builder's $limit, take() and keys(): it never requires the real
 * Laravel\Scout\Searchable trait. laravel/scout isn't installed here (only suggested), so this fixture
 * fakes just that shape.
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
