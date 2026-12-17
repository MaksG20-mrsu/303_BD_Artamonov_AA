<?php
declare(strict_types=1);

function qualifiedMasters(PDO $db, int $serviceId, string $day): array
{
    $stmt = $db->prepare(
        "SELECT m.id, trim(m.last_name || ' ' || m.first_name || ' ' || m.patronymic) AS full_name
         FROM masters AS m
         JOIN master_services AS ms ON ms.master_id = m.id
         WHERE ms.service_id = :service_id AND m.hired_on <= :day
           AND (m.dismissed_on IS NULL OR m.dismissed_on >= :day)
         ORDER BY m.last_name, m.first_name, m.id"
    );
    $stmt->execute(['service_id' => $serviceId, 'day' => $day]);
    return $stmt->fetchAll();
}

/**
 * Return start => end for slots which fit in a single shift without overlap.
 * Slot starts are offered every 15 minutes.
 */
function availableSlots(PDO $db, int $serviceId, int $masterId, string $day): array
{
    if (findById(qualifiedMasters($db, $serviceId, $day), $masterId) === null) {
        return [];
    }

    $stmt = $db->prepare('SELECT duration_minutes FROM services WHERE id = ?');
    $stmt->execute([$serviceId]);
    $duration = (int) $stmt->fetchColumn();
    if ($duration <= 0) {
        return [];
    }

    $dayStart = new DateTimeImmutable($day . ' 00:00');
    $dayEnd = $dayStart->modify('+1 day');
    $now = stationNow($db);

    $stmt = $db->prepare(
        'SELECT starts_at, ends_at FROM work_shifts
         WHERE master_id = ? AND starts_at < ? AND ends_at > ?
         ORDER BY starts_at'
    );
    $stmt->execute([$masterId, $dayEnd->format('Y-m-d H:i'), $dayStart->format('Y-m-d H:i')]);
    $shifts = $stmt->fetchAll();

    $stmt = $db->prepare(
        'SELECT starts_at, ends_at FROM appointments
         WHERE master_id = ? AND is_cancelled = 0 AND starts_at < ? AND ends_at > ?'
    );
    // A service beginning on the selected day can occupy time on the next day.
    $stmt->execute([$masterId, $dayEnd->modify('+1 day')->format('Y-m-d H:i'), $dayStart->format('Y-m-d H:i')]);
    $busy = $stmt->fetchAll();

    $slots = [];
    foreach ($shifts as $shift) {
        $shiftStart = new DateTimeImmutable($shift['starts_at']);
        $shiftEnd = new DateTimeImmutable($shift['ends_at']);
        $cursor = max($shiftStart, $dayStart);

        while ($cursor < $dayEnd) {
            $end = $cursor->modify('+' . $duration . ' minutes');
            if ($end > $shiftEnd) {
                break;
            }
            $startText = $cursor->format('Y-m-d H:i');
            $endText = $end->format('Y-m-d H:i');
            $free = $cursor >= $now;
            foreach ($busy as $appointment) {
                if ($startText < $appointment['ends_at'] && $endText > $appointment['starts_at']) {
                    $free = false;
                    break;
                }
            }
            if ($free) {
                $slots[$startText] = $endText;
            }
            $cursor = $cursor->modify('+15 minutes');
        }
    }

    return $slots;
}
