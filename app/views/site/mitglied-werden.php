<?php
$old = fn(string $name) => e(post($name, 5000));
$bad = fn(string $name) => isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="fehler"' : '';
?>
    <header class="page-head plain">
      <div class="container">
        <h1>Mitglied werden</h1>
        <p>Füllen Sie den Antrag aus. Danach melden wir uns, um Ihre Aufnahme zu bestätigen.</p>
      </div>
    </header>

    <div class="container spread">
      <section aria-labelledby="kurz">
        <h2 id="kurz">Gut zu wissen</h2>
        <dl class="facts">
          <div><dt>Einzelmitglied</dt><dd>30 € im Jahr</dd></div>
          <div><dt>In Ausbildung oder Studium</dt><dd>Frei, mit Bescheinigung</dd></div>
          <div><dt>Korporatives Mitglied</dt><dd>75 € im Jahr</dd></div>
        </dl>
        <div class="references"><a href="{{root}}assets/satzung.pdf">Satzung (PDF, 78 KB)</a><a href="{{root}}mitgliedschaft/">Alles zur Mitgliedschaft</a></div>
      </section>
      <section aria-labelledby="antrag">
        <h2 id="antrag">Ihr Antrag</h2>
<?php if ($sent): ?>
        <div class="form-done" role="status"><h3>Vielen Dank für Ihren Antrag</h3><p>Er ist bei uns angekommen. Über die Aufnahme entscheidet der Vorstand. Danach melden wir uns bei Ihnen.</p></div>
<?php else: ?>
<?php if ($errors): ?>
        <div class="form-error" id="fehler" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif ?>
        <form class="form" method="post">
          <?= trap() ?>
          <label>Status
            <select name="type" required<?= $bad('type') ?>>
              <option value="">Bitte wählen</option>
<?php foreach (['einzel' => 'Einzelmitglied (30 Euro)', 'ausbildung' => 'In Ausbildung oder Studium (frei)', 'korporativ' => 'Korporatives Mitglied (75 Euro)'] as $key => $label): ?>
              <option value="<?= $key ?>"<?= post('type') === $key ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach ?>
            </select>
          </label>
          <div class="pair">
            <label>Vorname<input name="first_name" autocomplete="given-name" required value="<?= $old('first_name') ?>"<?= $bad('first_name') ?>></label>
            <label>Nachname<input name="last_name" autocomplete="family-name" required value="<?= $old('last_name') ?>"<?= $bad('last_name') ?>></label>
          </div>
          <label>Firma <small>optional</small><input name="company" autocomplete="organization" value="<?= $old('company') ?>"<?= $bad('company') ?>></label>
          <div class="pair wide-first">
            <label>Straße<input name="street" autocomplete="address-line1" required value="<?= $old('street') ?>"<?= $bad('street') ?>></label>
            <label>Hausnummer<input name="house_no" required value="<?= $old('house_no') ?>"<?= $bad('house_no') ?>></label>
          </div>
          <div class="pair wide-last">
            <label>Postleitzahl<input name="zip" autocomplete="postal-code" required value="<?= $old('zip') ?>"<?= $bad('zip') ?>></label>
            <label>Ort<input name="city" autocomplete="address-level2" required value="<?= $old('city') ?>"<?= $bad('city') ?>></label>
          </div>
          <div class="pair">
            <label>Telefonnummer<input type="tel" name="phone" autocomplete="tel" required value="<?= $old('phone') ?>"<?= $bad('phone') ?>></label>
            <label>E-Mail-Adresse<input type="email" name="email" autocomplete="email" required value="<?= $old('email') ?>"<?= $bad('email') ?>></label>
          </div>
          <label>Möchten Sie uns noch eine Nachricht hinterlassen? <small>optional</small><textarea name="message" rows="4" maxlength="5000"<?= $bad("message") ?>><?= $old("message") ?></textarea></label>
          <label class="check"><input type="checkbox" name="consent" value="1" required><span>Ich erkläre meine Bereitschaft, Mitglied des Nautischen Vereins Rostock e.V. zu werden. Ich habe die <a href="{{root}}assets/satzung.pdf">Vereinssatzung</a> gelesen und akzeptiert.</span></label>
          <label class="check"><input type="checkbox" name="newsletter" value="1"<?= post("newsletter") ? " checked" : "" ?>><span>Ich möchte den Newsletter mit Terminen und Berichten per E-Mail erhalten. Abmelden kann ich mich jederzeit. <small>optional</small></span></label>
          <p class="hint">Sind Sie in Ausbildung oder Studium? Dann senden Sie bitte zusätzlich eine Bescheinigung an <a href="mailto:info@nv-rostock.de">info@nv-rostock.de</a>. Wie wir mit Ihren Daten umgehen, steht unter <a href="{{root}}impressum/#datenschutz">Datenschutz</a>.</p>
          <button class="button" type="submit">Antrag senden <svg class="icon" aria-hidden="true"><use href="#arrow"/></svg></button>
        </form>
<?php endif ?>
      </section>
    </div>
