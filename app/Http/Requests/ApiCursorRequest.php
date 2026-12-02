<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A kurzoros lapozású API-listák (matchek, letiltott userek) közös
 * paraméterei: az előző lap next_cursor értéke és a lapméret.
 */
class ApiCursorRequest extends FormRequest
{
    public const int DEFAULT_LIMIT = 20;

    public const int MAX_LIMIT = 50;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cursor' => ['nullable', 'string', 'max:1024'],
            'limit' => ['nullable', 'integer', 'between:1,'.self::MAX_LIMIT],
        ];
    }

    public function limit(): int
    {
        return (int) ($this->validated('limit') ?? self::DEFAULT_LIMIT);
    }

    public function cursor(): ?string
    {
        return $this->validated('cursor');
    }
}
