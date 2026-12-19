<?php
$old = fn(string $name) => e(post($name, 5000));
$bad = fn(string $name) => isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="fehler"' : '';
?>
    <header class="page-head plain">
      <div class="container">
        <h1>Mitglied werden</h1>
        <p>Werden Sie Teil der maritimen Gemeinschaft in Rostock.</p>
        <ol class="join-steps">
          <li><span>1</span>Antrag ausfüllen</li>
          <li><span>2</span>Der Vorstand entscheidet über die Aufnahme</li>
          <li><span>3</span>Wir melden uns bei Ihnen</li>
        </ol>
      </div>
    </header>

    <div class="container join-page">
      <aside class="join-side" aria-labelledby="kurz">
        <h2 id="kurz">Gut zu wissen</h2>
        <p>Mitglieder nehmen an unseren monatlichen Vorträgen, dem Nautischen Essen und den Veranstaltungen des Deutschen Nautischen Vereins teil.</p>
        <ul class="join-links">
          <li><a href="{{root}}assets/satzung.pdf"><svg class="icon" aria-hidden="true"><use href="#arrow"/></svg><span>Satzung lesen<small>PDF, 78 KB</small></span></a></li>
          <li><a href="{{root}}mitgliedschaft/"><svg class="icon" aria-hidden="true"><use href="#arrow"/></svg><span>Alles zur Mitgliedschaft<small>Beiträge und Leistungen</small></span></a></li>
          <li><a href="{{root}}kontakt/"><svg class="icon" aria-hidden="true"><use href="#arrow"/></svg><span>Fragen zum Antrag?<small>Schreiben Sie uns</small></span></a></li>
        </ul>
      </aside>
      <section class="join-form" aria-labelledby="antrag">
        <h2 id="antrag">Ihr Antrag</h2>
<?php if ($sent): ?>
        <div class="form-done" role="status"><h3>Vielen Dank für Ihren Antrag</h3><p>Er ist bei uns angekommen. Über die Aufnahme entscheidet der Vorstand. Danach melden wir uns bei Ihnen.</p></div>
<?php else: ?>
<?php if ($errors): ?>
        <div class="form-error" id="fehler" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif ?>
        <form class="form" method="post">
          <?= trap() ?>
          <fieldset class="step">
            <legend><span>1</span>Art der Mitgliedschaft</legend>
            <div class="plans">
<?php foreach (['einzel' => ['Einzelmitglied', '30 €', 'im Jahr'], 'ausbildung' => ['In Ausbildung oder Studium', '0 €', 'mit Bescheinigung'], 'korporativ' => ['Korporatives Mitglied', '75 €', 'Vereine, Organisationen, Unternehmen']] as $key => [$name, $price, $note]): ?>
              <label class="plan"><input type="radio" name="type" value="<?= $key ?>" required<?= post('type') === $key ? ' checked' : '' ?><?= $bad('type') ?>><span class="plan-name"><?= $name ?></span><span class="plan-price"><?= $price ?></span><small><?= $note ?></small></label>
<?php endforeach ?>
            </div>
            <p class="student-note">Bitte senden Sie zusätzlich eine Ausbildungs- oder Studienbescheinigung an <a href="mailto:info@nv-rostock.de">info@nv-rostock.de</a>.</p>
          </fieldset>
          <fieldset class="step">
            <legend><span>2</span>Ihre Angaben</legend>
            <div class="pair">
              <label>Vorname<input name="first_name" autocomplete="given-name" required value="<?= $old('first_name') ?>"<?= $bad('first_name') ?>></label>
              <label>Nachname<input name="last_name" autocomplete="family-name" required value="<?= $old('last_name') ?>"<?= $bad('last_name') ?>></label>
            </div>
            <label>Firma <small>optional</small><input name="company" autocomplete="organization" value="<?= $old('company') ?>"<?= $bad('company') ?>></label>
            <div class="pair">
              <label>Telefonnummer<input type="tel" name="phone" autocomplete="tel" required value="<?= $old('phone') ?>"<?= $bad('phone') ?>></label>
              <label>E-Mail-Adresse<input type="email" name="email" autocomplete="email" required value="<?= $old('email') ?>"<?= $bad('email') ?>></label>
            </div>
          </fieldset>
          <fieldset class="step">
            <legend><span>3</span>Anschrift</legend>
            <div class="pair wide-first">
              <label>Straße<input name="street" autocomplete="address-line1" required value="<?= $old('street') ?>"<?= $bad('street') ?>></label>
              <label>Hausnummer<input name="house_no" required value="<?= $old('house_no') ?>"<?= $bad('house_no') ?>></label>
            </div>
            <div class="pair wide-last">
              <label>Postleitzahl<input name="zip" autocomplete="postal-code" inputmode="numeric" required value="<?= $old('zip') ?>"<?= $bad('zip') ?>></label>
              <label>Ort<input name="city" autocomplete="address-level2" required value="<?= $old('city') ?>"<?= $bad('city') ?>></label>
            </div>
          </fieldset>
          <fieldset class="step">
            <legend><span>4</span>Bestätigen</legend>
            <label>Möchten Sie uns noch eine Nachricht hinterlassen? <small>optional</small><textarea name="message" rows="3" maxlength="5000"<?= $bad("message") ?>><?= $old("message") ?></textarea></label>
            <label class="check"><input type="checkbox" name="consent" value="1" required<?= $bad('consent') ?>><span>Ich erkläre meine Bereitschaft, Mitglied des Nautischen Vereins Rostock e.V. zu werden. Ich habe die <a href="{{root}}assets/satzung.pdf">Vereinssatzung</a> gelesen und akzeptiert.</span></label>
            <label class="check"><input type="checkbox" name="newsletter" value="1"<?= post("newsletter") ? " checked" : "" ?>><span>Ich möchte den Newsletter mit Terminen und Berichten per E-Mail erhalten. Abmelden kann ich mich jederzeit. <small>optional</small></span></label>
          </fieldset>
          <p class="hint">Wie wir mit Ihren Daten umgehen, steht unter <a href="{{root}}impressum/#datenschutz">Datenschutz</a>.</p>
          <button class="button" type="submit">Antrag senden <svg class="icon" aria-hidden="true"><use href="#arrow"/></svg></button>
        </form>
<?php endif ?>
      </section>
    </div>
