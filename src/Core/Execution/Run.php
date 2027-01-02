<?php

declare(strict_types=1);

namespace KaririCode\GraphQL\Core\Execution;

use ArrayAccess;
use Closure;
use KaririCode\Exception\Failure;
use KaririCode\GraphQL\Contract\AbstractType;
use KaririCode\GraphQL\Contract\ClientSafe;
use KaririCode\GraphQL\Contract\LeafType;
use KaririCode\GraphQL\Contract\Resolver;
use KaririCode\GraphQL\Contract\Type;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Error\ErrorList;
use KaririCode\GraphQL\Core\Error\ErrorText;
use KaririCode\GraphQL\Core\Error\GraphQLError;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Location;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\Notation;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Exception\InvalidOutputValueException;
use KaririCode\GraphQL\Exception\NullForNonNullFieldException;
use stdClass;
use Throwable;

// ── Execution: Run ───────────────────────────────────────────────────
// One execution: resolve, complete, propagate nulls, collect errors.
// ─────────────────────────────────────────────────────────────────────

/**
 * Executes a validated operation once. Root fields run in document order
 * (serially for a mutation: each waits for the previous one, Deferred
 * values included); each field's arguments are coerced, once for all the
 * items of a list (ADR-011), its resolver called and its value completed
 * against its type: non-null checked,
 * lists completed item by item, leaves serialized, objects and abstract
 * types executed as sub-selections. A field that fails becomes null with
 * one error at its path, among the first hundred of the response
 * (ADR-012); a non-null field passes the null to its parent.
 * Deferred values wait in the execution's queue, which runs after the
 * synchronous pass.
 *
 * @internal
 *
 * Preconditions: built per execution, after validation and variable
 * coercion.
 *
 * Thread-safety: holds the state of one execution; never shared.
 *
 * Side effects: calls the resolvers, the type resolvers and the onError
 * callback.
 *
 * Example:
 *
 *     $result = (new Run($scope))->execute($schema->query);
 *
 * References: GraphQL October 2021 §6.2–§6.4 (executing operations,
 * selection sets and fields) and §6.4.4 (handling field errors);
 * ADR-005; ADR-006; ADR-011; ADR-012.
 */
final class Run
{
    private readonly ErrorList $errors;

    private readonly Queue $queue;

    private readonly FieldCollector $collector;

    private readonly FieldArguments $arguments;

    private readonly Schema $schema;

    public function __construct(
        private readonly Scope $scope,
    ) {
        $this->schema = $scope->schema;
        $this->errors = new ErrorList();
        $this->queue = new Queue();
        $this->collector = new FieldCollector($scope->schema, $scope->variables);
        $this->arguments = new FieldArguments($scope);
    }

    public function execute(ObjectType $root): ExecutionResult
    {
        $fields = $this->collector->collect($root, $this->scope->operation->selectionSet);
        /** @var mixed $data Psalm reports a mixed assignment without it; the completed root selection set is any value until is_array() below (E-077). */
        $data = $this->scope->operation->type->isSerial()
            ? $this->serially(type: $root, fields: $fields, done: [])
            : $this->fields(type: $root, source: $this->scope->rootValue, fields: $fields, path: []);

        if ($data instanceof Pending) {
            $this->queue->drain();
            /** @var mixed $data Psalm reports a mixed assignment without it; a settled Pending holds any completed value (E-077). */
            $data = $data->isSettled() ? $data->outcome() : Bubble::Null;
        }

        /** @var array<string, mixed>|null $response PHPStan and Psalm type is_array() as array<mixed, mixed>; the keys of a completed selection set are its response keys, strings (E-077). */
        $response = is_array($data) ? $data : null;

        return ExecutionResult::executed($response, $this->errors->all());
    }

