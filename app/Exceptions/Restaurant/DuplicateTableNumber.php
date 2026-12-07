<?php

namespace App\Exceptions\Restaurant;

class DuplicateTableNumber extends RestaurantRuleViolation
{
    public function __construct(string $number)
    {
        parent::__construct(__('Table :number already exists in this branch.', ['number' => $number]), 'table_number');
    }
}
