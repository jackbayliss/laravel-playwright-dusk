<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Playwright\Support;

class JavaScriptSerializer
{
    /** @param mixed $arg */
    public static function serializeArgument(mixed $arg): array
    {
        if ($arg === null) {
            return ['value' => ['v' => 'undefined']];
        }

        return ['value' => self::serializeValue($arg)];
    }

    public static function parseValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (isset($value['v'])) {
            return match ($value['v']) {
                'undefined', 'null' => null,
                'Infinity' => INF,
                '-Infinity' => -INF,
                'NaN' => NAN,
                '-0' => -0.0,
                default => null,
            };
        }

        if (isset($value['n'])) {
            return $value['n'];
        }

        if (isset($value['s'])) {
            return $value['s'];
        }

        if (isset($value['b'])) {
            return $value['b'];
        }

        if (isset($value['a'])) {
            return array_map([self::class, 'parseValue'], $value['a']);
        }

        if (isset($value['o'])) {
            $result = [];
            foreach ($value['o'] as $entry) {
                $result[$entry['k']] = self::parseValue($entry['v']);
            }
            return $result;
        }

        return $value;
    }

    private static function serializeValue(mixed $value): array
    {
        if ($value === null) {
            return ['v' => 'null'];
        }

        if (is_bool($value)) {
            return ['b' => $value];
        }

        if (is_int($value) || is_float($value)) {
            return ['n' => $value];
        }

        if (is_string($value)) {
            return ['s' => $value];
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return ['a' => array_map([self::class, 'serializeValue'], $value)];
            }

            $entries = [];
            foreach ($value as $k => $v) {
                $entries[] = ['k' => (string) $k, 'v' => self::serializeValue($v)];
            }
            return ['o' => $entries];
        }

        return ['v' => 'null'];
    }
}
