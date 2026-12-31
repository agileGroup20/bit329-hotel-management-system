<?php
require_once __DIR__ . '/../../includes/db.php';

$pdo = db();
$error = '';
$message = '';

$id = (int)($_GET['id'] ?? $_POST['reservation_id'] ?? 0);

if ($id <= 0) {
    die('Invalid reservation ID.');
}

$stmt = $pdo->prepare("
    SELECT r.*, rg.guest_id, rr.room_id
    FROM reservations r
    JOIN reservation_guests rg ON r.reservation_id = rg.reservation_id
    JOIN guest_roles gr ON rg.guest_role_id = gr.guest_role_id
    JOIN reservation_rooms rr ON r.reservation_id = rr.reservation_id
    WHERE r.reservation_id = ?
    AND gr.role_name = 'primary'
    LIMIT 1
");
$stmt->execute([$id]);
$reservation = $stmt->fetch();

if (!$reservation) {
    die('Reservation not found.');
}

$guests = $pdo->query("
    SELECT guest_id, first_name, last_name
    FROM guests
    WHERE is_active = 1
    ORDER BY first_name
")->fetchAll();

$rooms = $pdo->query("
    SELECT room_id, room_number
    FROM rooms
    WHERE is_active = 1
")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $guestId = (int)$_POST['guest_id'];
    $roomId = (int)$_POST['room_id'];
    $checkIn = $_POST['check_in'];
    $checkOut = $_POST['check_out'];

    if ($guestId <= 0 || $roomId <= 0 ||
        $checkIn === '' || $checkOut === '') {
        $error = 'Please complete all fields.';
    } elseif ($checkOut <= $checkIn) {
        $error = 'Check-out must be after check-in.';
    } else {

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT r.nightly_rate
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
                    AND res.reservation_id <> ?
                    AND st.status_name <> 'cancelled'
                    AND res.check_in_date < ?
                    AND res.check_out_date > ?
                )
                FOR UPDATE
            ");

            $stmt->execute([
                $roomId, $id, $checkOut, $checkIn
            ]);

            $room = $stmt->fetch();

            if (!$room) {
                throw new Exception('Room is unavailable for these dates.');
            }

            $stmt = $pdo->prepare("
                UPDATE reservations
                SET check_in_date = ?,
                    check_out_date = ?
                WHERE reservation_id = ?
            ");
            $stmt->execute([$checkIn, $checkOut, $id]);

            $stmt = $pdo->prepare("
                UPDATE reservation_guests
                SET guest_id = ?
                WHERE reservation_id = ?
                AND guest_role_id = (
                    SELECT guest_role_id
                    FROM guest_roles
                    WHERE role_name = 'primary'
                )
            ");
            $stmt->execute([$guestId, $id]);

            $stmt = $pdo->prepare("
                UPDATE reservation_rooms
                SET room_id = ?,
                    agreed_nightly_rate = ?
                WHERE reservation_id = ?
            ");
            $stmt->execute([$roomId, $room['nightly_rate'], $id]);

            $pdo->commit();

            header("Location: view.php?id=" . $id);
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $e->getMessage();
        }
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Reservation</title>
</head>
<body>

<h2>Edit Reservation Details</h2>

<?php if ($error): ?>
    <p style="color:red"><?= e($error) ?></p>
<?php endif; ?>

<form method="POST">

    <input type="hidden" name="reservation_id"
           value="<?= $id ?>">

    <label>Select Guest</label><br>

    <select name="guest_id" required>
        <?php foreach ($guests as $guest): ?>
            <option value="<?= $guest['guest_id'] ?>"
                <?= $guest['guest_id'] == $reservation['guest_id']
                    ? 'selected' : '' ?>>
                <?= e($guest['first_name'] . ' ' .
                      $guest['last_name']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <br><br>

    <label>Select Room</label><br>

    <select name="room_id" required>
        <?php foreach ($rooms as $room): ?>
            <option value="<?= $room['room_id'] ?>"
                <?= $room['room_id'] == $reservation['room_id']
                    ? 'selected' : '' ?>>
                <?= e($room['room_number']) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <br><br>

    <label>Check-in Date</label><br>

    <input type="date" name="check_in"
        value="<?= e($reservation['check_in_date']) ?>"
        required>

    <br><br>

    <label>Check-out Date</label><br>

    <input type="date" name="check_out"
        value="<?= e($reservation['check_out_date']) ?>"
        required>

    <br><br>

    <button type="submit">Update Reservation</button>

</form>

</body>
</html>
