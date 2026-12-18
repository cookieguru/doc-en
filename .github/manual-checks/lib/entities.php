<?php

declare(strict_types=1);

/**
 * Reads the entities that the manual defines in this repository.
 *
 * @return array<string, string> entity name => replacement text
 */
function manual_entities(string $root): array
{
    $files = array_merge(
        glob("$root/language-snippets.ent") ?: [],
        glob("$root/entities/*.ent") ?: [],
        glob("$root/reference/*/entities.ent") ?: [],
    );

    $entities = [];
    foreach ($files as $file) {
        $entities += parse_entity_definitions((string) file_get_contents($file));
    }

    return $entities;
}

/** @return array<string, string> */
function parse_entity_definitions(string $text): array
{
    preg_match_all('~<!ENTITY\s+(\S+)\s+(?:\'([^\']*)\'|"([^"]*)")\s*>~s', $text, $matches, PREG_SET_ORDER);

    $entities = [];
    foreach ($matches as $match) {
        $entities[$match[1]] = ($match[3] ?? '') !== '' ? $match[3] : $match[2];
    }

    return $entities;
}

/** Replaces known entities with their text and leaves the others as [[name]] markers. */
function expand_entities(string $xml, array $entities): string
{
    $keep = ['amp', 'lt', 'gt', 'quot', 'apos'];
    for ($pass = 0; $pass < 3; $pass++) {
        $xml = preg_replace_callback(
            '~&([a-zA-Z0-9._-]+);~',
            static fn(array $m): string => in_array($m[1], $keep, true) || !isset($entities[$m[1]]) ? $m[0] : $entities[$m[1]],
            $xml,
        );
    }

    return preg_replace_callback(
        '~&([a-zA-Z0-9._-]+);~',
        static fn(array $m): string => in_array($m[1], $keep, true) ? $m[0] : '[[' . $m[1] . ']]',
        $xml,
    );
}
