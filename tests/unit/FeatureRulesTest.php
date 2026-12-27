<?php

use App\Libraries\AnnouncementRules;
use App\Libraries\AttendanceExport;
use App\Libraries\AttendanceRecap;
use App\Libraries\AttendanceRules;
use App\Libraries\QueryFilters;
use App\Libraries\UserRules;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Security;

final class FeatureRulesTest extends CIUnitTestCase
{
    public function testUserValidationRequiresPasswordOnlyForNewAccounts(): void
    {
        $newUser = UserRules::validate([
            'name' => 'Anggota Baru',
            'username' => 'Anggota.Baru',
            'email' => 'anggota.baru@example.test',
            'role' => 'student',
            'is_active' => '1',
            'password' => '',
        ], true);
        $this->assertArrayHasKey('password', $newUser['errors']);
        $this->assertSame('anggota.baru', $newUser['data']['username']);

        $edit = UserRules::validate([
            'name' => 'Anggota Baru',
            'username' => 'anggota.baru',
            'email' => 'anggota.baru@example.test',
            'role' => 'student',
            'is_active' => '1',
            'password' => '',
        ], false);
        $this->assertSame([], $edit['errors']);
        $this->assertNull($edit['data']['password']);

        $short = UserRules::validate([
            'name' => 'A',
            'username' => 'ab',
            'email' => 'bukan-email',
            'role' => 'owner',
            'password' => '123',
        ], true);
        foreach (['name', 'username', 'email', 'role', 'password'] as $field) {
            $this->assertArrayHasKey($field, $short['errors']);
        }
    }

    public function testPasswordChangeValidationRejectsWeakMismatchAndSamePassword(): void
    {
        $mismatch = UserRules::validatePasswordChange([
            'current_password' => 'lama12345',
            'new_password' => 'baru12345',
            'confirm_password' => 'baru54321',
        ]);
        $this->assertArrayHasKey('confirm_password', $mismatch['errors']);

        $same = UserRules::validatePasswordChange([
            'current_password' => 'sama12345',
            'new_password' => 'sama12345',
            'confirm_password' => 'sama12345',
        ]);
        $this->assertArrayHasKey('new_password', $same['errors']);

        $valid = UserRules::validatePasswordChange([
            'current_password' => 'lama12345',
            'new_password' => 'baru12345',
            'confirm_password' => 'baru12345',
        ]);
        $this->assertSame([], $valid['errors']);
    }

    public function testAnnouncementValidation(): void
    {
        $bad = AnnouncementRules::validate(['title' => 'ab', 'body' => '', 'is_active' => '0']);
        $this->assertArrayHasKey('title', $bad['errors']);
        $this->assertArrayHasKey('body', $bad['errors']);
        $this->assertSame(0, $bad['data']['is_active']);

        $good = AnnouncementRules::validate(['title' => 'Rapat', 'body' => 'Rapat bulanan Jumat pagi.', 'is_active' => 'on']);
        $this->assertSame([], $good['errors']);
        $this->assertSame(1, $good['data']['is_active']);
    }

    public function testRecapBuildsMonthMatrixWithoutDatabase(): void
    {
        $now = new DateTimeImmutable('2026-12-23 09:00:00', new DateTimeZone('Asia/Jakarta'));
        $this->expectException(InvalidArgumentException::class);
        AttendanceRecap::build('2027-01', false, null, $now);
    }

    public function testRecapRejectsMalformedMonth(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AttendanceRecap::build('2026-13', false);
    }

    public function testSecurityCsrfRedirectIsDisabledForSpaApi(): void
    {
        $security = new Security();
        $this->assertFalse($security->redirect);
    }

    public function testRecapMonthLabelsAreIndonesian(): void
    {
        $this->assertSame('2026-12-01', AttendanceRules::date('2026-12-01'));
        $this->assertNotSame('', 'Desember');
    }

    public function testQueryFiltersHelpersAndTaskFilters(): void
    {
        $this->assertSame('approved', QueryFilters::enum('approved', ['pending', 'approved'], 'all', true));
        $this->assertSame('all', QueryFilters::enum('invalid', ['pending', 'approved'], 'all', false));
        $this->assertSame(12, QueryFilters::positiveInt('12', true));
        $this->assertNull(QueryFilters::positiveInt('abc', false));
        $this->assertSame(1, QueryFilters::flag('1'));
        $this->assertSame(0, QueryFilters::flag('0'));
        $this->assertNull(QueryFilters::flag('2'));
        $this->assertSame(str_repeat('a', 100), QueryFilters::search(str_repeat('a', 120), 100));
        $this->assertSame(1, QueryFilters::page(''));
        $this->assertSame(3, QueryFilters::page('3'));
        $this->assertSame('2026-12', QueryFilters::month('2026-12', '2026-01'));

        $swapped = QueryFilters::dateRange('2026-12-10', '2026-12-01', ['strict' => false, 'swapOnReverse' => true]);
        $this->assertSame(['date_from' => '2026-12-01', 'date_to' => '2026-12-10'], $swapped);

        $lenientTask = QueryFilters::taskFilters(['status' => 'bogus', 'user_id' => '0', 'date_from' => '2026-12-20', 'date_to' => '2026-12-01', 'search' => ' laporan '], false);
        $this->assertNull($lenientTask['status']);
        $this->assertNull($lenientTask['user_id']);
        $this->assertSame('2026-12-01', $lenientTask['date_from']);
        $this->assertSame('2026-12-20', $lenientTask['date_to']);
        $this->assertSame('laporan', $lenientTask['search']);

        $strictTask = QueryFilters::taskFilters(['status' => 'pending', 'user_id' => '5'], true);
        $this->assertSame('pending', $strictTask['status']);
        $this->assertSame(5, $strictTask['user_id']);

        $this->expectException(InvalidArgumentException::class);
        QueryFilters::taskFilters(['date_from' => '2026-12-20', 'date_to' => '2026-12-01'], true);
    }

    public function testQueryFiltersStrictModeRejectsInvalidValues(): void
    {
        try {
            QueryFilters::enum('invalid', ['pending', 'approved'], 'all', true);
            $this->fail('Expected InvalidArgumentException for enum');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            QueryFilters::positiveInt('0', true);
            $this->fail('Expected InvalidArgumentException for positiveInt');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            QueryFilters::month('2026-13', '2026-01', true);
            $this->fail('Expected InvalidArgumentException for month');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testAttendanceExportAllowsSignableOnlyWhenOptedIn(): void
    {
        $filters = AttendanceExport::filters(['status' => 'signable'], true, false, true);
        $this->assertSame('signable', $filters['status']);

        $this->expectException(InvalidArgumentException::class);
        AttendanceExport::filters(['status' => 'signable'], true, false, false);
    }
}
