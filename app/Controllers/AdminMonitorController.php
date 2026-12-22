<?php

namespace App\Controllers;

use App\Libraries\CsvReport;
use App\Libraries\TaskExport;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class AdminMonitorController extends BaseController
{
    public function export(): ResponseInterface
    {
        try {
            $filters = TaskExport::filters($this->request->getGet());
            return CsvReport::download($this->response, 'laporan-tugasmot-' . date('Ymd-His') . '.csv', TaskExport::HEADERS, TaskExport::rows($filters));
        } catch (InvalidArgumentException $exception) {
            return $this->response->setStatusCode(422)->setContentType('text/plain')->setHeader('Cache-Control', 'private, no-store')->setBody($exception->getMessage());
        }
    }
}
