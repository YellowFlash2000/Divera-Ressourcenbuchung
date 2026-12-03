<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Db;
use App\Time;
use App\View;

defined('APP_ROOT') or exit;

final class AuditPage
{
    public static function index(): void
    {
        $f = Audit::filterFrom($_GET);
        [$cond, $params] = Audit::where($f);
        // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string (SQL-Bedingung stammt aus Audit::where() (feste Teile mit Platzhaltern), Werte als Parameter.)
        $total = (int)Db::value('SELECT COUNT(*) FROM audit_log WHERE ' . $cond, $params);
        $pages = max(1, (int)ceil($total / Audit::PER_PAGE));
        $page = min($pages, max(1, is_string($_GET['seite'] ?? null) ? (int)$_GET['seite'] : 1));
        $entries = Db::all(
            // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string (SQL-Bedingung stammt aus Audit::where() (feste Teile mit Platzhaltern), Werte als Parameter; LIMIT/OFFSET sind Zahlen.)
            'SELECT created_at, actor, action, details FROM audit_log WHERE ' . $cond
            . ' ORDER BY id DESC LIMIT ' . Audit::PER_PAGE . ' OFFSET ' . (($page - 1) * Audit::PER_PAGE),
            $params
        );
        View::render('admin/audit', [
            'title'   => 'Protokoll',
            'nav'     => 'audit',
            'entries' => $entries,
            'f'       => $f,
            'page'    => $page,
            'pages'   => $pages,
            'total'   => $total,
            'months'  => \App\Settings::int('audit_retention_months'),
        ]);
    }

    /** CSV-Datei mit den gefilterten Einträgen (Semikolon, UTF-8 mit Kennzeichen für Excel). Der Export wird selbst protokolliert. */
    public static function export(): void
    {
        $f = Audit::filterFrom($_GET);
        [$cond, $params] = Audit::where($f);
        // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string (SQL-Bedingung stammt aus Audit::where() (feste Teile mit Platzhaltern), Werte als Parameter.)
        $total = (int)Db::value('SELECT COUNT(*) FROM audit_log WHERE ' . $cond, $params);
        $rows = Db::all(
            // nosemgrep: php.lang.security.injection.tainted-sql-string.tainted-sql-string (SQL-Bedingung stammt aus Audit::where() (feste Teile mit Platzhaltern), Werte als Parameter; LIMIT ist eine Konstante.)
            'SELECT created_at, actor, action, details FROM audit_log WHERE ' . $cond . ' ORDER BY id DESC LIMIT ' . Audit::EXPORT_MAX,
            $params
        );
        $active = array_filter($f, static fn(string $v): bool => $v !== '');
        \App\Audit::log('protokoll_exportiert', count($rows) . ' von ' . $total . ' Einträgen' . ($active ? '; Filter: ' . http_build_query($active, '', ', ') : ''));

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="protokoll-' . gmdate('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Zeit (Ortszeit)', 'Benutzer', 'Aktion', 'Einzelheiten'], ';', '"', '', "\r\n");
        foreach ($rows as $e) {
            fputcsv($out, [
                Time::fmt($e['created_at'], 'd.m.Y H:i:s'),
                Audit::csvCell((string)$e['actor']),
                Audit::csvCell(Audit::LABELS[$e['action']] ?? (string)$e['action']),
                Audit::csvCell((string)($e['details'] ?? '')),
            ], ';', '"', '', "\r\n");
        }
        if ($total > count($rows)) {
            fputcsv($out, ['', '', 'Hinweis', 'Die Datei enthält nur die neuesten ' . Audit::EXPORT_MAX . ' von ' . $total . ' Einträgen. Bitte den Zeitraum einschränken.'], ';', '"', '', "\r\n");
        }
        fclose($out);
        exit;
    }
}
