<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App\Controller;

use App\Audit;
use App\Auth;
use App\Db;
use App\Flash;
use App\Icons;
use App\Request;
use App\Time;
use App\Validate;
use App\View;

defined('APP_ROOT') or exit;

final class Resources
{
    public static function index(): void
    {
        $rows = Db::all(
            'SELECT r.id, r.name, r.kind, r.short_code, r.icon, r.description, r.sort_order, r.active,
                    (SELECT COUNT(*) FROM booking_resources br WHERE br.resource_id = r.id) AS uses
             FROM resources r ORDER BY CASE r.kind WHEN \'raum\' THEN 0 ELSE 1 END, r.sort_order, r.name'
        );
        View::render('admin/resources', ['title' => 'Ressourcen', 'nav' => 'resources', 'resources' => $rows]);
    }

    public static function createForm(): void
    {
        $max = (int)Db::value('SELECT MAX(sort_order) FROM resources');
        self::form(['id' => null, 'name' => '', 'kind' => 'fahrzeug', 'short_code' => '', 'icon' => 'lf',
            'description' => '', 'sort_order' => $max + 10, 'active' => 1], [], 200);
    }

    public static function create(): void
    {
        [$data, $errors] = self::readInput(null);
        if ($errors) {
            self::form($data + ['id' => null], $errors, 422);
            return;
        }
        Db::insert(
            'INSERT INTO resources (name, kind, short_code, icon, description, sort_order, active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$data['name'], $data['kind'], $data['short_code'], $data['icon'], $data['description'], $data['sort_order'], $data['active'], Time::nowUtc()]
        );
        Audit::log('ressource_angelegt', 'Ressource: ' . $data['name']);
        Flash::add('ok', 'Die Ressource „' . $data['name'] . '“ wurde angelegt.');
        redirect(url('/admin/ressourcen'));
    }

