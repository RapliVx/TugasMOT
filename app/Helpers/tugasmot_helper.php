<?php

if (! function_exists('task_status_meta')) {
    /**
     * Returns UI metadata (label, Material icon name, CSS modifier) for a task status.
     *
     * @return array{label: string, icon: string, modifier: string}
     */
    function task_status_meta(string $status): array
    {
        return match ($status) {
            'approved' => [
                'label'    => 'Disetujui',
                'icon'     => 'check_circle',
                'modifier' => 'approved',
            ],
            'revision' => [
                'label'    => 'Revisi',
                'icon'     => 'edit_note',
                'modifier' => 'revision',
            ],
            default => [
                'label'    => 'Pending',
                'icon'     => 'schedule',
                'modifier' => 'pending',
            ],
        };
    }
}

if (! function_exists('format_id_datetime')) {
    function format_id_datetime(?string $datetime): string
    {
        if ($datetime === null || trim($datetime) === '') {
            return '-';
        }

        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }

        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
            9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $day   = date('d', $ts);
        $month = $months[(int) date('n', $ts)] ?? date('M', $ts);
        $year  = date('Y', $ts);
        $time  = date('H:i', $ts);

        return "{$day} {$month} {$year}, {$time}";
    }
}

if (! function_exists('user_initials')) {
    function user_initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if ($parts === [] || $parts[0] === '') {
            return 'TM';
        }

        if (count($parts) === 1) {
            return mb_strtoupper(mb_substr($parts[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1));
    }
}

if (! function_exists('ui_component')) {
    /**
     * Renders an isolated view partial/component without leaking variables
     * or mutating the active CodeIgniter layout renderer state.
     *
     * @param array<string, mixed> $data
     */
    function ui_component(string $view, array $data = []): string
    {
        $cleanView = ltrim(str_replace(['..', '\\'], ['', '/'], $view), '/');
        $filePath  = APPPATH . 'Views/' . $cleanView . '.php';

        if (! is_file($filePath)) {
            throw new \RuntimeException("Komponen tampilan tidak ditemukan: {$cleanView}");
        }

        return (static function (string $__path, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            include $__path;

            return (string) ob_get_clean();
        })($filePath, $data);
    }
}

if (! function_exists('remove_task_attachment')) {
    /**
     * Safely removes a task attachment file from private writable storage.
     */
    function remove_task_attachment(?string $fileName): void
    {
        if ($fileName === null || $fileName === '') {
            return;
        }

        $safePath = WRITEPATH . 'uploads/tasks/' . basename($fileName);
        if (is_file($safePath)) {
            @unlink($safePath);
        }
    }
}
