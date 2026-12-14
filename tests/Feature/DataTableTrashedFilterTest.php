<?php

namespace Datalogix\DataTable\Tests\Feature;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Filters\TrashedFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use LogicException;

uses(TestCase::class);

beforeEach(function () {
    Schema::create('trashable_posts', function ($table) {
        $table->id();
        $table->string('title');
        $table->timestamps();
        $table->softDeletes();
    });

    $this->kept = TrashablePost::create(['title' => 'Kept']);
    $this->deleted = TrashablePost::create(['title' => 'Deleted']);
    $this->deleted->delete();
});

test('deleted rows are left out until the filter lists them, along with the others or alone', function () {
    Livewire::test(TrashablePostsTable::class)
        ->assertDataTableSees('posts', $this->kept)
        ->assertDataTableDoesntSee('posts', $this->deleted)
        ->filterDataTable('posts', 'trashed', 'with')
        ->assertDataTableSees('posts', $this->kept, $this->deleted)
        ->filterDataTable('posts', 'trashed', 'only')
        ->assertDataTableSees('posts', $this->deleted)
        ->assertDataTableDoesntSee('posts', $this->kept)
        ->filterDataTable('posts', 'trashed', 'anything')
        ->assertDataTableDoesntSee('posts', $this->deleted);
});

test('a row action runs on a deleted row', function () {
    Livewire::test(TrashablePostsTable::class)
        ->filterDataTable('posts', 'trashed', 'only')
        ->assertDataTableActionVisible('posts', 'restore', $this->deleted)
        ->callDataTableAction('posts', 'restore', $this->deleted);

    expect($this->deleted->fresh()->trashed())->toBeFalse();
});

test('a bulk action runs on deleted rows', function () {
    Livewire::test(TrashablePostsTable::class)
        ->filterDataTable('posts', 'trashed', 'only')
        ->callDataTableBulkAction('posts', 'restoreAll', [$this->deleted]);

    expect($this->deleted->fresh()->trashed())->toBeFalse();
});

test('without the filter a deleted row stays out of reach', function () {
    $builder = DataTableBuilder::make(key: 'posts')->for(TrashablePost::class)->column(TextColumn::make('title'));

    expect($builder->resolveRecord($this->deleted->id))->toBeNull()
        ->and($builder->filter(TrashedFilter::make())->resolveRecord($this->deleted->id)?->title)->toBe('Deleted');
});

test('the filter needs a model with soft deletes', function () {
    DataTableBuilder::make(key: 'posts')->for(Post::class)->filter(TrashedFilter::make())->apply(DataTableState::fromArray([]));
})->throws(LogicException::class, 'A TrashedFilter needs a model that uses SoftDeletes');

test('the filter picks a single value', function () {
    expect(TrashedFilter::make()->multiple(false)->isMultiple())->toBeFalse()
        ->and(fn () => TrashedFilter::make()->multiple())->toThrow(LogicException::class);
});

test('the options are translated', function () {
    app()->setLocale('pt_BR');

    expect(TrashedFilter::make()->getOptions())->toBe(['with' => 'Com excluídos', 'only' => 'Só excluídos']);
});

class TrashablePost extends Model
{
    use SoftDeletes;

    protected $fillable = ['title'];
}

class TrashablePostsTable extends Component
{
    use InteractsWithDataTable;

    public function posts(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(TrashablePost::class)
            ->column(TextColumn::make('title'))
            ->filter(TrashedFilter::make())
            ->action(Action::make('restore')->visible(fn (TrashablePost $post) => $post->trashed())->handleUsing(fn (TrashablePost $post) => $post->restore()))
            ->bulkAction(BulkAction::make('restoreAll')->handleUsing(fn (Collection $posts) => $posts->each->restore()));
    }

    public function render()
    {
        return view('fixtures::posts-table');
    }
}
