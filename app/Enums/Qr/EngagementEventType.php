<?php

namespace App\Enums\Qr;

/**
 * SRS §07.5 engagement_events.event_type (ADR-0017). A scan is recorded in qr_scan_events
 * and also as a qr_scan engagement event; a visit starts with a new visitor or after 30
 * minutes without activity. Search words are never recorded.
 */
enum EngagementEventType: string
{
    case QrScan = 'qr_scan';
    case Visit = 'visit';
    case MenuView = 'menu_view';
    case ItemView = 'item_view';
}
