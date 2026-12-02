<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
declare(strict_types=1);

namespace App;

defined('APP_ROOT') or exit;

/** E-Mails rund um die Admin-Konten: Einladung neuer Benutzer und Link zum Vergeben eines Passworts. */
final class AccountMail
{
    public const RESET_MINUTES = 60;
    public const INVITE_DAYS = 7;

    /** Legt einen Einmal-Link zum Vergeben eines Passworts an und liefert den Token (nur der Hash wird gespeichert). */
    public static function issueToken(int $userId, int $minutes = self::RESET_MINUTES): string
    {
        $token = Security::token(32);
        Db::run('DELETE FROM password_resets WHERE user_id = ? OR expires_at < ?', [$userId, Time::nowUtc()]);
        Db::run(
            'INSERT INTO password_resets (token_hash, user_id, expires_at, created_at) VALUES (?, ?, ?, ?)',
            [hash('sha256', $token), $userId, gmdate('Y-m-d H:i:s', time() + $minutes * 60), Time::nowUtc()]
        );
        return $token;
    }

    /**
     * Einladung mit Link zum Festlegen des Passworts (7 Tage gültig, einmalig verwendbar).
     *
     * @return array{0:bool,1:string,2:string} [Erfolg, Meldung, Link] – der Link dient nur der Anzeige für den Admin, falls die Mail nicht ankommt
     */
    public static function sendInvitation(array $user): array
    {
        $unit = Settings::get('unit_name');
        $link = absUrl('/admin/passwort-neu/' . self::issueToken((int)$user['id'], self::INVITE_DAYS * 1440));
        [$ok, $info] = Mailer::send(
            (string)$user['email'],
            'Ihr Zugang zur Ressourcenbuchung (' . $unit . ')',
            'Hallo ' . $user['display_name'] . ",\n\n"
            . 'für ' . $unit . " wurde ein Zugang zur Ressourcenverwaltung für Sie eingerichtet.\n\n"
            . "Über diesen Link legen Sie Ihr Passwort fest:\n\n" . $link . "\n\n"
            . 'Der Link ist ' . self::INVITE_DAYS . " Tage gültig und kann nur einmal verwendet werden. "
            . "Danach melden Sie sich mit dieser E-Mail-Adresse an: " . $user['email'] . "\n"
            . 'Anmeldeseite: ' . absUrl('/admin/login') . "\n\n"
            . "Ist der Link abgelaufen, wählen Sie auf der Anmeldeseite „Passwort vergessen“.\n"
            . "Falls Sie diesen Zugang nicht erwartet haben, können Sie diese Nachricht ignorieren.\n"
        );
        return [$ok, $info, $link];
    }

    /** @return array{0:bool,1:string,2:string} [Erfolg, Meldung, Link]; der Link wird nur Admins gezeigt, nie bei „Passwort vergessen“ */
    public static function sendResetLink(array $user): array
    {
        $unit = Settings::get('unit_name');
        $link = absUrl('/admin/passwort-neu/' . self::issueToken((int)$user['id']));
        [$ok, $info] = Mailer::send(
            (string)$user['email'],
            'Passwort für die Ressourcenbuchung festlegen (' . $unit . ')',
            'Hallo ' . $user['display_name'] . ",\n\n"
            . "über diesen Link können Sie ein neues Passwort für die Ressourcenverwaltung von " . $unit . " festlegen:\n\n"
            . $link . "\n\n"
            . 'Der Link ist ' . self::RESET_MINUTES . " Minuten gültig und kann nur einmal verwendet werden.\n"
            . "Falls Sie kein neues Passwort angefordert haben, können Sie diese Nachricht ignorieren; Ihr bisheriges Passwort bleibt dann gültig.\n"
        );
        return [$ok, $info, $link];
    }
}
