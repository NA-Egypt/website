<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Built asset names change with every build, so a tutorial page that links to
 * one directly loses its styles at the next deploy.
 */
class TutorialStylesTest extends TestCase
{
    public function test_tutorials_look_up_the_current_stylesheets(): void
    {
        $pages = glob(public_path('tutorials/*.html'));
        $this->assertNotEmpty($pages);

        foreach ($pages as $page) {
            $html = file_get_contents($page);
            $this->assertStringNotContainsString('/build/assets/', $html, basename($page));
            $this->assertStringContainsString('<script src="site-styles.js"></script>', $html, basename($page));
        }
    }

    public function test_the_built_files_the_tutorials_need_are_in_the_manifest(): void
    {
        $manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);

        $this->assertArrayHasKey('resources/css/app.css', $manifest);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);
    }
}
