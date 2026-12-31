<?php

require_once __DIR__ . '/../../includes/db.php';

$pdo = db();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $reservationId = (int)($_POST['reservation_id'] ?? 0);

    if ($reservationId <= 0) {
        die('Invalid reservation ID.');
    }

    try {

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            DELETE FROM reservation_rooms
            WHERE reservation_id = ?
        ");
        $stmt->execute([$reservationId]);

        $stmt = $pdo->prepare("
            DELETE FROM reservation_guests
            WHERE reservation_id = ?
        ");
        $stmt->execute([$reservationId]);

        $stmt = $pdo->prepare("
            DELETE FROM reservations
            WHERE reservation_id = ?
        ");
        $stmt->execute([$reservationId]);

        if ($stmt->rowCount() === 0) {
            throw new Exception('Reservation not found.');
        }

        $pdo->commit();

        header('Location: index.php?deleted=1');
        exit;

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $error = $e->getMessage();
    }
}

?>
