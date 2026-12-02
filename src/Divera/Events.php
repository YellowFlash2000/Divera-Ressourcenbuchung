<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Divera;

use App\Audit;
use App\Booking\BookingMail;
use App\Booking\Planner;
use App\Booking\Repository;
use App\Booking\Service;
use App\Crypto;
use App\Db;
use App\Settings;
use App\Time;

defined('APP_ROOT') or exit;

/**
 * Zwischenspeicher der Divera-Termine (Tabelle divera_events): Abruf, Speichern und Abfragen.
 *
 * Aktualisierung ohne Cronjob: Ist der Zwischenspeicher älter als die eingestellten Minuten, ruft eine Anfrage nach dem
 * Senden ihrer Antwort neu ab (refreshIfDue). Ein atomares UPDATE sorgt dafür, dass nur eine Anfrage gleichzeitig abruft.
 * Bei einem Fehler bleiben die letzten Daten stehen; der nächste Versuch folgt nach 2 Minuten.
 */
final class Events
{
    public const RETRY_SECONDS = 120;

    /** Ist die Anbindung eingeschaltet und vollständig eingerichtet? */
    public static function enabled(): bool
    {
        return Settings::bool('divera_enabled') && Settings::get('divera_key') !== '' && Client::validHost(Settings::get('divera_host'));
    }

    public static function key(): string
    {
        return Crypto::decrypt(Settings::get('divera_key'), null, 'divera-key');
    }

    /**
     * Ruft Divera ab und ersetzt den Zwischenspeicher. Bei einem Fehler bleiben die alten Daten stehen.
     *
     * @param ?callable $transport nur für Tests (siehe Client::fetch)
     * @return array{ok:bool,error:string,count:int,stats:array<string,int>,status:int}
     */
    public static function refresh(?callable $transport = null, ?int $now = null): array
    {
        $nowStr = gmdate('Y-m-d H:i:s', $now ?? time());
        $key = self::key();
        if ($key === '') {
            $res = ['ok' => false, 'error' => 'Der gespeicherte Zugangsschlüssel kann nicht gelesen werden. Bitte neu eintragen.', 'status' => 0, 'events' => [], 'stats' => []];
        } else {
            $res = Client::fetch(Settings::get('divera_host'), $key, Settings::bool('divera_show_text'), $transport);
        }
        Settings::set('divera_last_fetch', $nowStr);
        if (!$res['ok']) {
            Settings::set('divera_last_error', mb_substr($res['error'], 0, 300));
            return ['ok' => false, 'error' => $res['error'], 'count' => (int)Settings::get('divera_last_count'), 'stats' => $res['stats'], 'status' => $res['status']];
        }
        try {
            $removed = self::store($res['events'], $nowStr, $now ?? time());
        } catch (\Throwable $e) {
            error_log('Divera: Speichern fehlgeschlagen: ' . $e->getMessage());
            Settings::set('divera_last_error', 'Die Termine konnten nicht gespeichert werden (siehe Server-Protokoll).');
            return ['ok' => false, 'error' => 'Die Termine konnten nicht gespeichert werden.', 'count' => 0, 'stats' => $res['stats'], 'status' => $res['status']];
        }
        Settings::set('divera_last_ok', $nowStr);
        Settings::set('divera_last_error', '');
        Settings::set('divera_last_count', (string)count($res['events']));
        try {
            self::applyRemovals($removed, count($res['events']), $nowStr);
        } catch (\Throwable $e) {
            error_log('Divera: Löschung entfallener Termine fehlgeschlagen: ' . $e->getMessage());
        }
        return ['ok' => true, 'error' => '', 'count' => count($res['events']), 'stats' => $res['stats'], 'status' => $res['status']];
    }

