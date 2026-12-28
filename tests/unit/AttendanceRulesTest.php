<?php

use App\Libraries\AttendanceRules;
use CodeIgniter\Test\CIUnitTestCase;

final class AttendanceRulesTest extends CIUnitTestCase
{
    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-22 09:15:00', new DateTimeZone('Asia/Jakarta'));
    }

    public function testMemberPresentUsesServerTimeAndPendingStatus(): void
    {
        $data = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'present', 'status' => 'approved', 'user_id' => 999, 'check_in_at' => '2020-01-01T00:00'], false, false, $this->now());
        $this->assertSame('pending', $data['status']);
        $this->assertSame('2026-12-22 09:15:00', $data['check_in_at']);
        $this->assertArrayNotHasKey('user_id', $data);
    }

    public function testLeaveHasReasonAndNoCheckIn(): void
    {
        $data = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'leave', 'reason' => '  Ke dokter  '], false, false, $this->now());
        $this->assertSame('Ke dokter', $data['reason']);
        $this->assertNull($data['check_in_at']);
    }

    public function testAdminCanApprovePastPresent(): void
    {
        $data = AttendanceRules::normalize(['attendance_date' => '2026-12-20', 'type' => 'present', 'status' => 'approved', 'check_in_at' => '2026-12-20T08:30', 'admin_note' => 'Koreksi jam'], true, true, $this->now());
        $this->assertSame('2026-12-20 08:30:00', $data['check_in_at']);
        $this->assertSame('approved', $data['status']);
    }

    public function testInvalidAttendanceInputsAreRejected(): void
    {
        $base = ['attendance_date' => '2026-12-22', 'type' => 'leave', 'reason' => 'Ke dokter', 'status' => 'pending'];
        $cases = [
            [$base + [], false, true],
            [array_replace($base, ['attendance_date' => '2026-12-21']), false, false],
            [array_replace($base, ['attendance_date' => '2026-02-30']), true, false],
            [array_replace($base, ['attendance_date' => '2026-12-23']), true, false],
            [array_replace($base, ['type' => []]), false, false],
            [array_replace($base, ['reason' => []]), false, false],
            [array_replace($base, ['reason' => '']), false, false],
            [array_replace($base, ['reason' => str_repeat('a', 2001)]), false, false],
            [array_replace($base, ['admin_note' => str_repeat('a', 2001)]), true, false],
            [array_replace($base, ['type' => 'present', 'status' => 'rejected', 'check_in_at' => '2026-12-22T08:00', 'admin_note' => 'Tidak']), true, false],
            [array_replace($base, ['type' => 'present', 'check_in_at' => '2026-12-22T10:00']), true, false],
            [array_replace($base, ['type' => 'present', 'check_in_at' => '2026-12-21T08:00']), true, false],
            [array_replace($base, ['status' => 'bogus']), true, false],
        ];
        foreach ($cases as $index => [$input, $admin, $editing]) {
            try {
                AttendanceRules::normalize($input, $admin, $editing, $this->now());
                $this->fail('Invalid case accepted: ' . $index);
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testAdminNoteIsOptionalForLeaveDecisionsAndEdits(): void
    {
        $approvedLeave = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'leave', 'reason' => 'Ke dokter', 'status' => 'approved'], true, true, $this->now());
        $this->assertSame('Ke dokter', $approvedLeave['reason']);
        $this->assertNull($approvedLeave['admin_note']);

        $rejectedLeaveEdit = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'leave', 'reason' => 'Ke dokter', 'status' => 'rejected'], true, true, $this->now());
        $this->assertSame('rejected', $rejectedLeaveEdit['status']);
        $this->assertNull($rejectedLeaveEdit['admin_note']);

        $rejectedLeaveNew = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'leave', 'reason' => 'Ke dokter', 'status' => 'rejected'], true, false, $this->now());
        $this->assertSame('rejected', $rejectedLeaveNew['status']);
        $this->assertNull($rejectedLeaveNew['admin_note']);

        $approvedPresent = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'present', 'status' => 'approved', 'check_in_at' => '2026-12-22T08:30'], true, true, $this->now());
        $this->assertSame('approved', $approvedPresent['status']);
        $this->assertNull($approvedPresent['admin_note']);

        $withNote = AttendanceRules::normalize(['attendance_date' => '2026-12-22', 'type' => 'leave', 'reason' => 'Ke dokter', 'status' => 'approved', 'admin_note' => '  Cepat sembuh  '], true, true, $this->now());
        $this->assertSame('Cepat sembuh', $withNote['admin_note']);
    }

    public function testMidnightUsesJakartaDate(): void
    {
        $now = new DateTimeImmutable('2026-12-22 17:05:00', new DateTimeZone('UTC'));
        $data = AttendanceRules::normalize(['attendance_date' => '2026-12-23', 'type' => 'present'], false, false, $now);
        $this->assertSame('2026-12-23 00:05:00', $data['check_in_at']);
    }

    public function testDistinctLabelsForConfirmationAndPermission(): void
    {
        $this->assertSame('Menunggu Konfirmasi', AttendanceRules::statusLabel('present', 'pending'));
        $this->assertSame('Hadir Terkonfirmasi', AttendanceRules::statusLabel('present', 'approved'));
        $this->assertSame('Menunggu Persetujuan', AttendanceRules::statusLabel('leave', 'pending'));
        $this->assertSame('Izin Ditolak', AttendanceRules::statusLabel('leave', 'rejected'));
    }

    public function testCanSignMatrixMatchesModelGuard(): void
    {
        $this->assertTrue(AttendanceRules::canSign(['type' => 'present', 'status' => 'pending']));
        $this->assertTrue(AttendanceRules::canSign(['type' => 'present', 'status' => 'approved']));
        $this->assertTrue(AttendanceRules::canSign(['type' => 'leave', 'status' => 'approved']));
        foreach ([['present', 'rejected'], ['leave', 'pending'], ['leave', 'rejected'], ['present', ''], ['', '']] as [$type, $status]) {
            $this->assertFalse(AttendanceRules::canSign(['type' => $type, 'status' => $status]), $type . '/' . $status);
        }
    }
}
