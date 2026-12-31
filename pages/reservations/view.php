<?php
require_once __DIR__ . '/../../includes/db.php';

$pdo = db();

$reservation = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['reference'])) {

    $reference = trim($_GET['reference']);

    if ($reference === '') {
        $error = 'Please enter a reservation reference.';
    } else {

        $sql = "
            SELECT
                r.reservation_id,
                r.reservation_code,
                r.check_in_date,
                r.check_out_date,
                rs.status_name,
                g.first_name,
                g.last_name,
                g.email,
                g.phone,
                rm.room_number,
                rt.type_name
            FROM reservations r
            JOIN reservation_statuses rs
                ON r.reservation_status_id = rs.reservation_status_id
            JOIN reservation_guests rg
                ON r.reservation_id = rg.reservation_id
            JOIN guests g
                ON rg.guest_id = g.guest_id
            JOIN reservation_rooms rr
                ON r.reservation_id = rr.reservation_id
            JOIN rooms rm
                ON rr.room_id = rm.room_id
            JOIN room_types rt
                ON rm.room_type_id = rt.room_type_id
            WHERE r.reservation_code = ?
            AND rg.guest_role_id = (
                SELECT guest_role_id
                FROM guest_roles
                WHERE role_name = 'primary'
            )
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$reference]);

        $reservation = $stmt->fetch();

        if (!$reservation) {
            $error = 'Reservation not found. Please check the reference.';
        }
    }
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>View Reservation Details</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            padding: 30px;
        }

        .container {
            max-width: 750px;
            margin: auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
        }

        h2 {
            color: #183153;
        }

        input, button {
            padding: 12px;
            margin-top: 10px;
        }

        input {
            width: 65%;
        }

        button {
            background: #183153;
            color: white;
            border: none;
            cursor: pointer;
        }

        .details {
            margin-top: 25px;
            line-height: 2;
        }

        .error {
            color: red;
            margin-top: 15px;
        }

        .status {
            font-weight: bold;
            color: green;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>View Reservation Details</h2>

    <form method="GET">
        <label>Reservation Reference</label><br>

        <input
            type="text"
            name="reference"
            placeholder="Enter reservation reference"
            required
        >

        <button type="submit">Search</button>
    </form>

    <?php if ($error): ?>
        <p class="error"><?= e($error) ?></p>
    <?php endif; ?>

    <?php if ($reservation): ?>

        <div class="details">

            <h3>Reservation Information</h3>

            <p>
                <strong>Reference:</strong>
                <?= e($reservation['reservation_code']) ?>
            </p>

            <p>
                <strong>Guest Name:</strong>
                <?= e($reservation['first_name'] . ' ' . $reservation['last_name']) ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= e($reservation['email']) ?>
            </p>

            <p>
                <strong>Phone:</strong>
                <?= e($reservation['phone']) ?>
            </p>

            <p>
                <strong>Room Number:</strong>
                <?= e($reservation['room_number']) ?>
            </p>

            <p>
                <strong>Room Type:</strong>
                <?= e($reservation['type_name']) ?>
            </p>

            <p>
                <strong>Check-in:</strong>
                <?= e($reservation['check_in_date']) ?>
            </p>

            <p>
                <strong>Check-out:</strong>
                <?= e($reservation['check_out_date']) ?>
            </p>

            <p>
                <strong>Status:</strong>
                <span class="status">
                    <?= e($reservation['status_name']) ?>
                </span>
            </p>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
