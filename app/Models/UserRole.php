<?php

namespace App\Models;

enum UserRole: string
{
    case SuperAdmin = 'Super Admin';
    case Admin = 'Admin';
    case ExamOfficer = 'Exam Officer';
}
