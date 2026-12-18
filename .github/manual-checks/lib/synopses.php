<?php

declare(strict_types=1);

require_once __DIR__ . '/entities.php';

/**
 * Parses a DocBook page and returns its method synopses keyed by function or method name.
 *
 * Known entities are expanded.  The others, such as &null;, become [[null]] so the page parses without the manual's DTD.
 *
 * @return array<string, list<array{return: string, params: list<string>, names: list<string>, deprecated: ?string, conditional: bool}>>
 */
function synopsis_entries(string $xml, array $entities = []): array
{
    $document = load_page($xml, $entities);
    if ($document === null) {
        return [];
    }

    $entries = [];
    foreach (all_synopses($document) as $synopsis) {
        if (describes_callback($synopsis)) {
            continue;
        }

        $return = '';
        $name = '';
        $params = [];
        $names = [];
        $deprecated = null;

        foreach ($synopsis->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            switch ($child->tagName) {
                case 'type':
                    $return = type_text($child);
                    break;
                case 'methodname':
                    $name = trim($child->textContent);
                    break;
                case 'modifier':
                    if ($child->getAttribute('role') === 'attribute' && str_contains($child->textContent, 'Deprecated')) {
                        $deprecated = trim($child->textContent);
                    }
                    break;
                case 'methodparam':
                    [$text, $parameterName] = parameter_text($child);
                    $params[] = $text;
                    $names[] = $parameterName;
                    break;
            }
        }

        if ($name === '') {
            continue;
        }
        $entries[$name][] = [
            'return' => $return,
            'params' => $params,
            'names' => $names,
            'deprecated' => $deprecated,
            'conditional' => $synopsis->getAttribute('condition') !== '',
        ];
    }

    return $entries;
}

function load_page(string $xml, array $entities = []): ?DOMDocument
{
    $xml = expand_entities($xml, $entities);
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML($xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $loaded ? $document : null;
}

function type_text(DOMElement $type): string
{
    if ($type->getAttribute('class') !== 'union') {
        return trim($type->textContent);
    }

    $members = [];
    foreach ($type->childNodes as $child) {
        if ($child instanceof DOMElement && $child->tagName === 'type') {
            $members[] = trim($child->textContent);
        }
    }
    sort($members);

    return implode('|', $members);
}

/** @return array{string, string} the parameter as text and its name */
function parameter_text(DOMElement $param): array
{
    $type = '';
    $name = '';
    $initializer = '';
    foreach ($param->childNodes as $child) {
        if (!$child instanceof DOMElement) {
            continue;
        }
        if ($child->tagName === 'type') {
            $type = type_text($child);
        } elseif ($child->tagName === 'parameter') {
            $name = trim($child->textContent);
        } elseif ($child->tagName === 'initializer') {
            $initializer = trim($child->textContent);
        }
    }

    $text = ($param->getAttribute('rep') === 'repeat' ? '...' : '') . "$type \$$name";
    if ($initializer !== '') {
        $text .= " = $initializer";
    }

    return [$text, $name];
}

/** A synopsis whose name is a <replaceable> documents the signature of a callback argument. */
function describes_callback(DOMElement $synopsis): bool
{
    foreach ($synopsis->getElementsByTagName('methodname') as $name) {
        if ($name->getElementsByTagName('replaceable')->length > 0) {
            return true;
        }
    }

    return false;
}

/** @return list<DOMElement> */
function all_synopses(DOMDocument $document): array
{
    $synopses = [];
    $query = "//*[local-name()='methodsynopsis' or local-name()='constructorsynopsis' or local-name()='destructorsynopsis']";
    foreach ((new DOMXPath($document))->query($query) as $synopsis) {
        $synopses[] = $synopsis;
    }

    return $synopses;
}
