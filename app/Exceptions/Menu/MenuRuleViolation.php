<?php

namespace App\Exceptions\Menu;

use App\Exceptions\Restaurant\RestaurantRuleViolation;

/** A menu rule refused the change; the message is shown next to $field. */
class MenuRuleViolation extends RestaurantRuleViolation {}
