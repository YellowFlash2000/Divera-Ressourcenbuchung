<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Booking;

use App\Mailer;
use App\Settings;

defined('APP_ROOT') or exit;

/** Texte der E-Mails rund um Buchungen (nur Text, keine externen Inhalte). */
final class BookingMail
{
    private const SHOWN = 8;

    /**
     * Bestätigung mit Zusammenfassung und Bearbeitungslink.
     *
     * @param list<array{start:string,end:string}> $occurrences gebuchte Buchungen
     * @param list<string> $resourceNames
     * @return array{0:bool,1:string}
     */
    public static function confirmation(string $email, string $name, string $purpose, bool $allDay, array $occurrences, array $resourceNames, ?array $rule, string $editUrl, int $skipped = 0): array
    {
        $unit = Settings::get('unit_name');
        $lines = [];
        foreach (array_slice($occurrences, 0, self::SHOWN) as $o) {
            $lines[] = '  ' . Planner::describe($o['start'], $o['end'], $allDay, true);
        }
        if (count($occurrences) > self::SHOWN) {
            $lines[] = '  … und ' . (count($occurrences) - self::SHOWN) . ' weitere Buchungen';
        }
        $count = count($occurrences);
        $body = 'Hallo ' . $name . ",\n\n"
            . ($count === 1 ? "Ihre Buchung wurde angelegt.\n\n" : 'Ihre ' . $count . " Buchungen wurden angelegt.\n\n")
            . 'Zweck: ' . $purpose . "\n"
            . 'Ressourcen: ' . implode(', ', $resourceNames) . "\n"
            . ($rule !== null ? 'Wiederholung: ' . Planner::describeRule($rule) . "\n" : '')
            . ($count === 1 ? "Zeit:\n" : "Zeiten:\n") . implode("\n", $lines) . "\n"
            . ($skipped > 0 ? "\nHinweis: " . $skipped . ($skipped === 1 ? ' Buchung wurde nicht angelegt, weil die Ressource belegt war.' : ' Buchungen wurden nicht angelegt, weil die Ressource belegt war.') . "\n" : '')
            . "\nÄndern oder löschen können Sie " . ($count === 1 ? 'die Buchung' : 'die Buchungen') . " über diesen persönlichen Link:\n" . $editUrl . "\n\n"
            . "Bitte geben Sie den Link nicht weiter: Wer ihn kennt, kann die Buchungen ändern oder löschen.\n";
        return Mailer::send($email, 'Buchung bestätigt: ' . $purpose . ' (' . $unit . ')', $body);
    }

    /**
     * Hinweis an den Ersteller, dass ein Admin eine Buchung geändert (Ressource entfernt) oder gelöscht hat.
     *
     * @param array<string,mixed> $notice Eintrag aus Service::create/update (email, name, purpose, start, end, all_day, resources, deleted)
     * @return array{0:bool,1:string}
     */
    public static function adminNotice(array $notice, string $reason, string $adminName): array
    {
        $unit = Settings::get('unit_name');
        $when = Planner::describe((string)$notice['start'], (string)$notice['end'], (bool)$notice['all_day'], true);
        $count = (int)($notice['count'] ?? 1);
        $what = !empty($notice['deleted'])
            ? ($count > 1 ? 'Ihre ' . $count . " Buchungen (Serie) wurden gelöscht; die Buchung oben ist die erste davon.\n" : "Ihre Buchung wurde gelöscht.\n")
            : 'Für Ihre Buchung ' . (count($notice['resources']) === 1 ? 'wurde die Ressource ' : 'wurden die Ressourcen ') . implode(', ', $notice['resources']) . " entfernt.\n";
        $body = 'Hallo ' . ($notice['name'] !== '' ? $notice['name'] : 'zusammen') . ",\n\n"
            . 'ein Administrator von ' . $unit . " hat Ihre Buchung geändert.\n\n"
            . 'Buchung: ' . $notice['purpose'] . "\n"
            . 'Zeit: ' . $when . "\n"
            . $what
            . "\nBegründung: " . $reason . "\n"
            . "\nBei Fragen wenden Sie sich bitte an die Verantwortlichen der Einheit. Bei Bedarf können Sie eine Ressource neu buchen.\n";
        return Mailer::send((string)$notice['email'], 'Ihre Buchung wurde geändert: ' . $notice['purpose'] . ' (' . $unit . ')', $body);
    }

    /**
     * Hinweis an den Ersteller, dass die Buchung automatisch gelöscht wurde, weil der Divera-Termin dazu in Divera gelöscht wurde.
     *
     * @param array<string,mixed> $notice email, name, purpose, start, end, all_day, resources, divera_title
     * @return array{0:bool,1:string}
     */
    public static function diveraDeleted(array $notice): array
    {
        $unit = Settings::get('unit_name');
        $when = Planner::describe((string)$notice['start'], (string)$notice['end'], (bool)$notice['all_day'], true);
        $body = 'Hallo ' . ($notice['name'] !== '' ? $notice['name'] : 'zusammen') . ",\n\n"
            . 'Ihre Buchung bei ' . $unit . " wurde automatisch gelöscht.\n\n"
            . 'Buchung: ' . $notice['purpose'] . "\n"
            . 'Zeit: ' . $when . "\n"
            . (count($notice['resources']) > 0 ? 'Ressourcen: ' . implode(', ', $notice['resources']) . "\n" : '')
            . "\nGrund: Der zugehörige Divera-Termin" . (($notice['divera_title'] ?? '') !== '' ? ' „' . $notice['divera_title'] . '“' : '') . " wurde in Divera gelöscht.\n"
            . "\nBei Fragen wenden Sie sich bitte an die Verantwortlichen der Einheit. Bei Bedarf können Sie eine Ressource neu buchen.\n";
        return Mailer::send((string)$notice['email'], 'Ihre Buchung wurde gelöscht: ' . $notice['purpose'] . ' (' . $unit . ')', $body);
    }

    /** Hinweise an alle betroffenen Ersteller. @return int Anzahl nicht zugestellter Mails */
    public static function sendNotices(array $notices, string $reason, string $adminName): int
    {
        $failed = 0;
        $seen = [];
        foreach ($notices as $n) {
            $key = $n['email'] . '|' . $n['purpose'] . '|' . $n['start'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            [$ok] = self::adminNotice($n, $reason, $adminName);
            $failed += $ok ? 0 : 1;
        }
        return $failed;
    }
}
