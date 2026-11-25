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

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/html; charset=UTF-8')
            ->setHeader('Cache-Control', 'no-cache, must-revalidate')
            ->setBody($html !== false ? $html : '');
    }

    public function devStamp(): ResponseInterface
    {
        if (ENVIRONMENT !== 'development') {
            return $this->response->setStatusCode(404);
        }

        $watchPaths = [
            FCPATH . 'app.html',
            FCPATH . 'templates',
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
}
