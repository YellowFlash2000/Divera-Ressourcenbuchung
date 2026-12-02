<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (C) 2026 Henning Peters und Mitwirkende
/**
 * Auswahl der Ressourcen (Gruppen Räume/Fahrzeuge).
 *
 * @var list<array<string,mixed>> $resources buchbare Ressourcen
 * @var array<string,mixed> $v                Formularwerte (Schlüssel resources)
 * @var list<int> $busy                       im Zeitraum belegte Ressourcen (nur zur Anzeige)
 * @var ?string $resourceHint                 eigener Hinweistext (sonst der Standardtext)
 */
defined('APP_ROOT') or exit;

$busy ??= [];
$resourceHint ??= null;
?>
<fieldset class="field" id="resource-fieldset">
  <legend>Ressourcen</legend>
<?php
$groups = ['raum' => 'Räume', 'fahrzeug' => 'Fahrzeuge'];
foreach ($groups as $kind => $label):
    $list = array_values(array_filter($resources, static fn(array $r): bool => $r['kind'] === $kind));
    if ($list === []) { continue; } ?>
  <h3 class="group-title"><?= h($label) ?></h3>
  <div class="res-grid">
<?php foreach ($list as $r):
    $isBusy = in_array((int)$r['id'], $busy, true);
    $checked = in_array((int)$r['id'], array_map('intval', (array)$v['resources']), true); ?>
    <label class="res-option<?= $isBusy ? ' is-busy' : '' ?>" data-res="<?= (int)$r['id'] ?>">
      <input type="checkbox" name="resources[]" value="<?= (int)$r['id'] ?>"<?= $checked ? ' checked' : '' ?>>
      <span class="res-card"><?= icon((string)$r['icon']) ?><span class="res-name"><?= h($r['name']) ?></span><span class="res-busy" data-busy-label><?= $isBusy ? 'belegt' : '' ?></span></span>
    </label>
<?php endforeach; ?>
  </div>
<?php endforeach; ?>
  <p class="hint"><?= h($resourceHint ?? 'Mehrere Ressourcen sind möglich. Ist eine davon im Zeitraum belegt, wird nichts gebucht. „belegt“ zeigt den Stand beim Laden bzw. Ändern des Zeitraums, maßgeblich ist die Prüfung beim Speichern.') ?></p>
</fieldset>