    public static function editForm(int $id): void
    {
        $row = self::find($id);
        $row['uses'] = (int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE resource_id = ?', [$id]);
        self::form($row, [], 200);
    }

    public static function update(int $id): void
    {
        $row = self::find($id);
        [$data, $errors] = self::readInput($id);
        if ($errors) {
            $data['uses'] = (int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE resource_id = ?', [$id]);
            self::form($data + ['id' => $id], $errors, 422);
            return;
        }
        Db::run(
            'UPDATE resources SET name = ?, kind = ?, short_code = ?, icon = ?, description = ?, sort_order = ?, active = ? WHERE id = ?',
            [$data['name'], $data['kind'], $data['short_code'], $data['icon'], $data['description'], $data['sort_order'], $data['active'], $id]
        );
        $fmt = static fn(array $r): array => [
            'Name' => (string)$r['name'], 'Art' => (string)$r['kind'], 'Kürzel' => (string)$r['short_code'], 'Symbol' => (string)$r['icon'],
            'Beschreibung' => (string)$r['description'], 'Reihenfolge' => (string)$r['sort_order'], 'Status' => (int)$r['active'] === 1 ? 'aktiv' : 'inaktiv',
        ];
        $changes = Audit::diff($fmt($row), $fmt($data));
        Audit::log('ressource_geaendert', 'Ressource: ' . $row['name'] . ($changes !== '' ? ' – ' . $changes : ' – keine Änderung'));
        Flash::add('ok', 'Die Ressource „' . $data['name'] . '“ wurde gespeichert.');
        redirect(url('/admin/ressourcen'));
    }

    public static function delete(int $id): void
    {
        $row = self::find($id);

        if ((int)Db::value('SELECT COUNT(*) FROM booking_resources WHERE resource_id = ?', [$id]) > 0) {
            Flash::add('error', 'Die Ressource „' . $row['name'] . '“ wird in Buchungen verwendet und kann nicht gelöscht werden. Bitte deaktivieren.');
            redirect(url('/admin/ressourcen/' . $id));
        }
        try {
            Db::run('DELETE FROM resources WHERE id = ?', [$id]);
        } catch (\PDOException) {
            Flash::add('error', 'Die Ressource wird verwendet und kann nicht gelöscht werden. Bitte deaktivieren.');
            redirect(url('/admin/ressourcen/' . $id));
        }
        Audit::log('ressource_geloescht', 'Ressource: ' . $row['name']);
        Flash::add('ok', 'Die Ressource „' . $row['name'] . '“ wurde gelöscht.');
        redirect(url('/admin/ressourcen'));
    }

    /** @return array<string,mixed> */
    private static function find(int $id): array
    {
        $row = Db::one('SELECT * FROM resources WHERE id = ?', [$id]);
        if ($row === null) {
            Flash::add('error', 'Ressource nicht gefunden.');
            redirect(url('/admin/ressourcen'));
        }
        return $row;
    }

    private static function form(array $resource, array $errors, int $status): void
    {
        View::render('admin/resource_form', [
            'title'    => $resource['id'] === null ? 'Ressource anlegen' : 'Ressource bearbeiten',
            'nav'      => 'resources',
            'resource' => $resource,
            'errors'   => $errors,
            'icons'    => Icons::all(),
        ], $status);
    }

    /**
     * Liest und prüft das Formular.
     *
     * @return array{0: array<string,mixed>, 1: list<string>}
     */
    private static function readInput(?int $id): array
    {
        [$name, $e1] = Validate::resourceName(Request::post('name'));
        [$code, $e2] = Validate::shortCode(Request::post('short_code'));
        $errors = array_values(array_filter([$e1, $e2]));

        $kind = Request::post('kind');
        if (!in_array($kind, ['raum', 'fahrzeug'], true)) {
            $errors[] = 'Bitte einen Typ (Raum oder Fahrzeug) wählen.';
            $kind = 'fahrzeug';
        }
        $icon = Request::post('icon');
        if (!Icons::exists($icon)) {
            $errors[] = 'Bitte ein Symbol aus der Liste wählen.';
            $icon = 'sonstiges';
        }
        $description = Validate::collapse(Request::post('description'));
        if (mb_strlen($description) > 255) {
            $errors[] = 'Die Beschreibung darf höchstens 255 Zeichen lang sein.';
        }
        $sortRaw = trim(Request::post('sort_order'));
        $sort = 0;
        if (!preg_match('/^-?\d{1,4}$/', $sortRaw)) {
            $errors[] = 'Die Reihenfolge muss eine ganze Zahl sein.';
        } else {
            $sort = (int)$sortRaw;
        }

        // Name und Kürzel müssen über alle Ressourcen hinweg eindeutig sein (Groß-/Kleinschreibung egal).
        if ($e1 === null || $e2 === null) {
            $taken = [];
            foreach (Db::all('SELECT id, name, short_code FROM resources') as $r) {
                if ($id !== null && (int)$r['id'] === $id) {
                    continue;
                }
                $taken[mb_strtolower((string)$r['name'])] = true;
                if ($r['short_code'] !== null && $r['short_code'] !== '') {
                    $taken[mb_strtolower((string)$r['short_code'])] = true;
                }
            }
            if ($e1 === null && isset($taken[mb_strtolower($name)])) {
                $errors[] = 'Der Name „' . $name . '“ wird bereits als Name oder Kürzel einer anderen Ressource verwendet.';
            }
            if ($e2 === null && $code !== null && isset($taken[mb_strtolower($code)])) {
                $errors[] = 'Das Kürzel „' . $code . '“ wird bereits als Name oder Kürzel einer anderen Ressource verwendet.';
            }
        }

        $data = [
            'name'        => $name,
            'kind'        => $kind,
            'short_code'  => $code,
            'icon'        => $icon,
            'description' => $description === '' ? null : $description,
            'sort_order'  => $sort,
            'active'      => Request::post('active') === '1' ? 1 : 0,
        ];
        return [$data, $errors];
    }
}
