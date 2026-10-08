<?php

namespace Datalogix\DataTable\Tests\Unit\Concerns;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Tests\Fixtures\Post;
use Datalogix\DataTable\Tests\TestCase;
use InvalidArgumentException;
use LogicException;

class InteractsWithActionsTest extends TestCase
{
    public function test_has_actions_is_false_by_default_and_true_once_one_is_registered(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-none')->for(Post::class);

        $this->assertFalse($builder->hasActions());

        $builder->action(Action::show());

        $this->assertTrue($builder->hasActions());
    }

    public function test_actions_display_defaults_to_inline(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-default-display')
            ->for(Post::class)
            ->action(Action::show());

        $this->assertFalse($builder->shouldUseActionsDropdownForCount(10));
    }

    public function test_actions_as_dropdown_switches_the_display_mode(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-dropdown')
            ->for(Post::class)
            ->actionsAsDropdown();

        $this->assertTrue($builder->shouldUseActionsDropdownForCount(3));
    }

    public function test_actions_inline_switches_back_to_inline(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-inline')
            ->for(Post::class)
            ->actionsAsDropdown()
            ->actionsInline();

        $this->assertFalse($builder->shouldUseActionsDropdownForCount(10));
    }

    public function test_dropdown_threshold_boundary_is_respected(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-threshold')
            ->for(Post::class)
            ->actionsAsDropdown(threshold: 3);

        $this->assertFalse($builder->shouldUseActionsDropdownForCount(2));
        $this->assertTrue($builder->shouldUseActionsDropdownForCount(3));
        $this->assertTrue($builder->shouldUseActionsDropdownForCount(4));
    }

    public function test_dropdown_threshold_is_clamped_to_a_minimum_of_one(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-threshold-clamp')
            ->for(Post::class)
            ->actionsAsDropdown(threshold: 0);

        $this->assertTrue($builder->shouldUseActionsDropdownForCount(1));
    }

    public function test_actions_display_refuses_an_unknown_mode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The actions display [not-a-real-mode] is not valid: use [inline] or [dropdown].');

        DataTableBuilder::make(key: 'actions-unknown-mode')->actionsDisplay('not-a-real-mode');
    }

    public function test_find_action_returns_the_matching_action(): void
    {
        $show = Action::show();

        $builder = DataTableBuilder::make(key: 'actions-find')
            ->for(Post::class)
            ->action($show)
            ->action(Action::edit());

        $this->assertSame($show, $builder->findAction('show'));
    }

    public function test_find_action_returns_null_when_not_found(): void
    {
        $builder = DataTableBuilder::make(key: 'actions-find-missing')
            ->for(Post::class)
            ->action(Action::show());

        $this->assertNull($builder->findAction('missing'));
    }

    public function test_two_actions_by_the_same_name_are_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The data table already has an action named [edit]. Give each action its own name.');

        DataTableBuilder::make(key: 'actions-duplicate')->action(Action::edit())->action(Action::make('edit'));
    }
}
