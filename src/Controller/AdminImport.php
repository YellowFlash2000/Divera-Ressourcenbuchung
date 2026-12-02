<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Booking\CsvImport;
use App\Flash;
use App\Request;
use App\View;

defined('APP_ROOT') or exit;

/** CSV-Import: Datei hochladen, Vorschau, bestätigen, Bericht. Nur mit Admin-Anmeldung. */
final class AdminImport
{
    private const KEEP_SECONDS = 1800;

    public static function form(): void
    {
        View::render('admin/import', ['title' => 'CSV-Import', 'nav' => 'bookings', 'errors' => []]);
    }

    public static function template(): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="buchungen-vorlage.csv"');
        header('X-Content-Type-Options: nosniff');
        echo "\xEF\xBB\xBF" . CsvImport::TEMPLATE;
    }

    public static function preview(): void
    {
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
            $tooBig = in_array($file['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            View::render('admin/import', ['title' => 'CSV-Import', 'nav' => 'bookings', 'errors' => [$tooBig ? 'Die Datei ist zu groß (höchstens 1 MB).' : 'Bitte eine CSV-Datei auswählen.']], 422);
            return;
        }
        $size = (int)($file['size'] ?? 0);
        if ($size > CsvImport::MAX_BYTES) {
            View::render('admin/import', ['title' => 'CSV-Import', 'nav' => 'bookings', 'errors' => ['Die Datei ist zu groß (höchstens 1 MB).']], 422);
            return;
        }
        $content = (string)file_get_contents((string)$file['tmp_name'], false, null, 0, CsvImport::MAX_BYTES + 1);
        $parsed = CsvImport::parse($content);
        if ($parsed['fatal'] !== null) {
            View::render('admin/import', ['title' => 'CSV-Import', 'nav' => 'bookings', 'errors' => [$parsed['fatal']]], 422);
            return;
        }
        $name = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]/u', '_', basename((string)$file['name'])) ?? 'datei.csv', 0, 80);
        $_SESSION['import'] = ['file' => $name, 'rows' => $parsed['rows'], 'at' => time()];
        View::render('admin/import_preview', [
            'title' => 'Import prüfen', 'nav' => 'bookings', 'file' => $name, 'rows' => $parsed['rows'], 'counts' => self::counts($parsed['rows']),
        ]);
    }

    public static function run(): void
    {
        $admin = Auth::requireAdmin();
        $data = $_SESSION['import'] ?? null;
        if (!is_array($data) || time() - (int)($data['at'] ?? 0) > self::KEEP_SECONDS) {
            unset($_SESSION['import']);
            Flash::add('error', 'Die Vorschau ist abgelaufen oder wurde schon verarbeitet. Bitte die Datei erneut hochladen.');
            redirect(url('/admin/import'));
        }
        unset($_SESSION['import']);   // ein Import kann nicht zweimal ausgeführt werden
        $mode = Request::post('mode') === 'abort' ? 'abort' : 'skip';
        $res = \App\Booking\CsvImport::run($data['rows'], $mode, (int)$admin['id']);
        Audit::log('import', 'Datei ' . $data['file'] . ': ' . ($res['aborted'] ? 'abgebrochen wegen Konflikten (' . $res['conflicts'] . ')' : $res['created'] . ' Buchungen angelegt, ' . $res['conflicts'] . ' Konflikte, ' . $res['errors'] . ' Fehler, ' . $res['past'] . ' vergangen'));
        View::render('admin/import_result', ['title' => 'Importergebnis', 'nav' => 'bookings', 'res' => $res, 'file' => $data['file']]);
    }

    /** @param list<array<string,mixed>> $rows @return array<string,int> */
    private static function counts(array $rows): array
    {
        $c = ['ready' => 0, 'conflict' => 0, 'error' => 0, 'past' => 0];
        foreach ($rows as $r) {
            $c[$r['status']]++;
        }
        return $c;
    }
}
