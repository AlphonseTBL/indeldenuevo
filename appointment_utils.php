<?php

function sync_finalized_citas(mysqli $mysqli): void {
    $sql = "UPDATE citas
            SET estatus = 3
            WHERE estatus = 2
              AND fecha_cita IS NOT NULL
              AND fecha_cita < NOW()";
    $mysqli->query($sql);
}

function student_has_upcoming_cita(mysqli $mysqli, int $studentUserId): bool {
    $stmt = $mysqli->prepare(
        "SELECT id
         FROM citas
         WHERE id_usuario = ?
           AND estatus = 2
           AND fecha_cita IS NOT NULL
           AND fecha_cita >= NOW()
         ORDER BY fecha_cita ASC
         LIMIT 1"
    );
    $stmt->bind_param('i', $studentUserId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return !empty($row);
}

function format_student_notification_message(string $eventType, string $justification, ?string $newDateTime): string {
    if($eventType === 'reagendada'){
        $base = 'Tu cita fue reagendada';
        if($newDateTime){
            $base .= ' para ' . $newDateTime;
        }
        return $base . '. Justificacion: ' . $justification;
    }
    if($eventType === 'cancelada'){
        return 'Tu cita fue cancelada por el personal. Justificacion: ' . $justification;
    }
    return $justification;
}
