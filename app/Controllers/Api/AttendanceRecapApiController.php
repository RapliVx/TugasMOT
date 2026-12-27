<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRecap;
use App\Libraries\AttendanceRules;
use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

class AttendanceRecapApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        try {
            $now = AttendanceRules::now();
            $month = trim((string) $this->request->getGet('month'));
            if ($month === '') {
                $month = $now->format('Y-m');
            }
            $userIdRaw = trim((string) $this->request->getGet('user_id'));
            $userId = null;
            if ($userIdRaw !== '') {
                if (preg_match('/^[1-9]\d{0,8}$/D', $userIdRaw) !== 1) {
                    throw new InvalidArgumentException('Nomor anggota tidak valid.');
                }
                $userId = (int) $userIdRaw;
            }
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
                'label'          => $recap['label'],
                'days'           => $days,
                'members'        => $members,
                'all_members'    => $recap['all_members'] ?? $members,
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
