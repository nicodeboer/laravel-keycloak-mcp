<?php

declare(strict_types=1);

namespace NicoDeBoer\KeycloakMcp\Support;

use Illuminate\Contracts\Container\Container;
use Laravel\Mcp\Server\Primitive;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Tool;
use ReflectionClass;
use Throwable;

/**
 * Finds the class behind a tool or prompt name of a server, so requirements
 * can be checked before laravel/mcp dispatches the call.
 *
 * Reads the server's $tools / $prompts declarations. Primitives added at
 * runtime in Server::boot() are not seen here; protect those with the
 * AuthorizesWithKeycloak trait.
 */
final class PrimitiveRegistry
{
    /** @var array<string, array<string, class-string>> */
    private array $names = [];

    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param  class-string  $serverClass
     * @return class-string|null
     */
    public function tool(string $serverClass, string $name): ?string
    {
        return $this->map($serverClass, 'tools', Tool::class)[$name] ?? null;
    }

    /**
     * @param  class-string  $serverClass
     * @return class-string|null
     */
    public function prompt(string $serverClass, string $name): ?string
    {
        return $this->map($serverClass, 'prompts', Prompt::class)[$name] ?? null;
    }

    /**
     * Scopes declared anywhere on the server's tools and prompts.
     *
     * @param  class-string  $serverClass
     * @return list<string>
     */
    public function declaredScopes(string $serverClass): array
    {
        $scopes = [];

        foreach ([...$this->map($serverClass, 'tools', Tool::class), ...$this->map($serverClass, 'prompts', Prompt::class)] as $class) {
            array_push($scopes, ...Requirements::for($class)->scopes);
        }

        return array_values(array_unique($scopes));
    }

    /**
     * @param  class-string  $serverClass
     * @param  class-string<Primitive>  $base
     * @return array<string, class-string>
     */
    private function map(string $serverClass, string $property, string $base): array
    {
        $key = $serverClass.'::'.$property;

        if (isset($this->names[$key])) {
            return $this->names[$key];
        }

        $declared = (new ReflectionClass($serverClass))->getDefaultProperties()[$property] ?? [];
        $map = [];

        array_walk_recursive($declared, function (mixed $entry) use (&$map, $base): void {
            $primitive = match (true) {
                $entry instanceof Primitive => $entry,
                is_string($entry) && is_subclass_of($entry, $base) => $this->make($entry),
                default => null,
            };

            if ($primitive instanceof $base) {
                $map[$primitive->name()] = $primitive::class;
            }
        });

        // Keys can also be classes (e.g. ToolSearch::class => [...]): handled by walking values only.
        return $this->names[$key] = $map;
    }

    private function make(string $class): ?Primitive
    {
        try {
            return $this->container->make($class);
        } catch (Throwable) {
            return null;
        }
    }
}
