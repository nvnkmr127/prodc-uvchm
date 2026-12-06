<?php

namespace App\Contracts;

interface OtpSmsFallback
{
    public function sendOtp(string $phoneNumber, string $code): bool;
}
