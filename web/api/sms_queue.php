<?php
declare(strict_types=1);

define('APP_INIT', true);
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$actor = requireHardwareOrStaffAuth(['admin', 'teacher']);

try {
    $pdo = getDb();

    // GET: Laptop USB SMS Dongle bridge polls queued messages to transmit via SIM7600G-H AT commands
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $limit = max(1, min(25, (int) ($_GET['limit'] ?? 10)));

        $pdo->beginTransaction();
        // Reset stale 'Sending' jobs stuck > 3 minutes back to 'Queued'
        $pdo->exec(
            'UPDATE sms_logs
             SET status = "Queued"
             WHERE status = "Sending" AND TIMESTAMPDIFF(MINUTE, queued_at, NOW()) >= 3'
        );

        $stmt = $pdo->prepare(
            "SELECT id, student_id, recipient_name, recipient_phone, notification_type, message_content, retry_count
             FROM sms_logs
             WHERE status = 'Queued'
             ORDER BY id ASC
             LIMIT {$limit}
             FOR UPDATE"
        );
        $stmt->execute();
        $jobs = $stmt->fetchAll();

        if (!empty($jobs)) {
            $ids = array_map(static fn(array $r): int => (int) $r['id'], $jobs);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $upd = $pdo->prepare("UPDATE sms_logs SET status = 'Sending' WHERE id IN ({$placeholders})");
            $upd->execute($ids);
        }
        $pdo->commit();

        echo json_encode(['ok' => true, 'count' => count($jobs), 'messages' => $jobs]);
        exit;
    }

    // POST: Update SMS delivery result from USB modem OR re-queue failed SMS from dashboard
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $rawBody = file_get_contents('php://input') ?: '';
        $json = json_decode($rawBody, true);
        $payload = is_array($json) ? $json : $_POST;

        $action = strtolower(trim((string) ($payload['action'] ?? 'report')));
        $smsId  = (int) ($payload['sms_id'] ?? 0);

        if ($action === 'retry_all_failed') {
            $count = $pdo->exec('UPDATE sms_logs SET status = "Queued", modem_response = "Re-queued manually" WHERE status = "Failed"');
            echo json_encode(['ok' => true, 'requeued' => (int) $count]);
            exit;
        }

        if ($smsId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Valid sms_id is required.']);
            exit;
        }

        if ($action === 'retry') {
            $stmt = $pdo->prepare('UPDATE sms_logs SET status = "Queued", modem_response = "Re-queued by staff" WHERE id = ?');
            $stmt->execute([$smsId]);
            echo json_encode(['ok' => true, 'sms_id' => $smsId, 'status' => 'Queued']);
            exit;
        }

        $status = ucfirst(strtolower(trim((string) ($payload['status'] ?? 'Failed'))));
        if (!in_array($status, ['Sent', 'Failed', 'Queued'], true)) {
            $status = 'Failed';
        }
        $modemResp = substr(trim((string) ($payload['modem_response'] ?? '')), 0, 255);

        if ($status === 'Sent') {
            $stmt = $pdo->prepare(
                'UPDATE sms_logs SET status = "Sent", modem_response = ?, sent_at = NOW() WHERE id = ?'
            );
            $stmt->execute([$modemResp ?: 'AT+CMGS OK', $smsId]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE sms_logs SET status = ?, modem_response = ?, retry_count = retry_count + 1 WHERE id = ?'
            );
            $stmt->execute([$status, $modemResp ?: 'Modem send error', $smsId]);
        }

        echo json_encode(['ok' => true, 'sms_id' => $smsId, 'status' => $status]);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'SMS queue error.', 'detail' => $e->getMessage()]);
}
