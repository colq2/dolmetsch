<?php

namespace colq2\Dolmetsch\Drivers;

class JsonFileDriver implements TranslationFileDriver
{
    /**
     * @param  int  $indent  spaces per nesting level in the written file
     */
    public function __construct(private readonly int $indent = 2)
    {
        //
    }

    public function read(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    public function write(string $path, array $data): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        file_put_contents($path, $this->prettyPrint($data)."\n");
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function prettyPrint(array $data): string
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // json_encode's pretty printer always indents with 4 spaces; rescale it
        // to the domain's `indent` (default 2).
        return preg_replace_callback('/^ +/m', fn (array $matches): string => str_repeat(' ', (int) (strlen($matches[0]) / 4) * $this->indent), (string) $json);
    }
}
