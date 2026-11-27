<?php
require_once __DIR__ . '/CreationalPatterns.php';
require_once __DIR__ . '/StructuralAdapters.php';

interface QueueObserver {
    public function update(array $appointment, string $eventType, string $actor): void;
}

class ReminderNotificationObserver implements QueueObserver {
    public function update(array $appointment, string $eventType, string $actor): void {
        $adapter = new SmsReminderAdapter();
        $msg = "MedQueue Alert: Hello {$appointment['patient_name']}, Queue #{$appointment['queue_number']} status is now '{$appointment['status']}' ({$appointment['department']}).";
        $adapter->sendScheduleAlert($appointment['patient_phone'], $msg);
    }
}

class DatabaseAuditObserver implements QueueObserver {
    public function update(array $appointment, string $eventType, string $actor): void {
        $conn = DatabaseSingleton::getInstance()->getConnection();
        $desc = "[{$appointment['queue_number']}] {$appointment['patient_name']} | Status: {$appointment['status']} | SMS Alert Triggered";
        $stmt = $conn->prepare("INSERT INTO audit_logs (event_type, description, triggered_by) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $eventType, $desc, $actor);
        $stmt->execute();
    }
}

class AppointmentQueueSubject {
    private array $observers = [];

    public function attach(QueueObserver $observer): void {
        $this->observers[] = $observer;
    }

    public function notify(array $appointment, string $eventType, string $actor): void {
        foreach ($this->observers as $observer) {
            $observer->update($appointment, $eventType, $actor);
        }
    }
}
?>