    /**
     * @param array<string, non-empty-list<Field>> $fields
     * @param list<string|int> $path
     */
    private function fields(ObjectType $type, mixed $source, array $fields, array $path): mixed
    {
        $results = [];
        $pending = false;

        foreach ($fields as $key => $nodes) {
            /** @var mixed $value Psalm reports a mixed assignment without it; a completed field has any value (E-077). */
            $value = $this->field(parent: $type, source: $source, nodes: $nodes, path: [...$path, $key]);

            if ($value === Bubble::Null) {
                return Bubble::Null;
            }

            $results += [$key => $value];
            $pending = $pending || $value instanceof Pending;
        }

        return match (true) {
            $pending => $this->gather($results),
            // json_encode() writes [] for an empty array, where @skip and @include may leave an object without fields
            $results === [] && $path !== [] => new stdClass(),
            default => $results,
        };
    }

    /**
     * Mutation root fields, one after another: the next starts when the
     * previous one, Deferred values included, is complete.
     *
     * @param array<string, non-empty-list<Field>> $fields
     * @param array<string, mixed> $done
     */
    private function serially(ObjectType $type, array $fields, array $done): mixed
    {
        $key = array_key_first($fields);

        if ($key === null) {
            return $done;
        }

        $nodes = $fields[$key];
        unset($fields[$key]);
        $next = function (mixed $value) use ($type, $fields, $done, $key): mixed {
            if ($value === Bubble::Null) {
                return Bubble::Null;
            }

            $done += [$key => $value];

            return $this->serially(type: $type, fields: $fields, done: $done);
        };
        /** @var mixed $value Psalm reports a mixed assignment without it; a completed field has any value (E-077). */
        $value = $this->field(parent: $type, source: $this->scope->rootValue, nodes: $nodes, path: [$key]);

        return $value instanceof Pending ? $value->then($next) : $next($value);
    }

    /**
     * @param non-empty-list<Field> $nodes
     * @param list<string|int> $path
     */
    private function field(ObjectType $parent, mixed $source, array $nodes, array $path): mixed
    {
        $node = $nodes[0];

        if ($node->name === '__typename') {
            return $parent->name;
        }

        $definition = $parent->field($node->name);

        if ($definition === null) {
            return null;
        }

        $type = $this->schema->resolve($definition->type);
        $position = new Position(
            new ResolveInfo(
                fieldName: $node->name,
                fields: $nodes,
                returnType: $type,
                parentType: $parent,
                path: $path,
                schema: $this->schema,
                operation: $this->scope->operation,
                variables: $this->scope->variables,
                rootValue: $this->scope->rootValue,
            ),
            $path,
        );

        return $this->guard(type: $type, position: $position, completion: fn(): mixed => $this->complete(type: $type, position: $position, result: $this->resolve(definition: $definition, source: $source, node: $node, info: $position->info)));
    }

    private function resolve(FieldDefinition $definition, mixed $source, Field $node, ResolveInfo $info): mixed
    {
        $arguments = $this->arguments->of($definition, $node);
        $resolver = $definition->resolver;

        if ($resolver instanceof Resolver) {
            return $resolver->resolve(source: $source, arguments: $arguments, context: $this->scope->context, info: $info);
        }

        return $resolver instanceof Closure ? $resolver($source, $arguments, $this->scope->context, $info) : self::read($source, $definition->name);
    }

    /**
     * Runs the completion of one position and handles its failure: a
     * nullable position becomes null with an error, a non-null one
     * passes Bubble::Null to its parent.
     *
     * @param Closure(): mixed $completion
     */
    private function guard(Type $type, Position $position, Closure $completion): mixed
    {
        try {
            /** @var mixed $value Psalm reports a mixed assignment without it; the completion of a field returns any value (E-077). */
            $value = $completion();
        } catch (Throwable $error) {
            return $this->fail(error: $error, type: $type, position: $position);
        }

        if ($value instanceof Pending) {
            return $value->then(
                fn(mixed $settled): mixed => self::settle($type, $settled),
                fn(Throwable $error): mixed => $this->fail(error: $error, type: $type, position: $position),
            );
        }

        return self::settle($type, $value);
    }

