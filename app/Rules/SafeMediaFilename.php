<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class SafeMediaFilename implements ValidationRule
{
    public function __construct(private readonly array $extensions) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('Please choose a supported media file.');

            return;
        }
        $name = strtolower($value->getClientOriginalName());
        // Client suffix is only an input restriction, never the stored suffix.
        if (! in_array(strtolower($value->getClientOriginalExtension()), $this->extensions, true)
            || preg_match('/(?:^|\.)(?:php[0-9]*|phtml|phar|cgi|fcgi|pl|py|rb|sh|bash|shtml|shtm|asp|aspx|jsp|jspx|exe|dll|com|bat|cmd)(?:\.|$)/i', $name)
            || str_contains($name, "\0")) {
            $fail('Please choose a supported media file with a safe filename.');
        }
    }
}
