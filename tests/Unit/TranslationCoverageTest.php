<?php

namespace Tests\Unit;

use App\Support\Analytics\MetricCatalog;
use App\Support\Notification\NotificationEvents;
use PHPUnit\Framework\TestCase;

/**
 * Every literal string passed to __() in views, app code and navigation config must have a
 * Swahili translation in lang/sw.json, and every lang/en/*.php file must exist in lang/sw.
 */
class TranslationCoverageTest extends TestCase
{
    public function test_every_ui_string_has_a_swahili_translation(): void
    {
        $root = dirname(__DIR__, 2);
        $sw = json_decode((string) file_get_contents($root.'/lang/sw.json'), true, flags: JSON_THROW_ON_ERROR);
        $missing = [];

        $files = array_merge(
            $this->phpFiles($root.'/resources/views'),
            $this->phpFiles($root.'/app'),
        );

        foreach ($files as $file) {
            preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file), $m);
            foreach ($m[1] as $key) {
                $key = str_replace("\\'", "'", $key);
                if (preg_match('/^[a-z_]+\.[a-z_.]+$/', $key) === 1) {
                    continue; // group keys such as auth.failed live in lang/*/auth.php
                }
                if (! array_key_exists($key, $sw)) {
                    $missing[] = $key.'  ('.basename($file).')';
                }
            }
        }

        preg_match_all("/'label' => '([^']+)'/", (string) file_get_contents($root.'/config/navigation.php'), $nav);
        foreach ($nav[1] as $key) {
            if (! array_key_exists($key, $sw)) {
                $missing[] = $key.'  (navigation)';
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Missing Swahili translations');
    }

    /**
     * Phase 11 (ADR-0021): metric labels and definitions, and the built-in e-mail texts, are
     * translated at run time from catalogue arrays rather than __() literals.
     */
    public function test_metric_and_notification_catalogues_have_swahili_translations(): void
    {
        $sw = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/sw.json'), true, flags: JSON_THROW_ON_ERROR);
        $missing = [];
        foreach (MetricCatalog::all() as $code => $metric) {
            foreach (['label', 'definition'] as $field) {
                if (isset($metric[$field]) && ! array_key_exists($metric[$field], $sw)) {
                    $missing[] = $code.'.'.$field;
                }
            }
        }
        foreach (NotificationEvents::all() as $event => $definition) {
            foreach (['name', 'recipient', 'subject', 'content'] as $field) {
                if (isset($definition[$field]) && ! array_key_exists($definition[$field], $sw)) {
                    $missing[] = $event.'.'.$field;
                }
            }
        }

        $this->assertSame([], $missing, 'Missing Swahili translations');
    }

    public function test_group_translation_files_exist_for_swahili(): void
    {
        $root = dirname(__DIR__, 2);

        foreach (glob($root.'/lang/en/*.php') as $file) {
            $this->assertFileExists($root.'/lang/sw/'.basename($file));
        }

        $en = require $root.'/lang/en/auth.php';
        $sw = require $root.'/lang/sw/auth.php';
        $this->assertSame([], array_diff(array_keys($en), array_keys($sw)));
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (str_ends_with($f->getFilename(), '.php')) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }
}
