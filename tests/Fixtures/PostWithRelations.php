<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Schema;

/**
 * A post with an author (who works at a company) and tags. createSchema() adds what the posts table
 * of the base TestCase doesn't have.
 *
 * @property string $title
 */
class PostWithRelations extends Model
{
    protected $table = 'posts';

    protected $guarded = [];

    public static function createSchema(): void
    {
        Schema::create('companies', function ($table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('authors', function ($table) {
            $table->id();
            $table->string('name');
            $table->foreignId('company_id')->nullable();
        });

        Schema::create('tags', function ($table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('post_tag', function ($table) {
            $table->foreignId('post_id');
            $table->foreignId('tag_id');
        });

        Schema::table('posts', function ($table) {
            $table->foreignId('author_id')->nullable();
            $table->nullableMorphs('owner');
        });
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }

    /**
     * The author, unless it is Bob: a relation with a constraint of its own.
     */
    public function notBob(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'author_id')->where('name', '!=', 'Bob');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag', 'post_id', 'tag_id');
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Not a relation: it takes a parameter (RelationPath must leave "titled.x" alone).
     */
    public function titled(string $prefix): string
    {
        return $prefix.$this->title;
    }

    public static int $summaryCalls = 0;

    /**
     * Not a relation: its return type says so, and RelationPath must not call it to find out ($summaryCalls counts).
     */
    public function summary(): string
    {
        self::$summaryCalls++;

        return (string) $this->title;
    }
}
