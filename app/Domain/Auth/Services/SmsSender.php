<?php

namespace App\Domain\Auth\Services;

interface SmsSender
{
    public function send(string $phone, string $message): void;
}
