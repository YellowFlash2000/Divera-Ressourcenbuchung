<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Booking\Form;
use App\Booking\Planner;
use App\Booking\Repository;
use App\Security;
use App\Time;

defined('APP_ROOT') or exit;

/** Kleine JSON-Abfrage: welche Ressourcen sind im gewählten Zeitraum belegt? (nur zur Anzeige im Formular) */
final class Availability
{
    /** Gibt {"busy":[ids]} aus. Der Aufrufer hat die Berechtigung bereits geprüft. */
    public static function respond(?int $ignoreBookingId = null): void
    {
        Security::sendHeaders();
        header('Content-Type: application/json; charset=utf-8');
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request (Ausgabe ist json_encode einer Liste von Zahlen (Ressourcen-IDs), kein Text aus der Anfrage.)
        echo json_encode(['busy' => self::busy($_GET, $ignoreBookingId)]);
    }

    /** @return list<int> */
    public static function busy(array $q, ?int $ignoreBookingId = null): array
    {
        $get = static fn(string $k): string => is_string($q[$k] ?? null) ? trim((string)$q[$k]) : '';
        $startDate = Form::date($get('start_date'));
        $endDate = Form::date($get('end_date')) ?: $startDate;
        $allDay = $get('all_day') === '1';
        if ($startDate === '' || Time::daysBetween($startDate, $endDate) < 0) {
            return [];
        }
        if (!$allDay && (!Time::onGrid($get('start_time')) || !Time::onGrid($get('end_time')))) {
            return [];
        }
        $occ = Planner::occurrences($startDate, $get('start_time'), $endDate, $get('end_time'), $allDay, null, '9999-12-31');
        if ($occ === []) {
            return [];
        }
        return Repository::busyResourceIds($occ[0]['start'], $occ[0]['end'], $ignoreBookingId);
    }
}
