<?php
$guestForm = [
    'first_name' => '',
    'last_name' => '',
    'phone' => '',
    'email' => '',
    'address' => '',
    'notes' => '',
];
$guestMessage = '';
$guestMessageType = '';
$guestSearch = trim((string) ($_GET['guest_search'] ?? ''));
$selectedGuestId = filter_input(INPUT_GET, 'guest_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$guestResults = [];
$selectedGuest = null;
$lookupMessage = '';
$lookupError = false;
$editMode = isset($_GET['edit']) && $_GET['edit'] === '1';
$editSubmitted = false;
$editMessage = '';
$editMessageType = '';
$editForm = ['first_name' => '', 'last_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'notes' => ''];
$characterLength = static fn (string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);

if ($selectedGuestId !== null && $selectedGuestId !== false) {
    try {
        require_once __DIR__ . '/../../includes/db.php';
        $guestQuery = db()->prepare('SELECT guest_id, first_name, last_name, email, phone, address, notes, is_active, created_at, updated_at FROM guests WHERE guest_id = :guest_id LIMIT 1');
        $guestQuery->execute(['guest_id' => $selectedGuestId]);
        $selectedGuest = $guestQuery->fetch() ?: null;
        if (!$selectedGuest) {
            $lookupMessage = 'Guest not found. The requested record may have been removed.';
            $lookupError = true;
        }
    } catch (PDOException $exception) {
        $lookupMessage = 'Guest details are temporarily unavailable. Check the database connection and try again.';
        $lookupError = true;
    }
} elseif (isset($_GET['guest_id'])) {
    $lookupMessage = 'Guest not found. Enter a valid guest record.';
    $lookupError = true;
}

if (isset($_GET['guest_search']) && $guestSearch !== '') {
    try {
        require_once __DIR__ . '/../../includes/db.php';
        $searchQuery = db()->prepare(
            'SELECT guest_id, first_name, last_name, email, phone FROM guests
             WHERE CONCAT(first_name, \' \', last_name) LIKE :name_search
                OR first_name LIKE :first_search OR last_name LIKE :last_search
                OR email LIKE :email_search OR phone LIKE :phone_search
             ORDER BY last_name, first_name LIMIT 100'
        );
        $term = '%' . $guestSearch . '%';
        $searchQuery->execute([
            'name_search' => $term,
            'first_search' => $term,
            'last_search' => $term,
            'email_search' => $term,
            'phone_search' => $term,
        ]);
        $guestResults = $searchQuery->fetchAll();
        if (!$guestResults) {
            $lookupMessage = 'No registered guest matches "' . $guestSearch . '".';
        }
    } catch (PDOException $exception) {
        $lookupMessage = 'Guest search is temporarily unavailable. Check the database connection and try again.';
        $lookupError = true;
    }
} elseif (isset($_GET['guest_search'])) {
    $lookupMessage = 'Enter a name, phone number, or email address to search registered guests.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register_guest') {
    $guestForm['first_name'] = trim((string) ($_POST['first_name'] ?? ''));
    $guestForm['last_name'] = trim((string) ($_POST['last_name'] ?? ''));
    $guestForm['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $guestForm['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $guestForm['address'] = trim((string) ($_POST['address'] ?? ''));
    $guestForm['notes'] = trim((string) ($_POST['notes'] ?? ''));

    $missing = [];
    foreach (['first_name' => 'first name', 'last_name' => 'last name', 'phone' => 'phone number', 'email' => 'email address'] as $field => $label) {
        if ($guestForm[$field] === '') {
            $missing[] = $label;
        }
    }

    if ($missing) {
        $guestMessage = 'Enter the required ' . implode(', ', $missing) . '.';
        $guestMessageType = 'error';
    } else {
        $email = filter_var($guestForm['email'], FILTER_VALIDATE_EMAIL);
        $phoneDigits = preg_replace('/[\s().-]+/', '', $guestForm['phone']);
        if (str_starts_with($phoneDigits, '00')) {
            $phoneDigits = '+' . substr($phoneDigits, 2);
        } elseif (preg_match('/^0\d{9}$/', $phoneDigits)) {
            $phoneDigits = '+233' . substr($phoneDigits, 1);
        }

        if ($characterLength($guestForm['first_name']) > 80 || $characterLength($guestForm['last_name']) > 80) {
            $guestMessage = 'First and last names must each be 80 characters or fewer.';
            $guestMessageType = 'error';
        } elseif (!$email) {
            $guestMessage = 'Enter a valid email address.';
            $guestMessageType = 'error';
        } elseif (!preg_match('/^\+[1-9]\d{7,14}$/', $phoneDigits)) {
            $guestMessage = 'Enter a valid phone number, including its country code, or a 10-digit Ghana number.';
            $guestMessageType = 'error';
        } elseif ($characterLength($guestForm['phone']) > 30 || $characterLength($guestForm['address']) > 255 || $characterLength($guestForm['notes']) > 5000) {
            $guestMessage = 'Phone number, address, or notes exceed the allowed length. Shorten the values and try again.';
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
                        'INSERT INTO guests (first_name, last_name, email, phone, address, notes) VALUES (:first_name, :last_name, :email, :phone, :address, :notes)'
                    );
                    $insertGuest->execute([
                        'first_name' => $guestForm['first_name'],
                        'last_name' => $guestForm['last_name'],
                        'email' => $email,
                        'phone' => $phoneDigits,
                        'address' => $guestForm['address'] !== '' ? $guestForm['address'] : null,
                        'notes' => $guestForm['notes'] !== '' ? $guestForm['notes'] : null,
                    ]);
                    $guestMessage = 'Guest registered successfully.';
                    $guestMessageType = 'success';
                    $guestForm = ['first_name' => '', 'last_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'notes' => ''];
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_guest') {
    $editMode = true;
    $editSubmitted = true;
    foreach ($editForm as $field => $_) {
        $editForm[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    $editForm['email'] = strtolower($editForm['email']);

    $postedGuestId = filter_var($_POST['guest_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$selectedGuest || $postedGuestId === false || $postedGuestId !== $selectedGuestId || (int) $selectedGuest['guest_id'] !== $selectedGuestId) {
        $editMessage = 'This guest record could not be verified. Search for the guest again before editing.';
        $editMessageType = 'error';
    } else {
        $missing = [];
        foreach (['first_name' => 'first name', 'last_name' => 'last name', 'phone' => 'phone number', 'email' => 'email address'] as $field => $label) {
            if ($editForm[$field] === '') {
                $missing[] = $label;
            }
        }

        $email = filter_var($editForm['email'], FILTER_VALIDATE_EMAIL);
        $phoneDigits = preg_replace('/[\s().-]+/', '', $editForm['phone']);
        if (str_starts_with($phoneDigits, '00')) {
            $phoneDigits = '+' . substr($phoneDigits, 2);
        } elseif (preg_match('/^0\d{9}$/', $phoneDigits)) {
            $phoneDigits = '+233' . substr($phoneDigits, 1);
        }

        if ($missing) {
            $editMessage = 'Enter the required ' . implode(', ', $missing) . '.';
            $editMessageType = 'error';
        } elseif ($characterLength($editForm['first_name']) > 80 || $characterLength($editForm['last_name']) > 80) {
            $editMessage = 'First and last names must each be 80 characters or fewer.';
            $editMessageType = 'error';
        } elseif (!$email || $characterLength($editForm['email']) > 254) {
            $editMessage = 'Enter a valid email address of 254 characters or fewer.';
            $editMessageType = 'error';
        } elseif (!preg_match('/^\+[1-9]\d{7,14}$/', $phoneDigits)) {
            $editMessage = 'Enter a valid phone number, including its country code, or a 10-digit Ghana number.';
            $editMessageType = 'error';
        } elseif ($characterLength($editForm['phone']) > 30 || $characterLength($editForm['address']) > 255 || $characterLength($editForm['notes']) > 5000) {
            $editMessage = 'Phone number, address, or notes exceed the allowed length. Shorten the values and try again.';
            $editMessageType = 'error';
        } else {
            try {
                $connection = db();
                $duplicateQuery = $connection->prepare(
                    'SELECT guest_id FROM guests WHERE (email = :email OR phone = :phone) AND guest_id <> :guest_id LIMIT 1'
                );
                $duplicateQuery->execute(['email' => $email, 'phone' => $phoneDigits, 'guest_id' => $selectedGuestId]);

                if ($duplicateQuery->fetch()) {
                    $editMessage = 'That email address or phone number belongs to another guest. Enter unique contact details.';
                    $editMessageType = 'error';
                } else {
                    $updateGuest = $connection->prepare(
                        'UPDATE guests SET first_name = :first_name, last_name = :last_name, email = :email, phone = :phone, address = :address, notes = :notes WHERE guest_id = :guest_id'
                    );
                    $updateGuest->execute([
                        'first_name' => $editForm['first_name'],
                        'last_name' => $editForm['last_name'],
                        'email' => $email,
                        'phone' => $phoneDigits,
                        'address' => $editForm['address'] !== '' ? $editForm['address'] : null,
                        'notes' => $editForm['notes'] !== '' ? $editForm['notes'] : null,
                        'guest_id' => $selectedGuestId,
                    ]);
                    $editMessage = 'Guest information updated successfully.';
                    $editMessageType = 'success';
                    $editMode = false;
                    $selectedQuery = $connection->prepare('SELECT guest_id, first_name, last_name, email, phone, address, notes, is_active, created_at, updated_at FROM guests WHERE guest_id = :guest_id LIMIT 1');
                    $selectedQuery->execute(['guest_id' => $selectedGuestId]);
                    $selectedGuest = $selectedQuery->fetch() ?: $selectedGuest;
                }
            } catch (PDOException $exception) {
                if ((string) $exception->getCode() === '23000') {
                    $editMessage = 'That email address or phone number belongs to another guest. Enter unique contact details.';
                } else {
                    $editMessage = 'Guest information could not be updated. Check the database connection and try again.';
                }
                $editMessageType = 'error';
            }
        }
    }
}
?>
<div class="guest-workspace">
<section class="guest-register-panel" aria-labelledby="guest-register-title">
    <div class="guest-register-intro">
        <span class="guest-form-mark" aria-hidden="true"><svg class="icon"><use href="assets/images/icons.svg#icon-guests"></use></svg></span>
        <div>
            <h2 id="guest-register-title">Register a guest</h2>
            <p>Save accurate contact details so the team can find the right guest quickly.</p>
        </div>
    </div>

    <?php if ($guestMessage !== ''): ?>
        <div class="guest-alert guest-alert--<?= htmlspecialchars($guestMessageType, ENT_QUOTES, 'UTF-8') ?>" role="<?= $guestMessageType === 'error' ? 'alert' : 'status' ?>">
            <?= htmlspecialchars($guestMessage, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form class="guest-register-form" method="post" action="?page=guests" novalidate>
        <input type="hidden" name="action" value="register_guest">
        <div class="guest-form-grid">
            <div class="guest-form-field">
                <label for="guest-first-name">First name <span aria-hidden="true">*</span></label>
                <input id="guest-first-name" name="first_name" type="text" autocomplete="given-name" maxlength="80" required value="<?= htmlspecialchars($guestForm['first_name'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="guest-form-field">
                <label for="guest-last-name">Last name <span aria-hidden="true">*</span></label>
                <input id="guest-last-name" name="last_name" type="text" autocomplete="family-name" maxlength="80" required value="<?= htmlspecialchars($guestForm['last_name'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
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
        <div class="guest-form-grid">
            <div class="guest-form-field">
                <label for="guest-address">Address <span class="guest-optional">Optional</span></label>
                <input id="guest-address" name="address" type="text" autocomplete="street-address" maxlength="255" value="<?= htmlspecialchars($guestForm['address'], ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div class="guest-form-field">
                <label for="guest-notes">Guest notes <span class="guest-optional">Optional</span></label>
                <textarea id="guest-notes" name="notes" rows="2" maxlength="5000"><?= htmlspecialchars($guestForm['notes'], ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
        </div>
        <p class="guest-form-hint">Required fields are marked *. Ghana numbers can be entered as 10 digits or with +233.</p>
        <div class="guest-form-actions">
            <button class="guest-submit" type="submit">Save guest</button>
        </div>
    </form>
</section>

<section class="guest-lookup-panel" aria-labelledby="guest-lookup-title">
    <div class="guest-lookup-heading">
        <div>
            <h2 id="guest-lookup-title">Find a guest</h2>
            <p>Search by name, phone number, or email address to open the saved guest record.</p>
        </div>
    </div>
    <form class="guest-search-form" method="get" action="">
        <input type="hidden" name="page" value="guests">
        <label class="visually-hidden" for="guest-search">Guest name, phone number, or email</label>
        <input id="guest-search" name="guest_search" type="search" value="<?= htmlspecialchars($guestSearch, ENT_QUOTES, 'UTF-8') ?>" placeholder="Enter guest details" autocomplete="off">
        <button class="guest-submit" type="submit">Search guests</button>
    </form>

    <?php if ($lookupMessage !== ''): ?>
        <div class="guest-alert guest-alert--<?= $lookupError ? 'error' : 'info' ?>" role="<?= $lookupError ? 'alert' : 'status' ?>">
            <?= htmlspecialchars($lookupMessage, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <?php if ($guestResults && !$selectedGuest): ?>
        <div class="guest-result-list" aria-label="Guest search results">
            <?php foreach ($guestResults as $result): ?>
                <a class="guest-result" href="?page=guests&amp;guest_id=<?= (int) $result['guest_id'] ?><?= $guestSearch !== '' ? '&amp;guest_search=' . rawurlencode($guestSearch) : '' ?>">
                    <span class="guest-result-main">
                        <span class="guest-result-name"><?= htmlspecialchars($result['first_name'] . ' ' . $result['last_name'], ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="guest-result-contact">
                            <span><?= htmlspecialchars($result['phone'], ENT_QUOTES, 'UTF-8') ?></span>
                            <span><?= htmlspecialchars($result['email'], ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                    </span>
                    <span class="guest-result-action">Open record <span aria-hidden="true">&rarr;</span></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedGuest): ?>
        <article class="guest-detail-card" aria-labelledby="guest-detail-title">
            <div class="guest-detail-heading">
                <div>
                    <p class="eyebrow">Guest record</p>
                    <h2 id="guest-detail-title"><?= htmlspecialchars($selectedGuest['first_name'] . ' ' . $selectedGuest['last_name'], ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <?php if (!$editMode): ?>
                    <a class="guest-detail-edit" href="?page=guests&amp;guest_id=<?= (int) $selectedGuest['guest_id'] ?><?= $guestSearch !== '' ? '&amp;guest_search=' . rawurlencode($guestSearch) : '' ?>&amp;edit=1">Edit guest</a>
                <?php else: ?>
                    <a class="guest-detail-back" href="?page=guests&amp;guest_id=<?= (int) $selectedGuest['guest_id'] ?><?= $guestSearch !== '' ? '&amp;guest_search=' . rawurlencode($guestSearch) : '' ?>">Cancel editing</a>
                <?php endif; ?>
            </div>
            <?php if ($editMessage !== ''): ?>
                <div class="guest-alert guest-alert--<?= htmlspecialchars($editMessageType, ENT_QUOTES, 'UTF-8') ?>" role="<?= $editMessageType === 'error' ? 'alert' : 'status' ?>">
                    <?= htmlspecialchars($editMessage, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <?php if ($editMode): ?>
                <?php if (!$editSubmitted): ?>
                    <?php $editForm = [
                        'first_name' => $selectedGuest['first_name'],
                        'last_name' => $selectedGuest['last_name'],
                        'phone' => $selectedGuest['phone'],
                        'email' => $selectedGuest['email'],
                        'address' => $selectedGuest['address'] ?? '',
                        'notes' => $selectedGuest['notes'] ?? '',
                    ]; ?>
                <?php endif; ?>
                <form class="guest-register-form guest-edit-form" method="post" action="?page=guests&amp;guest_id=<?= (int) $selectedGuest['guest_id'] ?><?= $guestSearch !== '' ? '&amp;guest_search=' . rawurlencode($guestSearch) : '' ?>&amp;edit=1">
                    <input type="hidden" name="action" value="update_guest">
                    <input type="hidden" name="guest_id" value="<?= (int) $selectedGuest['guest_id'] ?>">
                    <div class="guest-form-grid">
                        <div class="guest-form-field"><label for="edit-first-name">First name <span aria-hidden="true">*</span></label><input id="edit-first-name" name="first_name" maxlength="80" required autocomplete="given-name" value="<?= htmlspecialchars($editForm['first_name'], ENT_QUOTES, 'UTF-8') ?>"></div>
                        <div class="guest-form-field"><label for="edit-last-name">Last name <span aria-hidden="true">*</span></label><input id="edit-last-name" name="last_name" maxlength="80" required autocomplete="family-name" value="<?= htmlspecialchars($editForm['last_name'], ENT_QUOTES, 'UTF-8') ?>"></div>
                    </div>
                    <div class="guest-form-grid">
                        <div class="guest-form-field"><label for="edit-phone">Phone number <span aria-hidden="true">*</span></label><input id="edit-phone" name="phone" type="tel" maxlength="30" required autocomplete="tel" value="<?= htmlspecialchars($editForm['phone'], ENT_QUOTES, 'UTF-8') ?>"></div>
                        <div class="guest-form-field"><label for="edit-email">Email address <span aria-hidden="true">*</span></label><input id="edit-email" name="email" type="email" maxlength="254" required autocomplete="email" value="<?= htmlspecialchars($editForm['email'], ENT_QUOTES, 'UTF-8') ?>"></div>
                    </div>
                    <div class="guest-form-grid">
                        <div class="guest-form-field"><label for="edit-address">Address <span class="guest-optional">Optional</span></label><input id="edit-address" name="address" maxlength="255" autocomplete="street-address" value="<?= htmlspecialchars($editForm['address'], ENT_QUOTES, 'UTF-8') ?>"></div>
                        <div class="guest-form-field"><label for="edit-notes">Guest notes <span class="guest-optional">Optional</span></label><textarea id="edit-notes" name="notes" rows="2" maxlength="5000"><?= htmlspecialchars($editForm['notes'], ENT_QUOTES, 'UTF-8') ?></textarea></div>
                    </div>
                    <div class="guest-form-actions"><button class="guest-detail-back-button" type="submit">Save changes</button></div>
                </form>
            <?php else: ?>
            <dl class="guest-detail-grid">
                <div><dt>Guest ID</dt><dd><?= (int) $selectedGuest['guest_id'] ?></dd></div>
                <div><dt>Phone number</dt><dd><?= htmlspecialchars($selectedGuest['phone'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt>Email address</dt><dd><?= htmlspecialchars($selectedGuest['email'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt>Address</dt><dd><?= $selectedGuest['address'] !== null && $selectedGuest['address'] !== '' ? nl2br(htmlspecialchars($selectedGuest['address'], ENT_QUOTES, 'UTF-8')) : 'Not provided' ?></dd></div>
                <div><dt>Notes</dt><dd><?= $selectedGuest['notes'] !== null && $selectedGuest['notes'] !== '' ? nl2br(htmlspecialchars($selectedGuest['notes'], ENT_QUOTES, 'UTF-8')) : 'None' ?></dd></div>
                <div><dt>Record status</dt><dd><?= (int) $selectedGuest['is_active'] === 1 ? 'Active' : 'Inactive' ?></dd></div>
                <div><dt>Registered</dt><dd><?= htmlspecialchars($selectedGuest['created_at'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt>Last updated</dt><dd><?= htmlspecialchars($selectedGuest['updated_at'], ENT_QUOTES, 'UTF-8') ?></dd></div>
            </dl>
            <?php endif; ?>
        </article>
    <?php endif; ?>
</section>
</div>
