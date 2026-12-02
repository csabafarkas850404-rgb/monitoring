<?php

use Illuminate\Support\Str;

if (! function_exists('generateRandomString')) {
    function generateRandomString(): string
    {
        return (string) Str::uuid();
    }
}
