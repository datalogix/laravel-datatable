<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $title
 * @property string|null $slug
 * @property int $is_admin
 */
class Post extends Model
{
    protected $fillable = ['title', 'slug'];
}
