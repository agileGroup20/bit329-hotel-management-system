<?php
$guestForm = [
    'full_name' => '',
    'phone' => '',
    'email' => '',
];
$guestMessage = '';
$guestMessageType = '';
$guestSearch = trim((string) ($_GET['guest_search'] ?? ''));
$selectedGuestId = filter_input(INPUT_GET, 'guest_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$guestResults = [];
$selectedGuest = null;
$lookupMessage = '';
$lookupError = false;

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

if (isset($_GET['guest_search'])) {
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
        if (!$guestResults && $guestSearch !== '') {
            $lookupMessage = 'No registered guest matches “' . $guestSearch . '”.';
        }
    } catch (PDOException $exception) {
        $lookupMessage = 'Guest search is temporarily unavailable. Check the database connection and try again.';
        $lookupError = true;
    }
}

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

<section class="guest-lookup-panel" aria-labelledby="guest-lookup-title">
    <div class="guest-lookup-heading">
        <div>
            <h2 id="guest-lookup-title">Find a guest</h2>
            <p>Search by name, phone number, or email address.</p>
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

    <?php if ($guestResults): ?>
        <div class="guest-result-list" aria-label="Guest search results">
            <?php foreach ($guestResults as $result): ?>
                <a class="guest-result" href="?page=guests&amp;guest_id=<?= (int) $result['guest_id'] ?><?= $guestSearch !== '' ? '&amp;guest_search=' . rawurlencode($guestSearch) : '' ?>">
                    <span class="guest-result-name"><?= htmlspecialchars($result['first_name'] . ' ' . $result['last_name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span><?= htmlspecialchars($result['phone'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span><?= htmlspecialchars($result['email'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="guest-result-action">View details <span aria-hidden="true">&rarr;</span></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($selectedGuest): ?>
        <article class="guest-detail-card" aria-labelledby="guest-detail-title">
            <div class="guest-detail-heading">
                <div>
                    <p class="eyebrow">Registered guest</p>
                    <h2 id="guest-detail-title"><?= htmlspecialchars($selectedGuest['first_name'] . ' ' . $selectedGuest['last_name'], ENT_QUOTES, 'UTF-8') ?></h2>
                </div>
                <a class="guest-detail-back" href="?page=guests<?= $guestSearch !== '' ? '&amp;guest_search=' . rawurlencode($guestSearch) : '' ?>">Back to guest search</a>
            </div>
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
        </article>
    <?php endif; ?>
</section>
