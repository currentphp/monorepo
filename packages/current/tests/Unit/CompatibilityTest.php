<?php

declare(strict_types=1);

use Current\Actions\Action;
use Current\Tests\Fixtures\Contracts\PhpApi;
use Current\Tests\Fixtures\Contracts\WireContract;
use PHPUnit\Framework\AssertionFailedError;

/** @return array<string, array<string, mixed>> */
function approvedPhpApi(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/Contracts/php-api.json'), true, flags: JSON_THROW_ON_ERROR)['symbols'];
}

test('the approved PHP signatures defaults modifiers and enum cases are preserved', function () {
    PhpApi::assertPreserved(approvedPhpApi(), PhpApi::capture());
});

test('fluent self returns normalize across PHP versions without erasing late-static returns', function () {
    $actual = PhpApi::capture();
    expect($actual['Current\\Actions\\Action::can()']['return'])->toBe(Action::class)
        ->and($actual['Current\\Testing\\InteractsWithCurrent::assertTitle()']['return'])->toBe('static');
});

test('the PHP guard rejects intentional incompatible contract fixtures', function (Closure $change, string $symbol) {
    $baseline = approvedPhpApi();
    $changed = $baseline;
    $change($changed);
    expect(fn () => PhpApi::assertPreserved($baseline, $changed))->toThrow(AssertionFailedError::class, $symbol);
})->with([
    'removal' => [function (array &$api): void {
        unset($api['Current\\Experience::pageId()']);
    }, 'Current\\Experience::pageId()'],
    'parameter name' => [function (array &$api): void {
        $api['Current\\Experience::forPage()']['parameters'][0]['name'] = 'renamed';
    }, 'Current\\Experience::forPage()'],
    'default' => [function (array &$api): void {
        $api['Current\\Actions\\Action::destructive()']['parameters'][0]['default'] = false;
    }, 'Current\\Actions\\Action::destructive()'],
    'return type' => [function (array &$api): void {
        $api['Current\\Experience::pageId()']['return'] = 'string';
    }, 'Current\\Experience::pageId()'],
    'readonly' => [function (array &$api): void {
        $api['Current\\Subjects\\SubjectItem::$id']['readonly'] = false;
    }, 'Current\\Subjects\\SubjectItem::$id'],
    'enum extension' => [function (array &$api): void {
        $api['Current\\Navigation\\MenuItemKind']['cases']['Link'] = 'link';
    }, 'Current\\Navigation\\MenuItemKind'],
    'reference' => [function (array &$api): void {
        $api['Current\\Experience::forPage()']['parameters'][0]['reference'] = true;
    }, 'Current\\Experience::forPage()'],
    'static' => [function (array &$api): void {
        $api['Current\\Pages\\Page::make()']['static'] = false;
    }, 'Current\\Pages\\Page::make()'],
]);

test('the PHP guard accepts separately reviewed additions without rewriting existing signatures', function () {
    $baseline = approvedPhpApi();
    PhpApi::assertPreserved($baseline, [...$baseline, 'Current\\Experience::futureReader()' => ['return' => '?string']]);
});

function consumerWire(): stdClass
{
    return json_decode('{"pageId":"a","subject":null,"breadcrumbs":[{"pageId":"a","label":"A","url":null,"current":true,"icon":null}],"menus":{"0":[],"1":[]}}', flags: JSON_THROW_ON_ERROR);
}

test('consumer compatibility preserves empty object and numeric record identities', function () {
    $contract = new WireContract;
    $value = consumerWire();
    $contract->assertCurrent($value);
    $value->menus = new stdClass;
    $contract->assertCurrent($value);
    $value->future = (object) ['anything' => [1, null]];
    $value->breadcrumbs[0]->future = 'nested extension';
    $contract->assertCurrent($value);
});

test('consumer compatibility rejects intentional incompatible JSON fixtures', function (Closure $change, string $path) {
    $value = consumerWire();
    $change($value);
    expect(fn () => (new WireContract)->assertCurrent($value))->toThrow(AssertionFailedError::class, $path);
})->with([
    'missing known field' => [function (stdClass $v): void {
        unset($v->pageId);
    }, '$.pageId'],
    'wrong scalar' => [function (stdClass $v): void {
        $v->breadcrumbs[0]->current = 1;
    }, '$.breadcrumbs[0].current'],
    'empty array is not a menu record' => [function (stdClass $v): void {
        $v->menus = [];
    }, '$.menus'],
    'empty object is not breadcrumbs' => [function (stdClass $v): void {
        $v->breadcrumbs = new stdClass;
    }, '$.breadcrumbs'],
    'record values must remain lists' => [function (stdClass $v): void {
        $v->menus->{'0'} = new stdClass;
    }, '$.menus.0'],
    'known unselected opt-in' => [function (stdClass $v): void {
        $v->actions = [];
    }, '$.actions'],
]);

test('unknown enum and method values are incompatible for exhaustive consumers', function (string $type, string $value) {
    expect(fn () => (new WireContract)->assertMatches($type, $value))->toThrow(AssertionFailedError::class, 'unsupported');
})->with([['MenuItemKind', 'link'], ['HttpMethod', 'OPTIONS']]);
