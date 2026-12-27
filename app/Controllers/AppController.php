<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class AppController extends BaseController
{
    public function shell(): ResponseInterface
    {
        $appHtmlPath = FCPATH . 'app.html';
        if (! is_file($appHtmlPath)) {
            return $this->response->setStatusCode(500)->setBody('Frontend shell app.html tidak ditemukan.');
        }

        $html = file_get_contents($appHtmlPath);
        if ($html === false) {
            return $this->response->setStatusCode(500)->setBody('Gagal membaca shell app.html.');
        }

        $templatesMarkup = $this->collectHtmlTemplates();
        if ($templatesMarkup !== '') {
            $html = str_replace('</body>', $templatesMarkup . "\n</body>", $html);
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'no-cache, must-revalidate')
            ->setBody($html);
    }

    public function devStamp(): ResponseInterface
    {
        if (ENVIRONMENT !== 'development') {
            return $this->response->setStatusCode(404);
        }

        $watchPaths = [
            FCPATH . 'app.html',
            FCPATH . 'templates',
            FCPATH . 'modules',
            FCPATH . 'assets/css',
            FCPATH . 'assets/js',
            FCPATH . 'assets/theme-init.js',
        ];

        $maxMtime = 0;
        $count    = 0;

        foreach ($watchPaths as $path) {
            if (is_file($path)) {
                $count++;
                $maxMtime = max($maxMtime, (int) filemtime($path));
                continue;
            }

            if (is_dir($path)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if ($file->isFile()) {
                        $count++;
                        $maxMtime = max($maxMtime, (int) $file->getMTime());
                    }
                }
            }
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Cache-Control', 'no-store, max-age=0')
            ->setJSON([
                'stamp' => "{$maxMtime}-{$count}",
            ]);
    }

    private function collectHtmlTemplates(): string
    {
        if (ENVIRONMENT === 'production') {
            $cached = cache('tugasmot_html_templates');
            if (is_string($cached)) {
                return $cached;
            }
        }

        $chunks = [];

        foreach (['templates', 'modules'] as $directory) {
            $templatesDir = FCPATH . $directory;
            if (! is_dir($templatesDir)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($templatesDir, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (! $file->isFile() || strtolower($file->getExtension()) !== 'html') {
                    continue;
                }

                $relPath = str_replace('\\', '/', substr($file->getPathname(), strlen(FCPATH)));
                $tplId   = 'tpl-' . preg_replace('/[^a-zA-Z0-9]+/', '-', substr($relPath, 0, -5));
                $content = file_get_contents($file->getPathname());
                if ($content !== false) {
                    $chunks[] = '<template id="' . htmlspecialchars($tplId, ENT_QUOTES, 'UTF-8') . '">' . trim($content) . '</template>';
                }
            }
        }

        $html = implode("\n", $chunks);
        if (ENVIRONMENT === 'production') {
            cache()->save('tugasmot_html_templates', $html, 300);
        }

        return $html;
    }
}
