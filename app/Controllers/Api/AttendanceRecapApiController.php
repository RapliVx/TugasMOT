<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRecap;
use App\Libraries\AttendanceRules;
use App\Libraries\QueryFilters;
use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class AttendanceRecapApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        try {
            $now = AttendanceRules::now();
            $month = QueryFilters::month($this->request->getGet('month'), $now->format('Y-m'), true);
            $userId = QueryFilters::positiveInt($this->request->getGet('user_id'), true, 'Nomor siswa tidak valid.');
            $skip = (new SettingModel())->skipOffDaysEnabled();
            $recap = AttendanceRecap::build($month, $skip, $userId, $now);

            $members = [];
            foreach ($recap['members'] as $member) {
                $members[] = [
                    'id'        => $member['id'],
                    'name'      => $member['name'],
                    'username'  => $member['username'],
                    'is_active' => $member['is_active'],
                    'cells'     => array_map(static fn (string $date): array => $member['cells'][$date], $recap['days']),
                    'counts'    => $member['counts'],
                ];
            }

            $days = [];
            foreach ($recap['day_rows'] as $day) {
                $days[] = [
                    'date'         => $day['date'],
                    'day'          => $day['day'],
                    'weekday'      => $day['weekday'],
                    'is_weekend'   => $day['is_weekend'],
                    'is_holiday'   => $day['is_holiday'],
                    'holiday_name' => $day['holiday_name'],
                ];
            }

            return $this->jsonOk([
                'month'          => $recap['month'],
                'month_end'      => $recap['month_end'],
                'label'          => $recap['label'],
                'days'           => $days,
                'members'        => $members,
                'all_members'    => $recap['all_members'] ?? $members,
                'summary'        => $recap['summary'],
                'skip_off_days'  => $recap['skip_off_days'],
                'holidays'       => $recap['holidays'],
                'today'          => $recap['today'],
                'server_date'    => $now->format('Y-m-d'),
            ]);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonError($exception->getMessage(), 422);
        }
    }
}
