<?php

namespace Tests\Feature\Support\ErrorReporting;

use App\Support\ErrorReporting\ContextSanitizer;
use RuntimeException;
use Stringable;
use Tests\TestCase;

class ContextSanitizerTest extends TestCase
{
    public function test_a_throwable_becomes_a_json_safe_array(): void
    {
        $exception = new RuntimeException('boom');

        $sanitized = ContextSanitizer::sanitize(['exception' => $exception, 'user' => 5]);

        $this->assertSame([
            'class' => RuntimeException::class,
            'message' => 'boom',
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ], $sanitized['exception']);
        $this->assertSame(5, $sanitized['user']);
        $this->assertNotFalse(json_encode($sanitized));
    }

    public function test_nested_arrays_are_sanitized_recursively(): void
    {
        $sanitized = ContextSanitizer::sanitize(['a' => ['b' => new RuntimeException('deep')]]);

        $this->assertSame('deep', $sanitized['a']['b']['message']);
    }

    public function test_objects_become_strings_or_their_class_name(): void
    {
        $stringable = new class implements Stringable
        {
            public function __toString(): string
            {
                return 'as-string';
            }
        };
        $plain = new \stdClass;

        $sanitized = ContextSanitizer::sanitize(['s' => $stringable, 'p' => $plain]);

        $this->assertSame('as-string', $sanitized['s']);
        $this->assertSame(\stdClass::class, $sanitized['p']);
    }
}
