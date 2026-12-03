<?php

declare(strict_types=1);

namespace Current\Tests\Fixtures\Contracts;

use PHPUnit\Framework\Assert;
use stdClass;

/** Frozen consumer contracts: JSON objects stay objects and tolerate unknown fields. */
final class WireContract
{
    /** @var array<string, array<string, string>|list<string>> */
    private array $definitions;

    public function __construct()
    {
        $this->definitions = json_decode((string) file_get_contents(__DIR__.'/wire.json'), true, flags: JSON_THROW_ON_ERROR)['definitions'];
    }

    public function assertMatches(string $type, mixed $value, string $path = '$'): void
    {
        if (str_starts_with($type, '?')) {
            if ($value === null) {
                return;
            }
            $type = substr($type, 1);
        }
        if (str_starts_with($type, 'record:')) {
            Assert::assertInstanceOf(stdClass::class, $value, "{$path} must be a JSON object record");
            foreach ($value as $key => $item) {
                $this->assertMatches(substr($type, 7), $item, "{$path}.{$key}");
            }

            return;
        }
        if (str_ends_with($type, '[]')) {
            Assert::assertIsArray($value, "{$path} must be a JSON array");
            Assert::assertTrue(array_is_list($value), "{$path} must be a list");
            foreach ($value as $index => $item) {
                $this->assertMatches(substr($type, 0, -2), $item, "{$path}[{$index}]");
            }

            return;
        }
        if (in_array($type, ['string', 'boolean', 'integer'], true)) {
            $valid = match ($type) {
                'string' => is_string($value),
                'boolean' => is_bool($value),
                'integer' => is_int($value),
            };
            Assert::assertTrue($valid, "{$path} must be {$type}");

            return;
        }
        Assert::assertArrayHasKey($type, $this->definitions, "Unknown frozen contract {$type}");
        $definition = $this->definitions[$type];
        if (array_is_list($definition)) {
            Assert::assertContains($value, $definition, "{$path} has an unsupported {$type} value");

            return;
        }
        $this->assertFields($definition, $value, $path);
    }

    /** @param list<string> $features */
    public function assertCurrent(mixed $value, array $features = []): void
    {
        $fields = $this->definitions['Current'];
        if (in_array('pagePresentation', $features, true)) {
            $fields += ['title' => '?string', 'description' => '?string'];
        }
        if (in_array('actions', $features, true)) {
            $fields['actions'] = 'Action[]';
        }
        if (in_array('subjectPresentation', $features, true)) {
            $fields['subject'] = '?PresentedSubject';
        }
        $this->assertFields($fields, $value, '$');
        // Known unselected opt-ins are absent, not unknown extension fields.
        foreach (['pagePresentation' => ['title', 'description'], 'actions' => ['actions']] as $feature => $names) {
            if (! in_array($feature, $features, true)) {
                foreach ($names as $name) {
                    Assert::assertFalse(property_exists($value, $name), "Unselected field $.{$name} must be absent");
                }
            }
        }
        if (! in_array('subjectPresentation', $features, true) && $value->subject !== null) {
            foreach (['title', 'description'] as $name) {
                Assert::assertFalse(property_exists($value->subject, $name), "Unselected field $.subject.{$name} must be absent");
            }
        }
    }

    /** @param array<string, string> $fields */
    private function assertFields(array $fields, mixed $value, string $path): void
    {
        Assert::assertInstanceOf(stdClass::class, $value, "{$path} must be a JSON object");
        foreach ($fields as $name => $type) {
            Assert::assertTrue(property_exists($value, $name), "Missing required field {$path}.{$name}");
            $this->assertMatches($type, $value->{$name}, "{$path}.{$name}");
        }
    }
}
