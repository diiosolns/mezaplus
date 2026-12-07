<?php

namespace App\Exceptions\Qr;

use App\Exceptions\Restaurant\RestaurantRuleViolation;

/** A QR code rule refused the change; the message is shown next to $field. */
class QrRuleViolation extends RestaurantRuleViolation {}
