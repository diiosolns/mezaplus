<?php

namespace App\DTOs\Access;

final readonly class LoginData
{
    public function __construct(
        public string $email,
        public string $password,
        public bool $remember,
        public string $ip,
    ) {}

    public function throttleKey(): string
    {
        return 'login:'.sha1(mb_strtolower($this->email).'|'.$this->ip);
    }
}