    private function complete(Type $type, Position $position, mixed $result): mixed
    {
        if ($result instanceof Throwable) {
            throw $result;
        }

        if ($result instanceof Deferred) {
            return $this->defer($result)->then(fn(mixed $value): mixed => $this->complete(type: $type, position: $position, result: $value));
        }

        if ($type instanceof NonNullType) {
            return $this->nonNull(type: $type, position: $position, result: $result);
        }

        return match (true) {
            $result === null => null,
            $type instanceof ListType => $this->completeList(type: $type, position: $position, result: $result),
            $type instanceof LeafType => $type->serialize($result),
            $type instanceof ObjectType => $this->completeObject(type: $type, position: $position, result: $result),
            $type instanceof AbstractType => $this->completeAbstract(type: $type, position: $position, result: $result),
            default => throw InvalidOutputValueException::notCompletable(field: $position->field(), type: Notation::of($type)),
        };
    }

    private function nonNull(NonNullType $type, Position $position, mixed $result): mixed
    {
        // A Pending here completes an object or a list, which never settles to null.
        return self::present($this->complete(type: $this->schema->resolve($type->ofType), position: $position, result: $result), $position);
    }

    private function completeList(ListType $type, Position $position, mixed $result): mixed
    {
        if (!is_iterable($result)) {
            throw InvalidOutputValueException::notIterable(field: $position->field(), value: $result);
        }

        $itemType = $this->schema->resolve($type->ofType);
        $items = [];
        $pending = false;
        $index = 0;

        /** @var mixed $item Psalm reports a mixed assignment without it; the iterable a resolver returns yields any items (E-077). */
        foreach ($result as $item) {
            $at = $position->at($index++);
            /** @var mixed $value Psalm reports a mixed assignment without it; a completed list item has any value (E-077). */
            $value = $this->guard(type: $itemType, position: $at, completion: fn(): mixed => $this->complete(type: $itemType, position: $at, result: $item));

            if ($value === Bubble::Null) {
                return Bubble::Null;
            }

            array_push($items, $value);
            $pending = $pending || $value instanceof Pending;
        }

        return $pending ? $this->gather($items) : $items;
    }

    private function completeObject(ObjectType $type, Position $position, mixed $result): mixed
    {
        if ($type->isTypeOf !== null && ($type->isTypeOf)($result, $this->scope->context, $position->info) !== true) {
            throw InvalidOutputValueException::notOfObjectType(field: $position->field(), type: $type->name, value: $result);
        }

        return $this->fields(type: $type, source: $result, fields: $this->collector->subfields($type, $position->info->fields), path: $position->path);
    }

    private function completeAbstract(AbstractType $type, Position $position, mixed $result): mixed
    {
        /** @var mixed $resolved Psalm reports a mixed assignment without it; resolveType or isTypeOf may answer any value, checked below (E-077). */
        $resolved = $this->typeOf(type: $type, position: $position, result: $result);
        $object = is_string($resolved) ? $this->schema->type($resolved) : $resolved;

        if (!$object instanceof ObjectType || !$this->schema->isPossibleType($type, $object)) {
            throw InvalidOutputValueException::unresolvedAbstractType(field: $position->field(), type: Notation::of($type), value: $result);
        }

        return $this->completeObject(type: $object, position: $position, result: $result);
    }

    /** resolveType, else the possible types' isTypeOf, else a "__typename" of the value. */
    private function typeOf(AbstractType $type, Position $position, mixed $result): mixed
    {
        if ($type->resolveType !== null) {
            return ($type->resolveType)($result, $this->scope->context, $position->info);
        }

        foreach ($this->schema->possibleTypes($type) as $candidate) {
            if ($candidate->isTypeOf !== null && ($candidate->isTypeOf)($result, $this->scope->context, $position->info) === true) {
                return $candidate;
            }
        }

        return self::read($result, '__typename');
    }

