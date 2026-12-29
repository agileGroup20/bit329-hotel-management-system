<?php
require_once __DIR__ . '/../../includes/db.php';

$message = '';
$error = '';

try {
    $pdo = db();

    // Fetch registered guests
    $guests = $pdo->query("
        SELECT guest_id, first_name, last_name
        FROM guests
        WHERE is_active = 1
        ORDER BY first_name
    ")->fetchAll();

    // Fetch ready rooms
    $rooms = $pdo->query("
        SELECT r.room_id, r.room_number, rt.type_name, r.nightly_rate
        FROM rooms r
        JOIN room_types rt ON r.room_type_id = rt.room_type_id
        JOIN room_statuses rs ON r.room_status_id = rs.room_status_id
        WHERE r.is_active = 1
        AND rs.status_name = 'ready'
        ORDER BY r.room_number
    ")->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $guestId = (int)($_POST['guest_id'] ?? 0);
        $roomId = (int)($_POST['room_id'] ?? 0);
        $checkIn = $_POST['check_in'] ?? '';
        $checkOut = $_POST['check_out'] ?? '';

        if (!$guestId || !$roomId || !$checkIn || !$checkOut) {
            throw new Exception("Please complete all required fields.");
        }

        $today = date('Y-m-d');

        if ($checkIn < $today) {
            throw new Exception("Check-in date cannot be in the past.");
        }

        if ($checkOut <= $checkIn) {
            throw new Exception("Check-out date must be after check-in.");
        }

        $pdo->beginTransaction();

        // Verify guest
        $stmt = $pdo->prepare("
            SELECT guest_id FROM guests
            WHERE guest_id = ? AND is_active = 1
        ");
        $stmt->execute([$guestId]);

        if (!$stmt->fetch()) {
            throw new Exception("Selected guest does not exist.");
        }

        // Check room availability
        $stmt = $pdo->prepare("
            SELECT r.room_id, r.nightly_rate
            FROM rooms r
            JOIN room_statuses rs
                ON r.room_status_id = rs.room_status_id
            WHERE r.room_id = ?
            AND r.is_active = 1
            AND rs.status_name = 'ready'
            AND NOT EXISTS (
                SELECT 1
                FROM reservation_rooms rr
                JOIN reservations res
                    ON rr.reservation_id = res.reservation_id
                JOIN reservation_statuses st
                    ON res.reservation_status_id = st.reservation_status_id
                WHERE rr.room_id = r.room_id
                AND st.status_name <> 'cancelled'
                AND res.check_in_date < ?
                AND res.check_out_date > ?
            )
            FOR UPDATE
        ");

        $stmt->execute([$roomId, $checkOut, $checkIn]);
        $room = $stmt->fetch();

        if (!$room) {
            throw new Exception(
                "This room is unavailable for the selected dates."
            );
        }

        // Get pending reservation status
        $stmt = $pdo->prepare("
            SELECT reservation_status_id
            FROM reservation_statuses
            WHERE status_name = 'pending'
        ");
        $stmt->execute();

        $status = $stmt->fetch();

        if (!$status) {
            throw new Exception("Reservation status is not configured.");
        }

        // Generate unique reservation reference
        $reference = 'RES-' . strtoupper(bin2hex(random_bytes(5)));

        // Save reservation
        $stmt = $pdo->prepare("
            INSERT INTO reservations (
                reservation_code,
                reservation_status_id,
                check_in_date,
                check_out_date
            ) VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $reference,
            $status['reservation_status_id'],
            $checkIn,
            $checkOut
        ]);

        $reservationId = $pdo->lastInsertId();

        // Link guest to reservation
        $stmt = $pdo->prepare("
            SELECT guest_role_id
            FROM guest_roles
            WHERE role_name = 'primary'
        ");
        $stmt->execute();

        $role = $stmt->fetch();

        if (!$role) {
            throw new Exception("Primary guest role is missing.");
        }

        $stmt = $pdo->prepare("
            INSERT INTO reservation_guests (
                reservation_id,
                guest_id,
                guest_role_id
            ) VALUES (?, ?, ?)
        ");

        $stmt->execute([
            $reservationId,
            $guestId,
            $role['guest_role_id']
        ]);

        // Assign room
        $stmt = $pdo->prepare("
            INSERT INTO reservation_rooms (
                reservation_id,
                room_id,
                agreed_nightly_rate
            ) VALUES (?, ?, ?)
        ");

        $stmt->execute([
            $reservationId,
            $roomId,
            $room['nightly_rate']
        ]);

        $pdo->commit();

        $message = "Reservation created successfully! Reference: " . $reference;

    }

} catch (Throwable $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $error = $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Make a Reservation | Hotel Desk</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f1f5f9;
            margin: 0;
            padding: 30px;
        }

        .container {
            max-width: 650px;
            margin: 30px auto;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        h1 {
            color: #1e293b;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-top: 18px;
            margin-bottom: 8px;
            font-weight: bold;
            color: #334155;
        }

        select, input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            box-sizing: border-box;
        }

        button {
            width: 100%;
            margin-top: 25px;
            padding: 14px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #1d4ed8;
        }

        .success {
            background: #dcfce7;
            color: #166534;
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Make a Reservation</h1>

    <p class="subtitle">
        Enter the guest and accommodation details below.
    </p>

    <?php if ($message): ?>
        <div class="success">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label>Select Guest</label>

        <select name="guest_id" required>
            <option value="">Choose a registered guest</option>

            <?php foreach ($guests as $guest): ?>
                <option value="<?= $guest['guest_id'] ?>">
                    <?= htmlspecialchars(
                        $guest['first_name'] . ' ' . $guest['last_name']
                    ) ?>
                </option>
            <?php endforeach; ?>

        </select>

        <label>Select Room</label>

        <select name="room_id" required>
            <option value="">Choose a room</option>

            <?php foreach ($rooms as $room): ?>
                <option value="<?= $room['room_id'] ?>">
                    <?= htmlspecialchars(
                        $room['room_number'] . ' - ' .
                        $room['type_name']
                    ) ?>
                    (GHS <?= number_format($room['nightly_rate'], 2) ?>)
                </option>
            <?php endforeach; ?>

        </select>

        <label>Check-in Date</label>

        <input type="date" name="check_in"
               min="<?= date('Y-m-d') ?>" required>

        <label>Check-out Date</label>

        <input type="date" name="check_out" required>

        <button type="submit">
            Confirm Reservation
        </button>

    </form>

</div>

</body>
</html>
