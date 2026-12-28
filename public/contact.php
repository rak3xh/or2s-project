<?php
declare(strict_types=1);

require __DIR__ . '/../app/accounts.php';
require __DIR__ . '/../app/layout.php';

const LONGEST_MESSAGE = 2000;

$user = current_user();
$name = clean_name(posted('name'));
$email = trim(posted('email'));
$text = trim(str_replace("\r\n", "\n", posted('message')));
$problems = [];
$blocked = null;
if (form_submitted()) {
    $problems = array_filter([
        'name' => name_problem($name),
        'email' => email_problem($email),
        'message' => mb_strlen($text) < 10 || mb_strlen($text) > LONGEST_MESSAGE ? t('Write 10 to %d characters.', LONGEST_MESSAGE) : null,
    ]);
    // People never see the "website" field, so only automated senders fill it in.
    if (posted('website') !== '') {
        $blocked = t('The message could not be sent. Reload the page and try again.');
    } elseif ($problems === []) {
        if (too_many_attempts('contact-address', visitor_address(), 5, 60) || too_many_attempts('contact-everyone', '', 200, 1440)) {
            http_response_code(429);
            $blocked = t('Too many messages were sent. Try again later.');
        } else {
            db_query('INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)', [$name, $email, $text]);
            flash(t('Message sent. Thank you.'));
            redirect('/contact.php');
        }
    }
    if ($problems !== [] || posted('website') !== '') {
        http_response_code(422);
    }
}

page_start(t('Contact'));
user_header($user, '/contact.php');
?>
<main id="main" class="wrap form-page">
  <div>
    <h1><?= t('Contact') ?></h1>
    <p><?= t('Questions or feedback about this project? Your message goes to the site owner\'s private admin portal.') ?></p>
    <?php message('good', take_flash()); message('bad', $blocked ?? ($problems === [] ? null : t('Check the marked fields.'))) ?>
    <form class="stack" method="post" data-loading="<?= t('Sending') ?>">
      <?= csrf_field() ?>
      <?php field('name', t('Name'), ['autocomplete' => 'name', 'maxlength' => '80', 'value' => $name], $problems['name'] ?? null) ?>
      <?php field('email', t('Email'), ['type' => 'email', 'autocomplete' => 'email', 'value' => $email], $problems['email'] ?? null, t('Only used to reply to you.')) ?>
      <div class="field"><label for="message"><?= t('Message') ?></label>
        <textarea id="message" name="message" rows="6" required maxlength="<?= LONGEST_MESSAGE ?>" aria-describedby="message-note"<?= isset($problems['message']) ? ' aria-invalid="true"' : '' ?>><?= e($text) ?></textarea>
        <span class="<?= isset($problems['message']) ? 'field-error' : 'field-hint' ?>" id="message-note"><?= e($problems['message'] ?? t('Leave out passwords and identity or bank details.')) ?></span></div>
      <div class="visually-hidden" aria-hidden="true"><label for="website">Leave this empty</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>
      <button class="button button-main"><?= t('Send message') ?></button>
    </form>
    <p class="muted"><?= t('Or2S cannot help with real train tickets or refunds.') ?></p>
  </div>
  <?php form_aside('Kharagpur Junction', 'KGP, Kharagpur division') ?>
</main>
<?php
page_end();
