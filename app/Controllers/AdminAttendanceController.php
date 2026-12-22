<?php

namespace App\Controllers;

use App\Libraries\AttendanceExport;
use App\Libraries\AttendanceImport;
use App\Libraries\CsvReport;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class AdminAttendanceController extends BaseController
{
    public function export(): ResponseInterface
    {
        try {
            $filters = AttendanceExport::filters($this->request->getGet());
            return CsvReport::download($this->response, 'absensi-' . date('Ymd-His') . '.csv', AttendanceExport::HEADERS, AttendanceExport::rows($filters));
        } catch (InvalidArgumentException $exception) {
            return $this->response->setStatusCode(422)->setContentType('text/plain')->setHeader('Cache-Control', 'private, no-store')->setBody($exception->getMessage());
        }
    }

    public function template(): ResponseInterface
    {
        // Header-only template prevents example records from being imported accidentally.
        return CsvReport::download($this->response, 'template-impor-absensi.csv', AttendanceImport::HEADERS, []);
    }
}
