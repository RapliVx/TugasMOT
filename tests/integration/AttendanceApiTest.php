<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

final class AttendanceApiTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATTENDANCE_TEST_DB') !== '1') {
            $this->markTestSkipped('Disposable MariaDB required.');
        }
        require_once __DIR__ . '/AttendanceFixture.php';
        AttendanceFixture::prepare();
        $db = Database::connect();
        $this->assertSame('attendance_test', $db->database);
        $db->table('attendance_signatures')->emptyTable();
        $db->table('attendance_logs')->emptyTable();
        $db->table('attendances')->emptyTable();
        $db->table('users')->where('id', 3)->update(['is_active' => 1]);
    }

    private function member(int $id = 2): self
    {
        $hash = csrf_hash();
        $this->withHeaders([csrf_header() => $hash]);
        return $this->withSession([csrf_token() => $hash, 'user_id' => $id, 'role' => 'student', 'auth_version' => 0, 'user_name' => 'Anggota Uji', 'is_logged_in' => true]);
    }

    private function admin(): self
    {
        $hash = csrf_hash();
        $this->withHeaders([csrf_header() => $hash]);
        return $this->withSession([csrf_token() => $hash, 'user_id' => 1, 'role' => 'supervisor', 'auth_version' => 0, 'user_name' => 'Pengurus Uji', 'is_logged_in' => true]);
    }

    public function testMemberCreationIgnoresForgedOwnershipAndDecision(): void
    {
        $result = $this->member()->post('api/attendance', [
            'attendance_date' => date('Y-m-d'), 'type' => 'present', 'user_id' => 3, 'status' => 'approved',
        ]);
        $result->assertStatus(201);
        $json = json_decode($result->getJSON(), true);
        $this->assertSame(2, (int) $json['attendance']['user_id']);
        $this->assertSame('pending', $json['attendance']['status']);
        $this->assertArrayHasKey('csrf', $json);
        $this->member()->post('api/attendance', ['attendance_date' => date('Y-m-d'), 'type' => 'present'])->assertStatus(409);
        $this->member(3)->get('api/attendance/' . $json['attendance']['id'] . '/history')->assertStatus(404);
        $this->member()->get('api/attendance/' . $json['attendance']['id'] . '/history')->assertStatus(200);
    }

    public function testAdminRosterAndApprovalAndVersionConflict(): void
    {
        $response = $this->admin()->get('api/admin/attendance?status=missing');
        $response->assertStatus(200);
        $this->assertCount(2, json_decode($response->getJSON(), true)['roster']);
        $payload = ['user_id' => '2', 'attendance_date' => date('Y-m-d'), 'type' => 'leave', 'reason' => 'Ke dokter', 'status' => 'pending'];
        $created = $this->admin()->post('api/admin/attendance', $payload);
        $created->assertStatus(201);
        $id = json_decode($created->getJSON(), true)['attendance']['id'];
        $payload['version'] = '1';
        $payload['status'] = 'rejected';
        $rejectedWithoutNote = $this->admin()->post('api/admin/attendance/' . $id, $payload);
        $rejectedWithoutNote->assertStatus(200);
        $this->assertNull(json_decode($rejectedWithoutNote->getJSON(), true)['attendance']['admin_note']);
        $this->admin()->post('api/admin/attendance/' . $id, array_replace($payload, ['version' => '2', 'reason' => '']))->assertStatus(422);
        $payload['version'] = '2';
        $payload['admin_note'] = 'Mohon hubungi pembimbing';
        $withNote = $this->admin()->post('api/admin/attendance/' . $id, $payload);
        $withNote->assertStatus(200);
        $this->assertSame('Mohon hubungi pembimbing', json_decode($withNote->getJSON(), true)['attendance']['admin_note']);
        $this->admin()->post('api/admin/attendance/' . $id, $payload)->assertStatus(409);
        $history = $this->admin()->get('api/admin/attendance/' . $id . '/history');
        $history->assertStatus(200);
        $this->assertCount(3, json_decode($history->getJSON(), true)['history']);
    }

    public function testInvalidFiltersAndStaleDateReturnValidationErrors(): void
    {
        foreach (['attendance_date=2026-02-30', 'status[]=pending', 'user_id[]=2', 'page=-1', 'type=invalid'] as $query) {
            $this->admin()->get('api/admin/attendance?' . $query)->assertStatus(422);
        }
        $this->member()->get('api/attendance?month=2026-13')->assertStatus(422);
        $this->member()->post('api/attendance', ['attendance_date' => '2020-01-01', 'type' => 'present'])->assertStatus(422);
        $this->member()->post('api/attendance', ['attendance_date' => [], 'type' => 'present'])->assertStatus(422);
    }

    public function testShortCalendarMonthHasValidRange(): void
    {
        $result = $this->member()->get('api/attendance?month=2026-02');
        $result->assertStatus(200);
        $this->assertSame([], json_decode($result->getJSON(), true)['entries']);
    }

    public function testRoleFiltersRejectMemberOnAdminEndpoints(): void
    {
        $this->member()->get('api/admin/attendance')->assertStatus(403);
        $this->member()->post('api/admin/attendance', [])->assertStatus(403);
        $this->admin()->get('api/attendance')->assertStatus(403);
    }

    public function testInactiveExistingMemberRemainsInRoster(): void
    {
        $this->admin()->post('api/admin/attendance', ['user_id' => '3', 'attendance_date' => date('Y-m-d'), 'type' => 'leave', 'reason' => 'Sakit', 'status' => 'approved'])->assertStatus(201);
        Database::connect()->table('users')->where('id', 3)->update(['is_active' => 0]);
        $result = $this->admin()->get('api/admin/attendance');
        $result->assertStatus(200);
        $json = json_decode($result->getJSON(), true);
        $this->assertCount(2, $json['roster']);
        $this->assertSame(0, (int) $json['members'][1]['is_active']);
    }
}
