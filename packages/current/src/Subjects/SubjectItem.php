<?php

declare(strict_types=1);

namespace Current\Subjects;

/**
 * A resolved subject, the same in every reader.
 *
 * Identity is the kind plus the object's route key. `key()` joins escaped
 * components; use `kind` and `id` separately for exact comparisons. The URL is
 * the kind's canonical page, or null for a kind without one. Serializes to
 * `{ kind, id, label, url }`.
 */
final readonly class SubjectItem
{
    /** @internal Created by Subjects. */
    public function __construct(
        public string $kind,
        public string $id,
        public string $label,
        public ?string $url,
    ) {}

    /** The opaque subject identity, for example `project:42`. */
    public function key(): string
    {
        return $this->escape($this->kind).':'.$this->escape($this->id);
    }

    private function escape(string $component): string
    {
        return str_replace(['%', ':'], ['%25', '%3A'], $component);
    }
}
