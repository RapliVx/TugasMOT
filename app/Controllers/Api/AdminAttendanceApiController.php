<?php

namespace App\Controllers\Api;

class AdminAttendanceApiController extends AttendanceApiController
{
    protected bool $admin = true;
}
