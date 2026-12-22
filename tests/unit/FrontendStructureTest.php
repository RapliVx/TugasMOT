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

        foreach (['login', 'tasks', 'task-form', 'admin-monitor', 'profile', 'error', 'attendance', 'admin-attendance'] as $module) {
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