    private function defer(Deferred $deferred): Pending
    {
        $pending = new Pending($this->queue);
        $this->queue->push(static function () use ($deferred, $pending): mixed {
            try {
                $pending->resolve($deferred->run());
            } catch (Throwable $error) {
                $pending->reject($error);
            }

            return null;
        });

        return $pending;
    }

    /**
     * A Pending of the map once its values are known; Bubble::Null if a
     * non-null member failed.
     *
     * @param array<array-key, mixed> $values
     */
    private function gather(array $values): Pending
    {
        return Pending::all($this->queue, $values)->then(
            static fn(mixed $settled): mixed => is_array($settled) && in_array(needle: Bubble::Null, haystack: $settled, strict: true) ? Bubble::Null : $settled,
        );
    }

    private function fail(Throwable $error, Type $type, Position $position): ?Bubble
    {
        $path = ErrorText::path($position->path);
        $this->notify($error, $path);

        if (!$this->errors->isClosed()) {
            $this->errors->add(self::report(error: $error, locations: $position->locations(), path: $path));
        }

        return $type instanceof NonNullType ? Bubble::Null : null;
    }

    /** @param list<string|int> $path */
    private function notify(Throwable $error, array $path): void
    {
        if ($this->scope->onError === null) {
            return;
        }

        try {
            ($this->scope->onError)($error, $path);
        } catch (Throwable) {
            // The callback reports; its own failure must not change the response.
        }
    }

    /**
     * @param list<Location> $locations
     * @param list<string|int> $path
     */
    private static function report(Throwable $error, array $locations, array $path): GraphQLError
    {
        if ($error instanceof ClientSafe) {
            return new GraphQLError(message: $error->clientMessage(), locations: $locations, path: $path, extensions: $error->extensions());
        }

        $failure = Failure::of($error);

        if ($failure->category->isClientFault()) {
            return new GraphQLError(message: $failure->message, locations: $locations, path: $path, extensions: self::extensionsOf($failure));
        }

        return new GraphQLError(message: 'Internal server error.', locations: $locations, path: $path, extensions: ['code' => GraphQLError::INTERNAL_SERVER_ERROR]);
    }

    /**
     * A fault the caller can act on keeps its meaning (KaririCode
     * Specification ADR-001): extensions.code is its category, reason the
     * component's code, retryAfterSeconds the delay (ADR-008).
     *
     * @return array<string, int|string>
     */
    private static function extensionsOf(Failure $failure): array
    {
        $extensions = ['code' => $failure->category->value];

        if ($failure->code !== null) {
            $extensions['reason'] = $failure->code;
        }

        if ($failure->retryAfterSeconds !== null) {
            $extensions['retryAfterSeconds'] = $failure->retryAfterSeconds;
        }

        return $extensions;
    }

    /** A nullable position turns a propagated null into null; a non-null one keeps passing it up. */
    private static function settle(Type $type, mixed $value): mixed
    {
        return $value === Bubble::Null && !$type instanceof NonNullType ? null : $value;
    }

    private static function present(mixed $value, Position $position): mixed
    {
        return $value === null ? throw NullForNonNullFieldException::nullReturned($position->field()) : $value;
    }

    /** The public property of an object, and no other, because a `get` hook may cost a query or throw; null when it has no value to read. */
    private static function property(mixed $source, string $name): mixed
    {
        if (!is_object($source) || !property_exists($source, $name)) {
            return null;
        }

        $property = new \ReflectionProperty($source, $name);
        $hasValue = $property->hasHook(\PropertyHookType::Get) || (!$property->isVirtual() && $property->isInitialized($source));

        return $hasValue && $property->isPublic() && !$property->isStatic() ? $property->getValue($source) : null;
    }

    /** The default resolver: an array key, an ArrayAccess offset or a public property of the field's name. */
    private static function read(mixed $source, string $name): mixed
    {
        return match (true) {
            is_array($source) => $source[$name] ?? null,
            $source instanceof ArrayAccess => $source->offsetExists($name) ? $source->offsetGet($name) : null,
            default => self::property($source, $name),
        };
    }
}
