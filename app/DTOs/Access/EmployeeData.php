<?php

namespace App\DTOs\Access;

/** Invite or add an employee (EmployeeService::invite / add). */
final readonly class EmployeeData
{
    public function __construct(
        public string $email,
        public ?string $name,
        public ?string $phone,
        public ?string $jobTitle,
        public ?string $employeeNumber,
        public EmployeeAccessData $access,
    ) {}

    /** @param  array<string, mixed>  $input  validated input */
    public static function fromInput(array $input): self
    {
        return new self(
            email: strtolower(trim((string) $input['email'])),
            name: self::clean($input['name'] ?? null),
            phone: self::clean($input['phone'] ?? null),
            jobTitle: self::clean($input['job_title'] ?? null),
            employeeNumber: self::clean($input['employee_number'] ?? null),
            access: EmployeeAccessData::fromInput($input),
        );
    }

    public static function clean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
