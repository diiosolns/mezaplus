<?php

namespace App\DTOs\Access;

/** Restaurant-specific employee details (employee_profiles). */
final readonly class EmployeeDetailsData
{
    public function __construct(
        public ?string $employeeNumber,
        public ?string $jobTitle,
        public ?string $phone,
    ) {}

    /** @param  array<string, mixed>  $input  validated input */
    public static function fromInput(array $input): self
    {
        return new self(
            employeeNumber: EmployeeData::clean($input['employee_number'] ?? null),
            jobTitle: EmployeeData::clean($input['job_title'] ?? null),
            phone: EmployeeData::clean($input['phone'] ?? null),
        );
    }
}
