<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use App\Models\HolidayModel;
use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class HolidayApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        $yearRaw = trim((string) $this->request->getGet('year'));
        $year = null;
        if ($yearRaw !== '') {
            if (preg_match('/^\d{4}$/D', $yearRaw) !== 1) {
                return $this->jsonError('Tahun tidak valid.', 422);
            }
            $year = (int) $yearRaw;
        }

        $holidays = (new HolidayModel())->listAll($year);
        $settings = new SettingModel();

        return $this->jsonOk([
            'holidays'       => $holidays,
            'skip_off_days'  => $settings->skipOffDaysEnabled(),
            'server_date'    => AttendanceRules::now()->format('Y-m-d'),
        ]);
    }

    public function store(): ResponseInterface
    {
        try {
            $holiday = (new HolidayModel())->createHoliday([
                'holiday_date' => $this->inputValue('holiday_date', ''),
                'name'         => $this->inputValue('name', ''),
            ], (int) session()->get('user_id'));

            return $this->jsonOk([
                'message' => 'Hari libur berhasil ditambahkan.',
                'holiday' => $holiday,
            ], 201);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        }
    }

    public function delete(int $id): ResponseInterface
    {
        $deleted = (new HolidayModel())->deleteHoliday($id);
        if (! $deleted) {
            return $this->jsonError('Hari libur tidak ditemukan.', 404);
        }

        return $this->jsonOk(['message' => 'Hari libur berhasil dihapus.']);
    }

    public function settings(): ResponseInterface
    {
        $skip = in_array(strtolower(trim((string) $this->inputValue('skip_off_days', '0'))), ['1', 'true', 'yes', 'on'], true);
        (new SettingModel())->setValue('attendance_skip_off_days', $skip ? '1' : '0');

        return $this->jsonOk([
            'message'       => $skip ? 'Akhir pekan dan hari libur tidak dihitung sebagai Belum Absen.' : 'Akhir pekan dan hari libur kembali ditampilkan di roster.',
            'skip_off_days' => $skip,
        ]);
    }
}