    /**
     * Ruft ab, wenn der Zwischenspeicher veraltet ist und niemand anderes gerade abruft.
     *
     * @return ?array{ok:bool,error:string,count:int,stats:array<string,int>,status:int} null, wenn nichts zu tun war
     */
    public static function refreshIfDue(?callable $transport = null, ?int $now = null): ?array
    {
        if (!self::enabled()) {
            return null;
        }
        $now ??= time();
        $interval = Settings::get('divera_last_error') === ''
            ? max(1, Settings::int('divera_cache_minutes')) * 60
            : self::RETRY_SECONDS;
        $threshold = gmdate('Y-m-d H:i:s', $now - $interval);
        $last = Settings::get('divera_last_fetch');
        if ($last !== '' && $last > $threshold) {
            return null;
        }
        if (Db::value('SELECT 1 FROM settings WHERE skey = ?', ['divera_last_fetch']) === null) {
            try {
                Db::run('INSERT INTO settings (skey, svalue) VALUES (?, ?)', ['divera_last_fetch', '']);
            } catch (\PDOException) {
                // gleichzeitig angelegt
            }
        }
        // Atomar: nur ein Aufruf bekommt die Zeile geändert und ruft ab.
        if (Db::run('UPDATE settings SET svalue = ? WHERE skey = ? AND svalue <= ?', [gmdate('Y-m-d H:i:s', $now), 'divera_last_fetch', $threshold]) !== 1) {
            Settings::flush();
            return null;
        }
        Settings::flush();
        return self::refresh($transport, $now);
    }

