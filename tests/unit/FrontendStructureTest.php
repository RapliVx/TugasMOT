<?php

use App\Controllers\AppController;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class FrontendStructureTest extends CIUnitTestCase
{
    public function testShellEmbedsModuleAndSharedTemplates(): void
    {
        $controller = new AppController();
        $controller->initController(service('request'), service('response'), service('logger'));

        $html = (string) $controller->shell()->getBody();

        foreach (['login', 'tasks', 'task-form', 'admin-monitor', 'profile', 'journal', 'visits', 'visit-form', 'error', 'attendance', 'admin-attendance', 'admin-dashboard', 'admin-users', 'admin-recap', 'admin-audit', 'admin-settings', 'announcements'] as $module) {
            $modulePath = FCPATH . 'modules/' . $module . '/';
            $this->assertFileExists($modulePath . 'page.js');
            $this->assertStringContainsString(
                '<template id="tpl-modules-' . $module . '-page">' . trim(file_get_contents($modulePath . 'page.html')) . '</template>',
                $html
            );
        }

        foreach (glob(FCPATH . 'templates/components/*.html') as $path) {
            $name = basename($path, '.html');
            $this->assertStringContainsString(
                '<template id="tpl-templates-components-' . $name . '">' . trim(file_get_contents($path)) . '</template>',
                $html
            );
        }
    }

    public function testAttendanceUsesSharedMaterialAndConnectedShapes(): void
    {
        foreach (['attendance', 'admin-attendance'] as $module) {
            $path = FCPATH . 'modules/' . $module . '/';
            $html = file_get_contents($path . 'page.html');
            $script = file_get_contents($path . 'page.js');

            $this->assertStringContainsString('class="page-stack attendance-page"', $html);
            $this->assertStringContainsString('class="task-list attendance-list" data-connected="grid"', $html);
            $this->assertStringContainsString('class="native-input"', $html);
            $this->assertStringContainsString('data-submit-form=', $html);
            $this->assertStringNotContainsString('<button', $html);
            $this->assertStringContainsString('initExternalSubmitButtons(panel)', $script);
            $this->assertStringContainsString('observeConnectedShapes(list)', $script);
        }
    }

    public function testPwaShellAndFeatureAssetsExist(): void
    {
        $this->assertFileExists(FCPATH . 'manifest.webmanifest');
        $this->assertFileExists(FCPATH . 'sw.js');
        $this->assertFileExists(FCPATH . 'assets/js/core/pwa.js');
        $this->assertFileExists(FCPATH . 'assets/js/shared/notifications.js');
        $this->assertFileExists(FCPATH . 'assets/js/shared/charts.js');
        $chartsSource = (string) file_get_contents(FCPATH . 'assets/js/shared/charts.js');
        $this->assertStringContainsString('/assets/vendor/chartjs/chart.umd.min.js', $chartsSource);
        $this->assertStringNotContainsString('SVG_NS', $chartsSource);
        $package = json_decode((string) file_get_contents(ROOTPATH . 'package.json'), true);
        $this->assertArrayHasKey('chart.js', $package['dependencies']);
        $this->assertFileExists(FCPATH . 'assets/css/features.css');

        $shell = file_get_contents(FCPATH . 'app.html');
        $this->assertStringContainsString('rel="manifest" href="/manifest.webmanifest"', $shell);
        $this->assertStringContainsString('name="theme-color"', $shell);

        $manifest = json_decode((string) file_get_contents(FCPATH . 'manifest.webmanifest'), true);
        $this->assertIsArray($manifest);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(FCPATH . ltrim($icon['src'], '/'));
        }
    }

    public function testNewModulesAvoidInlineScriptAndStyle(): void
    {
        foreach (['admin-dashboard', 'admin-users', 'admin-recap', 'admin-audit', 'admin-settings', 'announcements', 'visits', 'visit-form'] as $module) {
            $html = file_get_contents(FCPATH . 'modules/' . $module . '/page.html');
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('<style', $html);
            $this->assertStringNotContainsString(' onclick=', $html);
        }
    }

    public function testModulesWithExternalSubmitButtonsInitializeHandlers(): void
    {
        foreach (glob(FCPATH . 'modules/*/page.html') as $htmlPath) {
            $html = (string) file_get_contents($htmlPath);
            if (! str_contains($html, 'data-submit-form=')) {
                continue;
            }
            $jsPath = dirname($htmlPath) . '/page.js';
            $this->assertFileExists($jsPath);
            $script = (string) file_get_contents($jsPath);
            $this->assertStringContainsString(
                'initExternalSubmitButtons(',
                $script,
                basename(dirname($htmlPath)) . ' uses data-submit-form without calling initExternalSubmitButtons()'
            );
        }
    }

    public function testLocalJavaScriptImportsAndTemplatePathsExist(): void
    {
        foreach (['assets/js', 'modules'] as $directory) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(FCPATH . $directory, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'js') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());
                preg_match_all('/(?:from\s+|import\s*)[\'"]([^\'"]+)[\'"]/', $source, $imports);
                foreach ($imports[1] as $import) {
                    if (str_starts_with($import, '.')) {
                        $this->assertFileExists(dirname($file->getPathname()) . '/' . $import, $file->getPathname());
                    }
                }

                preg_match_all('/[\'"]((?:components|modules)\/[^\'"]+\.html)[\'"]/', $source, $templates);
                foreach ($templates[1] as $template) {
                    $path = str_starts_with($template, 'modules/') ? $template : 'templates/' . $template;
                    $this->assertFileExists(FCPATH . $path, $file->getPathname());
                }
            }
        }
    }
}
