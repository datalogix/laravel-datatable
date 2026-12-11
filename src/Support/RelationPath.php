<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * A dotted column name that goes through relations: "author.name" is the name column of the author
 * relation, "author.company.name" goes one relation further, and "tags.*.name" reads the name of every
 * tag. A name whose first segment isn't a relation ("posts.title", a JSON "meta.color") is not one.
 */
final class RelationPath
{
    /**
     * The relation names and the rest of each model class and path: the same few column names are resolved on
     * every request. Only names: a relation object is made again each time, since its constraints may depend
     * on the request (the user, the tenant...), which a long-lived worker (Octane) would otherwise keep.
     *
     * @var array<string, array{0: array<int, string>, 1: array<int, string>}>
     */
    private static array $walked = [];

    /**
     * @param  array<int, Relation>  $relations
     */
    private function __construct(
        public readonly string $relation,
        public readonly string $column,
        public readonly array $relations,
    ) {}

    /**
     * The relation part of $path and the column read at its end, or null when $path doesn't go through a
     * relation or ends on one (a RelationColumn's "tags" has no column of its own: see relationPrefix()).
     */
    public static function resolve(Model $model, string $path): ?self
    {
        [$names, $rest] = self::walk($model, $path);

        if ($names === [] || $rest === []) {
            return null;
        }

        $relations = [];

        foreach ($names as $name) {
            $relations[] = $relation = self::unconstrained($model, $name);
            $model = $relation->getRelated();
        }

        return new self(implode('.', $names), implode('.', $rest), $relations);
    }

    /**
     * The relations $path goes through, to be eager loaded ("author" for "author.name", "tags" for "tags").
     */
    public static function relationPrefix(Model $model, string $path): ?string
    {
        [$names] = self::walk($model, $path);

        return $names === [] ? null : implode('.', $names);
    }

    /**
     * Whether every relation on the way holds a single record, so the column has one value per row.
     */
    public function isSingle(): bool
    {
        foreach ($this->relations as $relation) {
            // MorphTo is a BelongsTo, but to a model it only knows per row.
            $single = ! $relation instanceof MorphTo && (
                $relation instanceof BelongsTo || $relation instanceof HasOne || $relation instanceof MorphOne || $relation instanceof HasOneThrough
            );

            if (! $single) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private static function walk(Model $model, string $path): array
    {
        return self::$walked[$model::class."\0".$path] ??= self::walkUncached($model, $path);
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private static function walkUncached(Model $model, string $path): array
    {
        $segments = array_values(array_filter(explode('.', $path), static fn (string $segment): bool => $segment !== '*'));
        $names = [];

        while ($segments !== [] && ($relation = self::relation($model, $segments[0])) instanceof Relation) {
            $names[] = array_shift($segments);
            $model = $relation->getRelated();
        }

        return [$names, $segments];
    }

    /**
     * The relation as whereHas() gets it: without the constraints tied to one parent record (a fresh model
     * has no key, so "where author.id = null"), keeping its own (->where(...), ofMany...).
     */
    private static function unconstrained(Model $model, string $name): mixed
    {
        return Relation::noConstraints(static fn () => $model->{$name}());
    }

    private static function relation(Model $model, string $name): ?Relation
    {
        // isRelation() is true for any method: never call one Model itself has (save, delete, push...),
        // nor one that needs arguments.
        if (method_exists(Model::class, $name) || ! $model->isRelation($name)) {
            return null;
        }

        if (method_exists($model, $name)) {
            $method = new ReflectionMethod($model, $name);
            $type = $method->getReturnType();

            // Calling it is the only way to know, so a method that says it returns something else (a total(),
            // a publish()...) is never called: it may query or change data. One with no return type still is.
            if ($method->getNumberOfRequiredParameters() > 0
                || ($type instanceof ReflectionNamedType && ($type->isBuiltin() || ! is_a($type->getName(), Relation::class, true)))
                || ($type instanceof \ReflectionType && ! $type instanceof ReflectionNamedType)) {
                return null;
            }

            // Nor SoftDeletes' restore() or forceDelete(), which have no return type and write.
            if (! $type instanceof ReflectionNamedType && method_exists(SoftDeletes::class, $name)) {
                return null;
            }
        }

        $relation = self::unconstrained($model, $name);

        return $relation instanceof Relation ? $relation : null;
    }
}
