<?php

declare(strict_types=1);

const PAGE_START = '<?xml version="1.0" encoding="utf-8"?><refentry xml:id="function.example" xmlns="http://docbook.org/ns/docbook" xmlns:xi="http://www.w3.org/2001/XInclude">';

function page(string $body): string
{
    return PAGE_START . $body . '</refentry>';
}

function test_synopsis_reads_return_type_and_parameters(): void
{
    $xml = page('<refsect1 role="description"><methodsynopsis>
        <type class="union"><type>string</type><type>false</type></type><methodname>example</methodname>
        <methodparam><type>int</type><parameter>count</parameter></methodparam>
        <methodparam choice="opt"><type>bool</type><parameter>flag</parameter><initializer>&false;</initializer></methodparam>
    </methodsynopsis></refsect1>');

    $entries = synopsis_entries($xml);

    assert_same(['example'], array_keys($entries));
    assert_same('false|string', $entries['example'][0]['return']);
    assert_same(['int $count', 'bool $flag = [[false]]'], $entries['example'][0]['params']);
    assert_same(['count', 'flag'], $entries['example'][0]['names']);
}

function test_synopsis_reads_constructors_and_deprecation_attributes(): void
{
    $xml = page('<constructorsynopsis role="Thing"><modifier>public</modifier><methodname>Thing::__construct</methodname>
        <methodparam><type>string</type><parameter>name</parameter></methodparam></constructorsynopsis>
        <methodsynopsis><modifier role="attribute">#[\Deprecated(since: \'8.5\')]</modifier><type>void</type><methodname>old</methodname></methodsynopsis>');

    $entries = synopsis_entries($xml);

    assert_same(['Thing::__construct', 'old'], array_keys($entries));
    assert_same("#[\\Deprecated(since: '8.5')]", $entries['old'][0]['deprecated']);
    assert_same(null, $entries['Thing::__construct'][0]['deprecated']);
}

function test_synopsis_skips_callback_signatures(): void
{
    $xml = page('<methodsynopsis><type>bool</type><methodname>array_all</methodname>
        <methodparam><type>callable</type><parameter>callback</parameter></methodparam></methodsynopsis>
        <methodsynopsis><type>bool</type><methodname><replaceable>callback</replaceable></methodname>
        <methodparam><type>mixed</type><parameter>value</parameter></methodparam></methodsynopsis>');

    assert_same(['array_all'], array_keys(synopsis_entries($xml)));
}

function test_known_entities_are_expanded_and_unknown_ones_kept_as_markers(): void
{
    $expanded = expand_entities('<a>&known;&unknown;&amp;</a>', ['known' => 'text &nested;', 'nested' => 'inner']);

    assert_same('<a>text inner[[unknown]]&amp;</a>', $expanded);
}

function test_entity_definitions_accept_both_quote_styles(): void
{
    $entities = parse_entity_definitions("<!ENTITY one 'a \"b\"'>\n<!ENTITY two \"c 'd'\">");

    assert_same(['one' => 'a "b"', 'two' => "c 'd'"], $entities);
}
