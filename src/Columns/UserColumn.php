<?php

namespace Datalogix\DataTable\Columns;

use Closure;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Model;

/**
 * A user's avatar, name and email: the related user the column names (UserColumn::make('author')), or the row
 * itself on a table of users, where the column names one of its attributes (UserColumn::make('name')).
 */
class UserColumn extends Column
{
    /**
     * Whether the column names a relation of the table's model, as usingModel() found out.
     */
    protected bool $isRelation = false;

    protected ?string $size = null;

    protected bool $logo = false;

    protected null|bool|Closure $subtitle = null;

    protected ?Closure $image = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * On a relation ("author"), sortable(), searchable() and filterable() go by the user's name ("author.name"),
     * called before or after the table gets its model: the relation itself is no column to query.
     */
    public function usingModel(Model $model): static
    {
        if ($this->isRelation || RelationPath::relationPrefix($model, $this->getName()) !== $this->getName()) {
            return $this;
        }

        $previous = $this->getQueryColumn();
        $this->isRelation = true;
        $this->moveQueriesFrom($previous);

        return $this;
    }

    /**
     * xs, sm, md (the default), lg, xl, 2xl or 3xl: the avatar's and the texts'.
     */
    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSize(): ?string
    {
        return $this->size;
    }

    /**
     * Shows the image whole, on white and inset so the circle does not cut its corners (tallkit's logo mode),
     * instead of cropping it to fill the avatar: for the logos of companies or organizations.
     */
    public function logo(bool $logo = true): static
    {
        $this->logo = $logo;

        return $this;
    }

    public function isLogo(): bool
    {
        return $this->logo;
    }

    /**
     * The avatar's image: a closure getting the user and the row (fn ($client) => $client->logoUrl()). A null
     * result shows the initials. By default, the user's image attribute.
     */
    public function image(Closure $image): static
    {
        $this->image = $image;

        return $this;
    }

    /**
     * @return array<string, mixed> The tk:avatar.profile prop that sets the avatar's image, if any.
     */
    public function getImageProps(mixed $user, mixed $row): array
    {
        if (! $this->image instanceof Closure) {
            return [];
        }

        // An empty image, not null: null would fall back to the user's image attribute.
        return ['image' => ($this->image)($user, $row) ?? ''];
    }

    /**
     * The text under the name: a closure getting the user and the row, or false for the name alone. By default,
     * the user's description, else the email.
     */
    public function subtitle(bool|Closure $subtitle): static
    {
        $this->subtitle = $subtitle;

        return $this;
    }

    /**
     * @return array<string, mixed> The tk:avatar.profile props that set the text under the name, if any.
     */
    public function getSubtitleProps(mixed $user, mixed $row): array
    {
        return match (true) {
            $this->subtitle instanceof Closure => ['description' => ($this->subtitle)($user, $row)],
            $this->subtitle === false => ['description' => '', 'show-email' => false],
            default => [],
        };
    }

    public function getQueryColumn(): string
    {
        return $this->isRelation ? $this->getName().'.name' : $this->getName();
    }

    /**
     * The related user, or the row itself when the column names one of its attributes: a relation with no
     * user (a post without an author) is nobody, never the row.
     */
    public function getUser(mixed $value, mixed $row): mixed
    {
        if ($value instanceof Model || is_array($value)) {
            return $value;
        }

        $isRelation = $this->isRelation || ($row instanceof Model && RelationPath::relationPrefix($row, $this->getName()) !== null);

        return $isRelation ? null : $row;
    }

    /**
     * The related user exports as its name.
     */
    protected function plainExportValue(mixed $value): string|int|float|bool|null
    {
        return parent::plainExportValue($value instanceof Model || is_array($value) ? data_get($value, 'name') : $value);
    }
}
