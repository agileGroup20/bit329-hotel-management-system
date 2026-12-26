<?php
$guestForm = [
    'full_name' => '',
    'phone' => '',
    'email' => '',
];
$guestMessage = '';
$guestMessageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register_guest') {
    $guestForm['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $guestForm['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $guestForm['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));

    $missing = [];
    foreach (['full_name' => 'full name', 'phone' => 'phone number', 'email' => 'email address'] as $field => $label) {
        if ($guestForm[$field] === '') {
            $missing[] = $label;
        }
    }

    if ($missing) {
        $guestMessage = 'Enter the required ' . implode(', ', $missing) . '.';
        $guestMessageType = 'error';
    } else {
        $nameParts = preg_split('/\s+/', $guestForm['full_name'], 2);
        $email = filter_var($guestForm['email'], FILTER_VALIDATE_EMAIL);
        $phoneDigits = preg_replace('/[\s().-]+/', '', $guestForm['phone']);
        if (str_starts_with($phoneDigits, '00')) {
            $phoneDigits = '+' . substr($phoneDigits, 2);
        } elseif (preg_match('/^0\d{9}$/', $phoneDigits)) {
            $phoneDigits = '+233' . substr($phoneDigits, 1);
        }

        if (count($nameParts) < 2 || $nameParts[0] === '' || $nameParts[1] === '') {
            $guestMessage = 'Enter the guest first and last name.';
            $guestMessageType = 'error';
        } elseif (!$email) {
            $guestMessage = 'Enter a valid email address.';
            $guestMessageType = 'error';
        } elseif (!preg_match('/^\+[1-9]\d{7,14}$/', $phoneDigits)) {
            $guestMessage = 'Enter a valid phone number, including its country code, or a 10-digit Ghana number.';
            $guestMessageType = 'error';
        } else {
            try {
                require_once __DIR__ . '/../../includes/db.php';
                $connection = db();
                $duplicateQuery = $connection->prepare(
                    'SELECT guest_id FROM guests WHERE email = :email OR phone = :phone LIMIT 1'
                );
                $duplicateQuery->execute(['email' => $email, 'phone' => $phoneDigits]);

                if ($duplicateQuery->fetch()) {
                    $guestMessage = 'A guest with this phone number or email address may already be registered. Check the guest records before continuing.';
                    $guestMessageType = 'error';
                } else {
                    $insertGuest = $connection->prepare(
                        'INSERT INTO guests (first_name, last_name, email, phone) VALUES (:first_name, :last_name, :email, :phone)'
                    );
                    $insertGuest->execute([
                        'first_name' => $nameParts[0],
                        'last_name' => $nameParts[1],
                        'email' => $email,
                        'phone' => $phoneDigits,
                    ]);
                    $guestMessage = 'Guest registered successfully.';
                    $guestMessageType = 'success';
                    $guestForm = ['full_name' => '', 'phone' => '', 'email' => ''];
                }
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    $guestMessage = 'A guest with this phone number or email address may already be registered.';
                    $guestMessageType = 'error';
                } else {
                    $guestMessage = 'The guest could not be saved. Check the database connection and try again.';
                    $guestMessageType = 'error';
                }
            }
        }
    }
}
?>
<section class="guest-register-panel" aria-labelledby="guest-register-title">
    <div class="guest-register-intro">
        <span class="guest-form-mark" aria-hidden="true"><svg class="icon"><use href="assets/images/icons.svg#icon-user-plus"></use></svg></span>
        <div>
            <h2 id="guest-register-title">Register a guest</h2>
            <p>Add the guest contact details to the hotel records.</p>
        </div>
    </div>

    <?php if ($guestMessage !== ''): ?>
        <div class="guest-alert guest-alert--<?= htmlspecialchars($guestMessageType, ENT_QUOTES, 'UTF-8') ?>" role="<?= $guestMessageType === 'error' ? 'alert' : 'status' ?>">
            <?= htmlspecialchars($guestMessage, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form class="guest-register-form" method="post" action="?page=guests" novalidate>
        <input type="hidden" name="action" value="register_guest">
        <div class="guest-form-field">
            <label for="guest-full-name">Full name <span aria-hidden="true">*</span></label>
            <input id="guest-full-name" name="full_name" type="text" autocomplete="name" maxlength="161" required value="<?= htmlspecialchars($guestForm['full_name'], ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="guest-form-grid">
            <div class="guest-form-field">
                <label for="guest-phone">Phone number <span aria-hidden="true">*</span></label>
                <input id="guest-phone" name="phone" type="tel" autocomplete="tel" maxlength="30" placeholder="024 123 4567 or international format" required value="<?= htmlspecialchars($guestForm['phone'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="guest-form-field">
                <label for="guest-email">Email address <span aria-hidden="true">*</span></label>
                <input id="guest-email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= htmlspecialchars($guestForm['email'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
        </div>
        <p class="guest-form-hint">Fields marked * are required. Ghana numbers can be entered as 10 digits or with +233.</p>
        <div class="guest-form-actions">
            <button class="guest-submit" type="submit">Save guest</button>
        </div>
    </form>
</section>