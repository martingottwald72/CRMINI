<?php /* Zuständigkeit – nur sichtbar mit assign-Recht; Server prüft unabhängig. */ ?>
<?php if ($canAssign): ?>
<div class="form-row">
  <div class="field">
    <label for="owner_user_id">Verantwortlich</label>
    <select id="owner_user_id" name="owner_user_id">
      <option value="">– nicht zugewiesen –</option>
      <?php foreach ($members as $m): ?>
        <option value="<?= (int)$m['id'] ?>"<?= (string)($row['owner_user_id'] ?? $c->userId()) === (string)$m['id'] ? ' selected' : '' ?>><?= e($m['name'] ?: $m['email']) ?></option>
      <?php endforeach ?>
    </select>
  </div>
  <div class="field">
    <label for="team_id">Team</label>
    <select id="team_id" name="team_id">
      <option value="">– kein Team –</option>
      <?php foreach ($teams as $tm): ?>
        <option value="<?= (int)$tm['id'] ?>"<?= (string)($row['team_id'] ?? ($c->authz()->teamIds()[0] ?? '')) === (string)$tm['id'] ? ' selected' : '' ?>><?= e($tm['name']) ?></option>
      <?php endforeach ?>
    </select>
  </div>
</div>
<?php endif ?>
