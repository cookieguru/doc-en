<?php

declare(strict_types=1);

function parameters_page(string $synopsis, string $entries, string $extra = ''): string
{
    return page('<refsect1 role="description">' . $synopsis . '</refsect1>'
        . '<refsect1 role="parameters"><variablelist>' . $entries . $extra . '</variablelist></refsect1>');
}

function entry(string $name): string
{
    return '<varlistentry><term><parameter>' . $name . '</parameter></term><listitem><simpara>Text.</simpara></listitem></varlistentry>';
}

function method(string $name, string ...$parameters): string
{
    $params = '';
    foreach ($parameters as $parameter) {
        $params .= '<methodparam><type>int</type><parameter>' . $parameter . '</parameter></methodparam>';
    }

    return '<methodsynopsis><type>void</type><methodname>' . $name . '</methodname>' . $params . '</methodsynopsis>';
}

function test_matching_parameters_report_nothing(): void
{
    assert_same(null, parameter_mismatches(parameters_page(method('f', 'a', 'b'), entry('a') . entry('b'))));
}

function test_parameters_in_only_one_place_are_reported(): void
{
    $found = parameter_mismatches(parameters_page(method('f', 'list'), entry('strings')));

    assert_same(['missing' => ['list'], 'extra' => ['strings']], $found);
}

function test_values_of_a_parameter_are_not_parameters(): void
{
    $nested = '<varlistentry><term><parameter>mode</parameter></term><listitem><variablelist>'
        . '<varlistentry><term><constant>A</constant></term><listitem><simpara>Value.</simpara></listitem></varlistentry>'
        . '<varlistentry><term><parameter>inner</parameter></term><listitem><simpara>Value.</simpara></listitem></varlistentry>'
        . '</variablelist></listitem></varlistentry>';

    assert_same(null, parameter_mismatches(parameters_page(method('f', 'mode'), $nested)));
}

function test_pages_without_parameter_entries_are_skipped(): void
{
    assert_same(null, parameter_mismatches(parameters_page(method('f', 'a'), '')));
}

function test_included_parameters_count_as_documented(): void
{
    $include = '<xi:include xpointer="xmlns(db=http://docbook.org/ns/docbook) xpointer(id(\'function.other\')/db:refsect1[@role=\'parameters\']//db:varlistentry[db:term[db:parameter[text()=\'b\']]]/.)"/>';

    assert_same(null, parameter_mismatches(parameters_page(method('f', 'a', 'b'), entry('a'), $include)));
}

function test_positional_includes_hide_missing_parameters(): void
{
    $include = '<xi:include xpointer="xmlns(db=http://docbook.org/ns/docbook) xpointer(id(\'other\')/db:refsect1[@role=\'parameters\']/descendant::db:varlistentry[2])"/>';

    assert_same(null, parameter_mismatches(parameters_page(method('f', 'a', 'b'), entry('a'), $include)));
}

function test_the_object_of_a_procedural_synopsis_may_go_undocumented(): void
{
    $synopsis = method('Thing::run', 'x') . method('thing_run', 'object', 'x');

    assert_same(null, parameter_mismatches(parameters_page($synopsis, entry('x'))));
    assert_same(null, parameter_mismatches(parameters_page($synopsis, entry('object') . entry('x'))));
}
