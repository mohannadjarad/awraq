<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TranslationParityTest extends TestCase
{
    public function test_app_translations_have_matching_keys_and_placeholders_in_both_languages(): void
    {
        $en = $this->flatten(require dirname(__DIR__, 2).'/lang/en/app.php');
        $ar = $this->flatten(require dirname(__DIR__, 2).'/lang/ar/app.php');

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($ar))), 'Keys missing from lang/ar/app.php');
        $this->assertSame([], array_values(array_diff(array_keys($ar), array_keys($en))), 'Keys missing from lang/en/app.php');
        $this->assertNotEmpty($en);

        foreach ($en as $key => $english) {
            $arabic = $ar[$key];

            $this->assertIsString($english, "lang/en/app.php [{$key}] must be a string");
            $this->assertIsString($arabic, "lang/ar/app.php [{$key}] must be a string");
            $this->assertNotSame('', trim($english), "Empty English translation for [{$key}]");
            $this->assertNotSame('', trim($arabic), "Empty Arabic translation for [{$key}]");

            $this->assertSame(
                $this->placeholders($english),
                $this->placeholders($arabic),
                "Placeholder mismatch for [{$key}]",
            );
        }
    }

    public function test_framework_translation_files_have_matching_keys_in_both_languages(): void
    {
        foreach (['auth', 'passwords', 'pagination', 'validation'] as $file) {
            $en = $this->flatten(require dirname(__DIR__, 2)."/lang/en/{$file}.php");
            $ar = $this->flatten(require dirname(__DIR__, 2)."/lang/ar/{$file}.php");

            $this->assertSame(
                [],
                array_values(array_diff(array_keys($en), array_keys($ar))),
                "Keys missing from lang/ar/{$file}.php",
            );
            $this->assertSame(
                [],
                array_values(array_diff(array_keys($ar), array_keys($en))),
                "Keys missing from lang/en/{$file}.php",
            );

            foreach ($en as $key => $english) {
                if (! is_string($english) || ! is_string($ar[$key])) {
                    continue;
                }

                $this->assertNotSame('', trim($english), "Empty English translation for [{$file}.{$key}]");
                $this->assertNotSame('', trim($ar[$key]), "Empty Arabic translation for [{$file}.{$key}]");
                $this->assertSame(
                    $this->placeholders($english),
                    $this->placeholders($ar[$key]),
                    "Placeholder mismatch for [{$file}.{$key}]",
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return array<string, mixed>
     */
    private function flatten(array $lines, string $prefix = ''): array
    {
        $flat = [];

        foreach ($lines as $key => $value) {
            $full = $prefix.$key;

            if (is_array($value)) {
                $flat += $this->flatten($value, $full.'.');
            } else {
                $flat[$full] = $value;
            }
        }

        return $flat;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $line): array
    {
        preg_match_all('/:([a-z_]+)/', $line, $matches);

        $placeholders = array_values(array_unique($matches[1]));
        sort($placeholders);

        return $placeholders;
    }
}
