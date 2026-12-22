<?php

namespace App\Libraries;

use CodeIgniter\HTTP\ResponseInterface;

final class CsvReport
{
    public static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^[\s\x00-\x1F]*[=+\-@]|^[\t\r\n]/u', $text) === 1 ? "'" . $text : $text;
    }

    public static function download(ResponseInterface $response, string $name, array $headers, iterable $rows): ResponseInterface
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Gagal membuat berkas CSV.', 500);
        }
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(self::cell(...), $row), ',', '"', '');
        }
        rewind($stream);
        $body = stream_get_contents($stream);
        fclose($stream);
        return $response->setStatusCode(200)
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $name . '"')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody($body === false ? '' : $body);
    }
}
