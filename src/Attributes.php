<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\WordPress;

/**
 * Normalises block and shortcode attributes.
 */
final class Attributes
{
    /**
     * @return array{id: int, title: string, download: bool, class: string, hash_key: string}
     */
    public static function normalize(mixed $attributes): array
    {
        $attributes = is_array($attributes) ? $attributes : [];

        return [
            'id' => max(0, (int) ($attributes['id'] ?? $attributes['pdf'] ?? 0)),
            'title' => trim((string) ($attributes['title'] ?? '')),
            'download' => self::bool($attributes['download'] ?? true),
            'class' => self::classes((string) ($attributes['class'] ?? $attributes['className'] ?? '')),
            'hash_key' => (string) preg_replace('/[^a-z0-9_-]/i', '', (string) ($attributes['hash_key'] ?? '')),
        ];
    }

    private static function bool(mixed $value): bool
    {
        if (is_string($value)) {
            return ! in_array(strtolower(trim($value)), ['0', 'false', 'no', 'off', 'nein', ''], true);
        }

        return (bool) $value;
    }

    private static function classes(string $value): string
    {
        $classes = preg_split('/\s+/', $value) ?: [];
        $classes = array_filter($classes, static fn (string $class): bool => preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/', $class) === 1);

        return implode(' ', $classes);
    }
}
