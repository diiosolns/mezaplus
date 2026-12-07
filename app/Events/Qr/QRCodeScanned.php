<?php

namespace App\Events\Qr;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A QR code was scanned (SRS §10 "QRCodeScanned → record engagement"). Dispatched after commit. */
final class QRCodeScanned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $qrCodeId,
        public readonly int $scanEventId,
        public readonly ?int $branchId,
        public readonly ?int $visitorId,
    ) {}
}
