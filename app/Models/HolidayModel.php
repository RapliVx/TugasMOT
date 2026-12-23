<?php

namespace App\Models;

use App\Libraries\AttendanceRules;
use CodeIgniter\Model;
use InvalidArgumentException;

class HolidayModel extends Model
{
    protected $table         = 'holidays';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $allowedFields  = ['holiday_date', 'name', 'created_by'];

    /**
     * @return list<array{id: int, holiday_date: string, name: string}>
     */
    public function listAll(?int $year = null): array
    {
        $builder = $this->db->table($this->table)->select('id, holiday_date, name')->orderBy('holiday_date', 'ASC');
        if ($year !== null) {
            $builder->where('holiday_date >=', sprintf('%04d-01-01', $year))->where('holiday_date <=', sprintf('%04d-12-31', $year));
        }

        return array_map(static fn (array $row): array => [
            'id'           => (int) $row['id'],
            'holiday_date' => (string) $row['holiday_date'],
            'name'         => (string) $row['name'],
        ], $builder->get()->getResultArray());
    }

    /**
     * @return array<string, string> holiday date => name
     */
    public function mapForRange(string $from, string $to): array
    {
        $rows = $this->db->table($this->table)
            ->select('holiday_date, name')
            ->where('holiday_date >=', $from)
            ->where('holiday_date <=', $to)
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['holiday_date']] = (string) $row['name'];
        }

        return $map;
    }

    public function createHoliday(array $input, int $actorId): array
    {
        $data = self::validateInput($input);
        $now  = AttendanceRules::now()->format('Y-m-d H:i:s');

        $exists = $this->db->table($this->table)->where('holiday_date', $data['holiday_date'])->countAllResults() > 0;
        if ($exists) {
            throw new InvalidArgumentException('Tanggal tersebut sudah terdaftar sebagai hari libur.');
        }

        $this->db->table($this->table)->insert([
            'holiday_date' => $data['holiday_date'],
            'name'         => $data['name'],
            'created_by'   => $actorId,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return ['id' => (int) $this->db->insertID()] + $data;
    }

    public function deleteHoliday(int $id): bool
    {
        $this->db->table($this->table)->where('id', $id)->delete();

        return $this->db->affectedRows() > 0;
    }

    /**
     * @return array{holiday_date: string, name: string}
     */
    public static function validateInput(array $input): array
    {
        $date = AttendanceRules::date(trim((string) ($input['holiday_date'] ?? '')));
        $name = trim((string) ($input['name'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Nama hari libur wajib diisi.');
        }
        if (mb_strlen($name) > 150) {
            throw new InvalidArgumentException('Nama hari libur maksimal 150 karakter.');
        }

        return ['holiday_date' => $date, 'name' => $name];
    }
}
