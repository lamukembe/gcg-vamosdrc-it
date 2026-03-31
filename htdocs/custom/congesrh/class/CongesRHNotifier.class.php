<?php
/* Copyright (C) 2026 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * Notification helper (push + email) for CongesRH.
 */
class CongesRHNotifier
{
    /** @var DoliDB */
    private $db;

    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Queue notifications and optionally send immediate email.
     *
     * @param CongesRHRequest $request Request object.
     * @param array<int,int> $userIds Recipients.
     * @param string $eventCode Event code.
     * @param array<string,mixed> $payload Event payload.
     * @return void
     */
    public function notifyUsers(CongesRHRequest $request, array $userIds, $eventCode, array $payload = array())
    {
        $payload['event_code'] = $eventCode;
        $payload['request_id'] = (int) $request->id;
        $payload['request_ref'] = (string) $request->ref;
        $payload['request_status'] = (string) $request->status;

        foreach ($userIds as $userId) {
            $uid = (int) $userId;
            if ($uid <= 0) {
                continue;
            }

            if ((int) getDolGlobalInt('CONGESRH_NOTIFICATION_PUSH', 1) === 1) {
                $this->queueNotification((int) $request->id, $uid, 'PUSH', null, $payload);
            }
            if ((int) getDolGlobalInt('CONGESRH_NOTIFICATION_EMAIL', 1) === 1) {
                $email = $this->getUserEmail($uid);
                if ($email !== '') {
                    $this->queueNotification((int) $request->id, $uid, 'EMAIL', $email, $payload);
                    $this->sendEmail($email, $eventCode, $payload);
                }
            }
        }
    }

    /**
     * Queue one notification row.
     *
     * @param int $requestId Request id.
     * @param int $userId User id.
     * @param string $channel Channel (PUSH|EMAIL).
     * @param string|null $target Address/device token.
     * @param array<string,mixed> $payload Payload.
     * @return int
     */
    private function queueNotification($requestId, $userId, $channel, $target, array $payload)
    {
        global $conf;

        $sql = "INSERT INTO " . MAIN_DB_PREFIX . "congesrh_notification (";
        $sql .= "entity, fk_request, fk_user, channel, target, payload, status, date_creation";
        $sql .= ") VALUES (";
        $sql .= (int) $conf->entity . ", ";
        $sql .= (int) $requestId . ", ";
        $sql .= (int) $userId . ", ";
        $sql .= "'" . $this->db->escape($channel) . "', ";
        $sql .= ($target !== null ? "'" . $this->db->escape($target) . "'" : "NULL") . ", ";
        $sql .= "'" . $this->db->escape(json_encode($payload)) . "', ";
        $sql .= "'QUEUED', ";
        $sql .= "'" . $this->db->idate(dol_now()) . "'";
        $sql .= ")";

        $res = $this->db->query($sql);
        if (!$res) {
            return -1;
        }
        return (int) $this->db->last_insert_id(MAIN_DB_PREFIX . "congesrh_notification");
    }

    /**
     * Send email notification using Dolibarr helper.
     *
     * @param string $email Recipient.
     * @param string $eventCode Event.
     * @param array<string,mixed> $payload Payload.
     * @return void
     */
    private function sendEmail($email, $eventCode, array $payload)
    {
        require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';
        global $conf, $langs;

        $subject = '[CongesRH] ' . $eventCode;
        $message = "Notification CongesRH\n\n";
        if (!empty($payload['message'])) {
            $message .= (string) $payload['message'] . "\n";
        }
        $message .= "Ref demande: " . ($payload['request_ref'] ?? '-') . "\n";
        $message .= "Statut: " . ($payload['request_status'] ?? '-') . "\n";
        $message .= "Date: " . dol_print_date(dol_now(), 'dayhour') . "\n";

        $mail = new CMailFile(
            $subject,
            $email,
            $conf->global->MAIN_INFO_SOCIETE_MAIL ?: '',
            $message,
            array(),
            array(),
            array(),
            '',
            '',
            0,
            -1
        );
        if ($mail->sendfile()) {
            $this->markLastEmailNotificationSent($email);
        }
    }

    /**
     * Mark latest queued email as sent for recipient.
     *
     * @param string $email Recipient email.
     * @return void
     */
    private function markLastEmailNotificationSent($email)
    {
        global $conf;
        $emailEscaped = $this->db->escape($email);
        $sql = "UPDATE " . MAIN_DB_PREFIX . "congesrh_notification";
        $sql .= " SET status = 'SENT', date_sent = '" . $this->db->idate(dol_now()) . "'";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND channel = 'EMAIL'";
        $sql .= " AND target = '" . $emailEscaped . "'";
        $sql .= " AND status = 'QUEUED'";
        $sql .= " ORDER BY rowid DESC LIMIT 1";
        $this->db->query($sql);
    }

    /**
     * Return user email.
     *
     * @param int $userId User id.
     * @return string
     */
    private function getUserEmail($userId)
    {
        $sql = "SELECT email FROM " . MAIN_DB_PREFIX . "user WHERE rowid = " . (int) $userId;
        $res = $this->db->query($sql);
        if (!$res || $this->db->num_rows($res) < 1) {
            return '';
        }
        $obj = $this->db->fetch_object($res);
        return trim((string) ($obj->email ?? ''));
    }
}
