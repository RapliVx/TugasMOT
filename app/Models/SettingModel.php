<?php

namespace App\Models;

use CodeIgniter\Model;

class SettingModel extends Model
{
    protected $table      = 'settings';
    protected $primaryKey = 'setting_key';
    protected $returnType = 'array';

    public function getValue(string $key, string $default = ''): string
    {
        $row = $this->db->table($this->table)->where('setting_key', $key)->get()->getRowArray();

        return is_array($row) ? (string) $row['setting_value'] : $default;
    }

    public function setValue(string $key, string $value): void
    {
        $now = date('Y-m-d H:i:s');
        $exists = $this->db->table($this->table)->where('setting_key', $key)->countAllResults() > 0;
        if ($exists) {
            $this->db->table($this->table)->where('setting_key', $key)->update([
                'setting_value' => $value,
                'updated_at'    => $now,
            ]);
            return;
        }

        $this->db->table($this->table)->insert([
            'setting_key'   => $key,
            'setting_value' => $value,
            'updated_at'    => $now,
        ]);
    }

    public function skipOffDaysEnabled(): bool
    {
        return $this->getValue('attendance_skip_off_days', '0') === '1';
    }
}