    /**
     * Ersetzt den Zwischenspeicher durch die Termine aus Divera (Termine, die fehlen, werden entfernt).
     *
     * @param list<array<string,mixed>> $events
     * @return array{ids:list<int>,previous:int} Nummern der Termine, die vorher noch nicht beendet waren und jetzt fehlen,
     *                                           und die Zahl der vorher gespeicherten, noch nicht beendeten Termine
     */
    public static function store(array $events, string $now, ?int $nowTs = null): array
    {
        $nowStr = gmdate('Y-m-d H:i:s', $nowTs ?? time());
        return Db::transaction(static function () use ($events, $now, $nowStr): array {
            $existing = [];
            $upcoming = [];
            foreach (Db::all('SELECT divera_id, ends_at FROM divera_events') as $r) {
                $existing[(int)$r['divera_id']] = true;
                if ((string)$r['ends_at'] > $nowStr) {
                    $upcoming[(int)$r['divera_id']] = true;
                }
            }
            $seen = [];
            foreach ($events as $e) {
                $id = (int)$e['id'];
                $seen[$id] = true;
                $params = [$e['title'], $e['description'], $e['address'], $e['starts_at'], $e['ends_at'], (int)$e['all_day'], $now];
                if (isset($existing[$id])) {
                    Db::run('UPDATE divera_events SET title = ?, description = ?, address = ?, starts_at = ?, ends_at = ?, all_day = ?, fetched_at = ? WHERE divera_id = ?', [...$params, $id]);
                } else {
                    Db::run('INSERT INTO divera_events (title, description, address, starts_at, ends_at, all_day, fetched_at, divera_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$params, $id]);
                }
            }
            $removed = [];
            foreach (array_keys($existing) as $id) {
                if (!isset($seen[$id])) {
                    Db::run('DELETE FROM divera_events WHERE divera_id = ?', [$id]);
                    if (isset($upcoming[$id])) {
                        $removed[] = $id;
                    }
                }
            }
            return ['ids' => $removed, 'previous' => count($upcoming)];
        });
    }

    /**
     * Löscht (wenn eingestellt) die noch nicht begonnenen Buchungen zu Divera-Terminen, die aus Divera verschwunden sind,
     * und informiert die Ersteller per E-Mail. Aus Vorsicht passiert nichts, wenn die Antwort leer war oder auf einmal
     * sehr viele Termine fehlen (z. B. wegen geänderter Rechte des Divera-Benutzers); dann steht ein Eintrag im Protokoll.
     *
     * @param array{ids:list<int>,previous:int} $removed
     * @return int Anzahl gelöschter Buchungen
     */
    public static function applyRemovals(array $removed, int $receivedCount, string $now): int
    {
        if ($removed['ids'] === [] || Settings::get('divera_on_delete') !== 'delete') {
            return 0;
        }
        $n = count($removed['ids']);
        if ($receivedCount === 0 || ($n >= 5 && $n * 2 > $removed['previous'])) {
            Audit::log('divera_loeschung_gestoppt', $n . ' Divera-Termine fehlen plötzlich in der Antwort'
                . ($receivedCount === 0 ? ' (die Antwort war leer)' : ' (mehr als die Hälfte der kommenden Termine)')
                . '; es wurden keine Buchungen automatisch gelöscht.', Audit::system());
            return 0;
        }
        $deleted = 0;
        foreach ($removed['ids'] as $divId) {
            $rows = Db::all('SELECT id FROM bookings WHERE divera_event_id = ? AND starts_at > ? ORDER BY id', [$divId, $now]);
            foreach ($rows as $row) {
                $b = Repository::find((int)$row['id']);
                if ($b === null) {
                    continue;
                }
                Service::delete((int)$b['id']);
                $deleted++;
                $names = array_map(static fn(array $r): string => (string)$r['name'], $b['resources']);
                $mailInfo = 'Ersteller ohne E-Mail-Adresse';
                if (!empty($b['contact_email'])) {
                    [$ok] = BookingMail::diveraDeleted([
                        'email' => (string)$b['contact_email'], 'name' => (string)($b['contact_name'] ?? ''), 'purpose' => (string)$b['purpose'],
                        'start' => (string)$b['starts_at'], 'end' => (string)$b['ends_at'], 'all_day' => (int)$b['all_day'] === 1,
                        'resources' => $names, 'divera_title' => (string)($b['divera_title'] ?? ''),
                    ]);
                    $mailInfo = $ok ? 'Ersteller per E-Mail informiert' : 'Hinweis-Mail an den Ersteller nicht zustellbar';
                }
                Audit::log('termin_divera_geloescht', $b['purpose'] . ', ' . Planner::describe((string)$b['starts_at'], (string)$b['ends_at'], (int)$b['all_day'] === 1, true)
                    . ' (' . implode(', ', $names) . '); Divera-Termin Nr. ' . $divId . ' wurde in Divera gelöscht; ' . $mailInfo, Audit::system());
            }
        }
        return $deleted;
    }

    /** Löscht Divera-Termine, die schon lange vorbei sind (Teil der täglichen Wartung). */
    public static function cleanup(int $now, int $retentionDays): int
    {
        return Db::run('DELETE FROM divera_events WHERE ends_at < ?', [gmdate('Y-m-d H:i:s', $now - max(1, $retentionDays) * 86400)]);
    }

    // ---- Abfragen -----------------------------------------------------------------------------------------

    /**
     * Laufende und künftige Divera-Termine, für die es keine Ressourcenbuchung gibt (so erscheint nichts doppelt).
     *
     * @return list<array<string,mixed>> in der Form der Buchungen, mit divera = true und ohne Ressourcen
     */
    public static function upcomingUnbooked(string $now, ?string $before, ?int $limit = 500, int $offset = 0): array
    {
        $where = 'e.ends_at > ?' . ($before !== null ? ' AND e.starts_at < ?' : '')
            . ' AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.divera_event_id = e.divera_id)';
        $rows = Db::all(
            'SELECT e.divera_id, e.title, e.description, e.address, e.starts_at, e.ends_at, e.all_day FROM divera_events e WHERE ' . $where
            . ' ORDER BY e.starts_at, e.divera_id' . ($limit !== null ? ' LIMIT ' . (int)$limit . ' OFFSET ' . (int)$offset : ''),
            $before !== null ? [$now, $before] : [$now]
        );
        return array_map(static fn(array $r): array => [
            'id' => 'd' . $r['divera_id'], 'divera' => true, 'divera_id' => (int)$r['divera_id'], 'series_id' => 0,
            'purpose' => $r['title'], 'description' => $r['description'], 'address' => $r['address'],
            'starts_at' => $r['starts_at'], 'ends_at' => $r['ends_at'], 'all_day' => (int)$r['all_day'], 'resources' => [], 'divera_title' => null,
        ], $rows);
    }

    public static function countUnbooked(string $now, ?string $before): int
    {
        $where = 'e.ends_at > ?' . ($before !== null ? ' AND e.starts_at < ?' : '')
            . ' AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.divera_event_id = e.divera_id)';
        return (int)Db::value('SELECT COUNT(*) FROM divera_events e WHERE ' . $where, $before !== null ? [$now, $before] : [$now]);
    }

    /** @return list<array<string,mixed>> künftige Termine zur Auswahl im Buchungsformular (auch solche mit Buchungen) */
    public static function selectable(string $now, string $before, int $limit = 200): array
    {
        return Db::all(
            'SELECT divera_id, title, address, starts_at, ends_at, all_day FROM divera_events WHERE ends_at > ? AND starts_at < ? ORDER BY starts_at, divera_id LIMIT ' . (int)$limit,
            [$now, $before]
        );
    }

    /**
     * Laufende und künftige Divera-Termine zur Mehrfachauswahl im Verwaltungsbereich, mit der Zahl vorhandener Buchungen.
     *
     * @return list<array<string,mixed>>
     */
    public static function adminChoices(string $now, int $limit = 1000): array
    {
        return Db::all(
            'SELECT e.divera_id, e.title, e.address, e.starts_at, e.ends_at, e.all_day, '
            . '(SELECT COUNT(*) FROM bookings b WHERE b.divera_event_id = e.divera_id) AS booked '
            . 'FROM divera_events e WHERE e.ends_at > ? ORDER BY e.starts_at, e.divera_id LIMIT ' . (int)$limit,
            [$now]
        );
    }

    /** @return ?array<string,mixed> */
    public static function find(int $id): ?array
    {
        return Db::one('SELECT divera_id, title, description, address, starts_at, ends_at, all_day FROM divera_events WHERE divera_id = ?', [$id]);
    }

    public static function countStored(): int
    {
        return (int)Db::value('SELECT COUNT(*) FROM divera_events');
    }

    /**
     * Mischt Buchungen und Divera-Termine nach Beginn.
     *
     * @param list<array<string,mixed>> $bookings
     * @param list<array<string,mixed>> $divera
     * @return list<array<string,mixed>>
     */
    public static function merge(array $bookings, array $divera): array
    {
        $all = array_merge($bookings, $divera);
        usort($all, static fn(array $a, array $b): int => [$a['starts_at'], (string)$a['id']] <=> [$b['starts_at'], (string)$b['id']]);
        return $all;
    }

    /**
     * Formularwerte für eine Buchung zu diesem Divera-Termin: Zweck und Zeit (Raster von 30 Minuten: Beginn abgerundet,
     * Ende aufgerundet), in Ortszeit.
     *
     * @param array<string,mixed> $e
     * @return array{purpose:string,start_date:string,start_time:string,end_date:string,end_time:string,all_day:string}
     */
    public static function formValues(array $e): array
    {
        $start = Time::toLocal((string)$e['starts_at']);
        $end = Time::toLocal((string)$e['ends_at']);
        if ($start === null || $end === null) {
            return ['purpose' => (string)$e['title'], 'start_date' => '', 'start_time' => '19:00', 'end_date' => '', 'end_time' => '21:00', 'all_day' => '0'];
        }
        if ((int)$e['all_day'] === 1) {
            $last = $end->modify('-1 second');
            if ($last < $start) {
                $last = $start;
            }
            return ['purpose' => (string)$e['title'], 'start_date' => $start->format('Y-m-d'), 'start_time' => '', 'end_date' => $last->format('Y-m-d'), 'end_time' => '', 'all_day' => '1'];
        }
        $start = $start->setTime((int)$start->format('H'), (int)$start->format('i') >= 30 ? 30 : 0);
        $m = (int)$end->format('i');
        $end = $end->setTime((int)$end->format('H'), $m === 0 ? 0 : ($m <= 30 ? 30 : 60));   // 60 rollt in die nächste Stunde
        if ($end <= $start) {
            $end = $start->modify('+30 minutes');
        }
        return ['purpose' => (string)$e['title'], 'start_date' => $start->format('Y-m-d'), 'start_time' => $start->format('H:i'), 'end_date' => $end->format('Y-m-d'), 'end_time' => $end->format('H:i'), 'all_day' => '0'];
    }

    /** Zustand für Einstellungs- und Systemseite. @return array<string,mixed> */
    public static function status(): array
    {
        return [
            'enabled' => Settings::bool('divera_enabled'),
            'ready'   => self::enabled(),
            'host'    => Settings::get('divera_host'),
            'hasKey'  => Settings::get('divera_key') !== '',
            'lastOk'  => Settings::get('divera_last_ok'),
            'lastTry' => Settings::get('divera_last_fetch'),
            'error'   => Settings::get('divera_last_error'),
            'stored'  => self::countStored(),
        ];
    }
}
