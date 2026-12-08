<?php

namespace App\Exceptions\Campaign;

use App\Exceptions\Restaurant\RestaurantRuleViolation;

/** A campaign rule refused the change; the message is shown next to $field. */
class CampaignRuleViolation extends RestaurantRuleViolation {}
