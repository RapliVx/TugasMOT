<?php

namespace App\Controllers\Api;

use App\Libraries\AttendanceRules;
use App\Libraries\PklAccess;
use App\Libraries\QueryFilters;
use App\Models\AttendanceModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use InvalidArgumentException;
use RuntimeException;

class DailyJournalApiController extends BaseApiController
{
    public function index(): ResponseInterface
    {
        try {
            $today = AttendanceRules::now()->format('Y-m-d');
            $date = AttendanceRules::date((string) ($this->request->getGet('date') ?: $today));
            if ($date > $today) {
                throw new InvalidArgumentException('Tanggal jurnal tidak boleh di masa depan.');
            }
            $db = Database::connect();
            $students = PklAccess::scope($db->table('users'), 'id')->select('id,name,username,is_active,teacher_id,supervisor_id')->where('role', 'student')->orderBy('name')->get()->getResultArray();
            $rawId = $this->request->getGet('user_id');
            $userId = $rawId === null || $rawId === '' ? (int) ($students[0]['id'] ?? 0) : $this->studentId($rawId);
            if ($userId === 0) return $this->jsonOk(['date'=>$date,'server_date'=>$today,'student'=>null,'students'=>[],'attendance'=>null,'tasks'=>[],'comments'=>[],'can_sign'=>false,'can_comment'=>false]);
            PklAccess::assertStudent($userId);
            $student = null;
            foreach ($students as $row) if ((int) $row['id'] === $userId) $student = $row;
            $attendance = $db->table('attendances')->where('user_id',$userId)->where('attendance_date',$date)->get()->getRowArray();
            if ($attendance !== null) $attendance = (new AttendanceModel())->withSignature($attendance);
            $tasks = $db->table('tasks')->where('user_id',$userId)->where('completed_at >=',$date.' 00:00:00')->where('completed_at <=',$date.' 23:59:59')->orderBy('completed_at')->get()->getResultArray();
            $comments = $db->table('pkl_comments c')->select('c.id,c.body,c.actor_role,c.created_at,u.name AS actor_name')->join('users u','u.id=c.actor_id')->where('c.user_id',$userId)->where('c.journal_date',$date)->orderBy('c.id')->get()->getResultArray();
            return $this->jsonOk(['date'=>$date,'server_date'=>$today,'student'=>$student,'students'=>$students,'attendance'=>$attendance,
                'tasks'=>array_map(fn(array $row):array=>$this->serializeTask($row, PklAccess::isStaff() ? 'admin' : 'user'),$tasks),
                'comments'=>$comments,'can_sign'=>PklAccess::isSupervisor() && $attendance !== null && AttendanceRules::canSign($attendance) && empty($attendance['signature_valid']),
                'can_comment'=>PklAccess::isStaff()]);
        } catch (InvalidArgumentException $e) { return $this->jsonError($e->getMessage(),422); }
        catch (RuntimeException $e) { if ($e->getCode()!==403) throw $e; return $this->jsonError($e->getMessage(),403); }
    }

    public function comment(): ResponseInterface
    {
        try {
            $userId=$this->studentId($this->inputValue('user_id',''));
            PklAccess::assertStudent($userId);
            if (! PklAccess::isStaff()) return $this->jsonError('Hanya pembimbing dapat memberikan catatan.',403);
            $date=AttendanceRules::date((string) $this->inputValue('date',''));
            if ($date > AttendanceRules::now()->format('Y-m-d')) {
                throw new InvalidArgumentException('Tanggal jurnal tidak boleh di masa depan.');
            }
            $body=trim((string) $this->inputValue('body',''));
            if ($body==='' || mb_strlen($body)>2000) throw new InvalidArgumentException('Catatan wajib diisi, maksimal 2000 karakter.');
            $db=Database::connect();
            $db->table('pkl_comments')->insert(['user_id'=>$userId,'actor_id'=>(int) session()->get('user_id'),'actor_role'=>PklAccess::role(),'journal_date'=>$date,'body'=>$body,'created_at'=>AttendanceRules::now()->format('Y-m-d H:i:s')]);
            return $this->jsonOk(['message'=>'Catatan bimbingan berhasil disimpan.'],201);
        } catch (InvalidArgumentException $e) { return $this->jsonError($e->getMessage(),422); }
        catch (RuntimeException $e) { if ($e->getCode()!==403) throw $e; return $this->jsonError($e->getMessage(),403); }
    }

    private function studentId(mixed $raw): int
    {
        $id = QueryFilters::positiveInt($raw, true, 'Siswa tidak valid.');
        if ($id === null) {
            throw new InvalidArgumentException('Siswa tidak valid.');
        }
        return $id;
    }
}
