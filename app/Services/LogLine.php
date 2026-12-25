<?php

namespace App\Services;

use Stringable;

/**
 * A line of an activity log: a sentence and what goes into it. As a string it is English, and so it
 * is saved; its parts are saved too, so everybody reads it in their own language.
 *
 * A value is a name, a price or a number as it is, another line, or a list of lines.
 */
final class LogLine implements Stringable
{
    private const BY_AN_ADMINISTRATOR = ':line (by an administrator).';

    /** @param  array<string, string|int|float|self|list<self>>  $values */
    private function __construct(private readonly string $sentence, private readonly array $values) {}

    /** @param  array<string, string|int|float|self|list<self>>  $values */
    public static function of(string $sentence, array $values = []): self
    {
        return new self($sentence, $values);
    }

    public function byAnAdministrator(): self
    {
        return new self(self::BY_AN_ADMINISTRATOR, ['line' => $this]);
    }

    public function __toString(): string
    {
        return $this->in('en');
    }

    public function in(string $language): string
    {
        $values = array_map(fn (mixed $value) => match (true) {
            $value instanceof self => $value->in($language),
            is_array($value) => implode($language === 'ja' ? '、' : ', ', array_map(fn (self $line) => $line->in($language), $value)),
            default => (string) $value,
        }, $this->values);

        if ($this->sentence === self::BY_AN_ADMINISTRATOR) {
            // One full stop, at the end.
            $values['line'] = preg_replace('/[.。।]\z/u', '', $values['line']);
        }

        return (string) app('translator')->get($this->sentence, $values, $language);
    }

    /** @return array{0: string, 1?: array<string, mixed>} */
    public function toParts(): array
    {
        if ($this->values === []) {
            return [$this->sentence];
        }

        return [$this->sentence, array_map(fn (mixed $value) => match (true) {
            $value instanceof self => ['line' => $value->toParts()],
            is_array($value) => ['lines' => array_map(fn (self $line) => $line->toParts(), $value)],
            default => (string) $value,
        }, $this->values)];
    }

    /** @param  array{0: string, 1?: array<string, mixed>}  $parts */
    public static function fromParts(array $parts): self
    {
        return new self($parts[0], array_map(fn (mixed $value) => match (true) {
            is_array($value) && isset($value['line']) => self::fromParts($value['line']),
            is_array($value) => array_map(self::fromParts(...), $value['lines'] ?? []),
            default => (string) $value,
        }, $parts[1] ?? []));
    }
}
