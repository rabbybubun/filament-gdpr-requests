<?php

namespace Rabbybubun\FilamentGdprRequests\Support;

use InvalidArgumentException;

/**
 * Resolves config callbacks: Closure/callable, invokable class-string,
 * or "Class@method" string. Pure PHP so it is unit-testable.
 */
final class CallbackResolver
{
    public static function resolve(mixed $callback): callable
    {
        if (is_callable($callback)) {
            return $callback;
        }

        if (is_string($callback) && str_contains($callback, '@')) {
            [$class, $method] = explode('@', $callback, 2);

            if (class_exists($class)) {
                $instance = new $class;

                if (is_callable([$instance, $method])) {
                    return [$instance, $method];
                }
            }
        }

        if (is_string($callback) && class_exists($callback)) {
            $instance = new $callback;

            if (is_callable($instance)) {
                return $instance;
            }
        }

        throw new InvalidArgumentException(
            'GDPR callback must be a Closure, an invokable class name, or a "Class@method" string.'
        );
    }
}
