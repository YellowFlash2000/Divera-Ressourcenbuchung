// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/* Ressourcenbuchung – kleine Hilfen für den Verwaltungsbereich (ohne Abhängigkeiten) */
(function () {
  'use strict';

  /* Menü auf schmalen Fenstern: <button data-nav-toggle aria-controls="menu">. Ohne JavaScript bleibt das Menü offen sichtbar. */
  document.documentElement.classList.add('js');
  (function () {
    var button = document.querySelector('[data-nav-toggle]');
    var menu = button ? document.getElementById(button.getAttribute('aria-controls')) : null;
    if (!button || !menu) { return; }
    function setOpen(open, returnFocus) {
      menu.classList.toggle('open', open);
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (!open && returnFocus) { button.focus(); }
    }
    button.addEventListener('click', function () { setOpen(button.getAttribute('aria-expanded') !== 'true', false); });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') { setOpen(false, true); }
    });
  })();

  /* Rückfrage vor Aktionen: <form data-confirm="Text"> */
  document.addEventListener('submit', function (event) {
    var form = event.target;
    var message = form && form.getAttribute ? form.getAttribute('data-confirm') : null;
    if (message && !window.confirm(message)) {
      event.preventDefault();
    }
  });

  /* Schreibgeschützte Felder (Links) beim Anklicken ganz markieren */
  document.addEventListener('focusin', function (event) {
    var el = event.target;
    if (el && el.tagName === 'INPUT' && el.readOnly && el.select) { el.select(); }
  });

  /* Kopieren: <button data-copy="id-des-elements"> kopiert dessen Text */
  function copyText(text, done) {
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); });
      return;
    }
    var area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.className = 'visually-hidden';
    document.body.appendChild(area);
    area.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    document.body.removeChild(area);
    done(ok);
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest ? event.target.closest('[data-copy]') : null;
    if (!button) { return; }
    var source = document.getElementById(button.getAttribute('data-copy'));
    if (!source) { return; }
    var original = button.getAttribute('data-label') || button.textContent;
    button.setAttribute('data-label', original);
    copyText((source.value !== undefined && source.tagName === 'INPUT' ? source.value : source.textContent).trim(), function (ok) {
      button.textContent = ok ? 'Kopiert' : 'Nicht möglich – bitte von Hand markieren';
      window.setTimeout(function () { button.textContent = original; }, 2500);
    });
  });

  /* Links-Seite: Ansicht, „Buchen möglich“ und „Divera-Termine ohne Buchung“ wählen die passende fertige Adresse */
  function applyUrlToggle(box) {
    var input = document.getElementById(box.getAttribute('data-url-toggle'));
    var row = box.closest ? box.closest('[data-url-group]') : null;
    if (!input || !row) { return; }
    var btn = row.querySelector('[data-btn]');
    var div = row.querySelector('[data-div]');
    var view = row.querySelector('[data-view]:checked');
    var key = 'b' + (btn && btn.checked ? 1 : 0) + 'd' + (div && div.checked ? 1 : 0) + 'v' + (view && view.value === 't' ? 't' : 'l');
    var url = input.getAttribute('data-' + key);
    if (url) { input.value = url; }
  }
  document.addEventListener('change', function (event) {
    var box = event.target;
    if (box && box.getAttribute && box.getAttribute('data-url-toggle')) { applyUrlToggle(box); }
  });
  Array.prototype.forEach.call(document.querySelectorAll('[data-url-toggle]'), applyUrlToggle);

  /* Buchungsformular: belegte Ressourcen ausgrauen (nur Anzeige, maßgeblich ist die Prüfung beim Speichern) */
  var form = document.querySelector('form[data-api]');
  if (form && window.fetch && window.URLSearchParams) {
    var api = form.getAttribute('data-api');
    var timer = null;
    var field = function (name) { return form.querySelector('[name="' + name + '"]:not([disabled])'); };
    var value = function (name) { var el = field(name); return el ? el.value : ''; };

    var refresh = function () {
      var allDay = field('all_day') && field('all_day').checked;
      var p = new URLSearchParams();
      ['start_date', 'start_time', 'end_date', 'end_time'].forEach(function (n) { p.set(n, value(n)); });
      if (allDay) { p.set('all_day', '1'); }
      fetch(api + (api.indexOf('?') > -1 ? '&' : '?') + p.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.busy) { return; }
          var busy = d.busy.map(Number);
          [].forEach.call(form.querySelectorAll('[data-res]'), function (label) {
            var isBusy = busy.indexOf(Number(label.getAttribute('data-res'))) > -1;
            label.classList.toggle('is-busy', isBusy);
            var text = label.querySelector('[data-busy-label]');
            if (text) { text.textContent = isBusy ? 'belegt' : ''; }
          });
        })
        .catch(function () { /* nur Komfort, Fehler ignorieren */ });
    };
    var schedule = function () { window.clearTimeout(timer); timer = window.setTimeout(refresh, 250); };

    var syncAllDay = function () {
      var box = field('all_day');
      var on = !!(box && box.checked);
      [].forEach.call(form.querySelectorAll('select[name$="_time"]'), function (sel) {
        var wrap = sel.closest('.field');
        if (wrap) { wrap.hidden = on; }
      });
    };

    [].forEach.call(form.querySelectorAll('[data-when]'), function (el) {
      el.addEventListener('change', function () {
        if (el.name === 'start_date') {
          var end = field('end_date');
          if (end && (end.value === '' || end.value < el.value)) { end.value = el.value; }
        }
        if (el.name === 'all_day') { syncAllDay(); }
        schedule();
      });
    });
    syncAllDay();

    /* Divera-Termin gewählt: Zweck und Zeit vorbelegen (änderbar), Wiederholung ausschalten */
    var divera = form.querySelector('select[data-divera]');
    if (divera) {
      divera.addEventListener('change', function () {
        var opt = divera.options[divera.selectedIndex];
        var rec = form.querySelector('#rec_type');
        if (!opt || !opt.value) { return; }
        var map = { purpose: 'purpose', 'start-date': 'start_date', 'start-time': 'start_time', 'end-date': 'end_date', 'end-time': 'end_time' };
        Object.keys(map).forEach(function (attr) {
          var el = form.querySelector('[name="' + map[attr] + '"]:not([type="hidden"])');
          var val = opt.getAttribute('data-' + attr);
          if (el && val !== null && val !== '') { el.value = val; }
        });
        var box = field('all_day');
        if (box) { box.checked = opt.getAttribute('data-all-day') === '1'; }
        if (rec) { rec.value = 'none'; rec.dispatchEvent(new Event('change', { bubbles: true })); }
        syncAllDay();
        schedule();
      });
    }
    refresh();
  }
  /* Einstellungen: Die Test-Schaltflächen (E-Mail, Divera) arbeiten mit den gespeicherten Werten. Gibt es ungespeicherte
     Änderungen, wird der Test angehalten und darauf hingewiesen. Ohne JavaScript bleibt nur der Hinweistext. */
  (function () {
    var form = document.querySelector('form[data-settings-form]');
    if (!form) { return; }
    var dirty = false;
    function mark() { dirty = true; }
    form.addEventListener('input', mark);
    form.addEventListener('change', mark);
    form.addEventListener('submit', function () { dirty = false; });
    Array.prototype.forEach.call(document.querySelectorAll('[data-test-button]'), function (button) {
      button.addEventListener('click', function (event) {
        var card = button.closest('.test-block');
        var msg = card ? card.querySelector('[data-unsaved-msg]') : null;
        if (!dirty) { if (msg) { msg.hidden = true; } return; }
        event.preventDefault();
        if (msg) {
          msg.hidden = false;
          msg.setAttribute('tabindex', '-1');
          msg.focus();
        }
      });
    });
    /* Der Hinweis verschwindet, sobald gespeichert wurde (die Seite lädt dann neu) – nichts weiter nötig. */
  })();
  /* Mehrfachauswahl von Divera-Terminen (Verwaltung → Buchung anlegen → Aus Divera-Terminen) */
  (function () {
    var form = document.querySelector('form[data-dv]');
    var list = form ? form.querySelector('[data-dv-list]') : null;
    if (!form || !list) { return; }
    var search = form.querySelector('[data-dv-search]');
    var all = form.querySelector('[data-dv-all]');
    var booked = form.querySelector('[data-dv-booked]');
    var count = form.querySelector('[data-dv-count]');
    var unit = form.querySelector('[data-dv-unit]');
    var submit = form.querySelector('[data-dv-submit]');
    var rows = [].slice.call(list.querySelectorAll('li'));
    function box(row) { return row.querySelector('input[type="checkbox"]'); }
    function checked() { return rows.filter(function (r) { return box(r).checked; }); }
    function visible() { return rows.filter(function (r) { return !r.hidden; }); }
    function refresh() {
      var n = checked().length;
      if (count) { count.textContent = String(n); }
      if (unit) { unit.textContent = n === 1 ? 'Termin' : 'Termine'; }
      if (submit) { submit.textContent = n === 1 ? '1 Buchung anlegen' : (n > 1 ? n + ' Buchungen anlegen' : 'Buchungen anlegen'); }
      var v = visible();
      if (all) { all.checked = v.length > 0 && v.every(function (r) { return box(r).checked; }); }
    }
    function filter() {
      var q = (search ? search.value : '').toLowerCase().trim();
      var showBooked = booked ? booked.checked : true;
      rows.forEach(function (r) {
        var hide = (!showBooked && r.hasAttribute('data-booked')) || (q !== '' && (r.getAttribute('data-text') || '').indexOf(q) === -1);
        r.hidden = hide;
        if (hide && !showBooked && r.hasAttribute('data-booked')) { box(r).checked = false; }
      });
      refresh();
    }
    if (booked) {
      booked.checked = rows.some(function (r) { return r.hasAttribute('data-booked') && box(r).checked; });
    }
    if (search) {
      search.addEventListener('input', filter);
      search.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
    }
    if (booked) { booked.addEventListener('change', filter); }
    if (all) {
      all.addEventListener('change', function () {
        visible().forEach(function (r) { box(r).checked = all.checked; });
        refresh();
      });
    }
    list.addEventListener('change', refresh);
    filter();
  })();

})();
