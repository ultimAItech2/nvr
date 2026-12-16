<?php
$old = fn(string $name) => e(post($name, 5000));
$bad = fn(string $name) => isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="fehler"' : '';
?>
    <header class="page-head plain">
      <div class="container">
        <h1>Kontakt</h1>
        <p>Wir freuen uns über Ihre Nachricht.</p>
      </div>
    </header>

    <div class="container spread">
      <section aria-labelledby="direkt">
        <h2 id="direkt">Direkt erreichen</h2>
        <dl class="facts">
          <div><dt>E-Mail</dt><dd><a href="mailto:info@nv-rostock.de">info@nv-rostock.de</a></dd></div>
          <div><dt>Telefon</dt><dd><a href="tel:+4938196984576">+49 381 9698 4576</a></dd></div>
          <div><dt>Post</dt><dd>Nautischer Verein Rostock e.V.<br>c/o Dr.-Ing. Thomas Böcker<br>Hortensienhof 9<br>18107 Elmenhorst/Lichtenhagen</dd></div>
          <div><dt>Instagram</dt><dd><a href="https://www.instagram.com/nautischer_verein_rostock/">nautischer_verein_rostock</a></dd></div>
        </dl>
      </section>
      <section aria-labelledby="nachricht">
        <h2 id="nachricht">Nachricht schreiben</h2>
<?php if ($sent): ?>
        <div class="form-done" role="status"><h3>Vielen Dank für Ihre Nachricht</h3><p>Sie ist bei uns angekommen. Wir melden uns bei Ihnen.</p></div>
<?php else: ?>
<?php if ($errors): ?>
        <div class="form-error" id="fehler" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif ?>
        <form class="form" method="post">
          <?= trap() ?>
          <div class="pair">
            <label>Vorname <small>optional</small><input name="first_name" autocomplete="given-name" value="<?= $old('first_name') ?>"<?= $bad('first_name') ?>></label>
            <label>Name <small>optional</small><input name="last_name" autocomplete="family-name" value="<?= $old('last_name') ?>"<?= $bad('last_name') ?>></label>
          </div>
          <label>E-Mail<input type="email" name="email" autocomplete="email" required value="<?= $old('email') ?>"<?= $bad('email') ?>></label>
          <label>Ihre Nachricht<textarea name="message" rows="7" required maxlength="5000"<?= $bad("message") ?>><?= $old("message") ?></textarea></label>
          <p class="hint">Wir verwenden Ihre Angaben nur, um Ihre Nachricht zu beantworten. Mehr dazu unter <a href="{{root}}impressum/#datenschutz">Datenschutz</a>.</p>
          <button class="button" type="submit">Nachricht senden <svg class="icon" aria-hidden="true"><use href="#arrow"/></svg></button>
        </form>
<?php endif ?>
      </section>
    </div>
