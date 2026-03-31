<?php
/* Copyright (C) 2026 */

require_once DOL_DOCUMENT_ROOT . '/core/class/commonobject.class.php';

/**
 * CongesRH leave request object.
 */
class CongesRHRequest extends CommonObject
{
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_SUBMITTED = 'SUBMITTED';
    public const STATUS_MANAGER_APPROVED = 'MANAGER_APPROVED';
    public const STATUS_MANAGER_REJECTED = 'MANAGER_REJECTED';
    public const STATUS_RH_APPROVED = 'RH_APPROVED';
    public const STATUS_RH_REJECTED = 'RH_REJECTED';
    public const STATUS_CANCELLED = 'CANCELLED';

    /** @var string */
    public $element = 'congesrh_request';

    /** @var string */
    public $table_element = 'congesrh_request';

    /** @var int */
    public $entity;
    public $ref;
    public $fk_user;
    public $fk_manager;
    public $fk_rh_user;
    public $date_start;
    public $date_end;
    public $halfday_start = 0;
    public $halfday_end = 0;
    public $nb_days = 0.0;
    public $reason;
    public $justification_text;
    public $justification_url;
    public $status = self::STATUS_DRAFT;
    public $manager_status_date;
    public $rh_status_date;
    public $manager_comment;
    public $rh_comment;
    public $overlap_count = 0;
    public $is_prolonged = 0;
    public $policy_snapshot;
    public $date_creation;
    public $tms;
    public $fk_user_creat;
    public $fk_user_modif;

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
     * Create object in database.
     *
     * @param User $user User creating object.
     * @return int
     */
    public function create($user)
    {
        global $conf;

        $this->entity = (int) $conf->entity;
        $this->fk_user = (int) $this->fk_user;
        $this->fk_manager = !empty($this->fk_manager) ? (int) $this->fk_manager : null;
        $this->fk_rh_user = !empty($this->fk_rh_user) ? (int) $this->fk_rh_user : null;
        $this->status = $this->status ?: self::STATUS_DRAFT;
        $this->ref = $this->ref ?: $this->generateRef();
        $this->date_creation = dol_now();
        $this->fk_user_creat = (int) $user->id;

        $sql = "INSERT INTO " . MAIN_DB_PREFIX . $this->table_element . " (";
        $sql .= "entity, ref, fk_user, fk_manager, fk_rh_user, date_start, date_end, halfday_start, halfday_end,";
        $sql .= "nb_days, reason, justification_text, justification_url, status, overlap_count, is_prolonged,";
        $sql .= "policy_snapshot, date_creation, fk_user_creat";
        $sql .= ") VALUES (";
        $sql .= (int) $this->entity . ", ";
        $sql .= "'" . $this->db->escape($this->ref) . "', ";
        $sql .= (int) $this->fk_user . ", ";
        $sql .= ($this->fk_manager === null ? "NULL" : (int) $this->fk_manager) . ", ";
        $sql .= ($this->fk_rh_user === null ? "NULL" : (int) $this->fk_rh_user) . ", ";
        $sql .= "'" . $this->db->idate($this->date_start) . "', ";
        $sql .= "'" . $this->db->idate($this->date_end) . "', ";
        $sql .= (int) $this->halfday_start . ", ";
        $sql .= (int) $this->halfday_end . ", ";
        $sql .= price2num($this->nb_days) . ", ";
        $sql .= "'" . $this->db->escape((string) $this->reason) . "', ";
        $sql .= ($this->justification_text === null ? "NULL" : "'" . $this->db->escape($this->justification_text) . "'") . ", ";
        $sql .= ($this->justification_url === null ? "NULL" : "'" . $this->db->escape($this->justification_url) . "'") . ", ";
        $sql .= "'" . $this->db->escape($this->status) . "', ";
        $sql .= (int) $this->overlap_count . ", ";
        $sql .= (int) $this->is_prolonged . ", ";
        $sql .= ($this->policy_snapshot === null ? "NULL" : "'" . $this->db->escape($this->policy_snapshot) . "'") . ", ";
        $sql .= "'" . $this->db->idate($this->date_creation) . "', ";
        $sql .= (int) $this->fk_user_creat;
        $sql .= ")";

        $res = $this->db->query($sql);
        if (!$res) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        $this->id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX . $this->table_element);
        return $this->id;
    }

    /**
     * Fetch object by id or ref.
     *
     * @param int $id Row id.
     * @param string $ref Reference.
     * @return int
     */
    public function fetch($id, $ref = '')
    {
        global $conf;

        $sql = "SELECT rowid, entity, ref, fk_user, fk_manager, fk_rh_user, date_start, date_end, halfday_start, halfday_end,";
        $sql .= "nb_days, reason, justification_text, justification_url, status, manager_status_date, rh_status_date,";
        $sql .= "manager_comment, rh_comment, overlap_count, is_prolonged, policy_snapshot, date_creation, tms, fk_user_creat, fk_user_modif";
        $sql .= " FROM " . MAIN_DB_PREFIX . $this->table_element;
        $sql .= " WHERE entity = " . (int) $conf->entity;
        if (!empty($id)) {
            $sql .= " AND rowid = " . (int) $id;
        } else {
            $sql .= " AND ref = '" . $this->db->escape($ref) . "'";
        }

        $res = $this->db->query($sql);
        if (!$res) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        if ($this->db->num_rows($res) < 1) {
            return 0;
        }

        $obj = $this->db->fetch_object($res);
        foreach (get_object_vars($obj) as $k => $v) {
            $this->$k = $v;
        }
        $this->id = (int) $obj->rowid;

        return 1;
    }

    /**
     * Update row.
     *
     * @param User $user Modifier.
     * @return int
     */
    public function update($user)
    {
        $sql = "UPDATE " . MAIN_DB_PREFIX . $this->table_element . " SET ";
        $sql .= "fk_manager = " . ($this->fk_manager ? (int) $this->fk_manager : "NULL") . ", ";
        $sql .= "fk_rh_user = " . ($this->fk_rh_user ? (int) $this->fk_rh_user : "NULL") . ", ";
        $sql .= "status = '" . $this->db->escape($this->status) . "', ";
        $sql .= "manager_status_date = " . (!empty($this->manager_status_date) ? "'" . $this->db->idate($this->manager_status_date) . "'" : "NULL") . ", ";
        $sql .= "rh_status_date = " . (!empty($this->rh_status_date) ? "'" . $this->db->idate($this->rh_status_date) . "'" : "NULL") . ", ";
        $sql .= "manager_comment = " . ($this->manager_comment !== null ? "'" . $this->db->escape($this->manager_comment) . "'" : "NULL") . ", ";
        $sql .= "rh_comment = " . ($this->rh_comment !== null ? "'" . $this->db->escape($this->rh_comment) . "'" : "NULL") . ", ";
        $sql .= "fk_user_modif = " . (int) $user->id;
        $sql .= " WHERE rowid = " . (int) $this->id;

        $res = $this->db->query($sql);
        if (!$res) {
            $this->error = $this->db->lasterror();
            return -1;
        }
        return 1;
    }

    /**
     * Write a history row.
     *
     * @param string $fromStatus Old status.
     * @param string $toStatus New status.
     * @param int $actionBy Actor user id.
     * @param string $note Optional note.
     * @param string $channel Action source.
     * @param array<string,mixed> $payload Metadata payload.
     * @return int
     */
    public function addHistory($fromStatus, $toStatus, $actionBy, $note = '', $channel = 'system', array $payload = array())
    {
        global $conf;

        $sql = "INSERT INTO " . MAIN_DB_PREFIX . "congesrh_history (";
        $sql .= "entity, fk_request, status_from, status_to, action_by, action_note, action_channel, payload, date_action";
        $sql .= ") VALUES (";
        $sql .= (int) $conf->entity . ", ";
        $sql .= (int) $this->id . ", ";
        $sql .= ($fromStatus !== null ? "'" . $this->db->escape($fromStatus) . "'" : "NULL") . ", ";
        $sql .= "'" . $this->db->escape($toStatus) . "', ";
        $sql .= (int) $actionBy . ", ";
        $sql .= ($note !== '' ? "'" . $this->db->escape($note) . "'" : "NULL") . ", ";
        $sql .= "'" . $this->db->escape($channel) . "', ";
        $sql .= (!empty($payload) ? "'" . $this->db->escape(json_encode($payload)) . "'" : "NULL") . ", ";
        $sql .= "'" . $this->db->idate(dol_now()) . "'";
        $sql .= ")";

        $res = $this->db->query($sql);
        if (!$res) {
            $this->error = $this->db->lasterror();
            return -1;
        }
        return (int) $this->db->last_insert_id(MAIN_DB_PREFIX . 'congesrh_history');
    }

    /**
     * Generate request reference.
     *
     * @return string
     */
    private function generateRef()
    {
        return 'CRH-' . dol_print_date(dol_now(), '%Y%m%d%H%M%S') . '-' . (string) mt_rand(100, 999);
    }
}
