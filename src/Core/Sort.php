<?php
namespace Simit\Core;

final class Sort
{
    /** @param array<string, array{0:string,1:string}> $choices */
    public static function resolve(array $choices, string $default, string $defaultDirection = 'DESC'): array
    {
        $requested = (string)($_GET['sort'] ?? $default);
        $key = array_key_exists($requested, $choices) ? $requested : $default;
        $direction = Sql::direction((string)($_GET['direction'] ?? $defaultDirection), $defaultDirection);
        return ['key' => $key, 'direction' => $direction, 'order' => $choices[$key][1] . ' ' . $direction, 'choices' => $choices];
    }
}
