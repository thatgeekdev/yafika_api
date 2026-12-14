<?php

namespace App\Enums;

/**
 * What a one-time code was issued for. A code issued for one purpose can never
 * be used for another.
 */
enum OtpPurpose: string
{
    case Register = 'register';
    case ResetPassword = 'reset_password';
}
