<?php
/* Copyright (C) 2026 */

require_once __DIR__ . '/CongesRHRequest.class.php';
require_once __DIR__ . '/CongesRHNotifier.class.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';

/**
 * Business service for CongesRH requests.
 */
class CongesRHService
{
    /** @var DoliDB */
    private $db;

    /** @var CongesRHNotifier */
    private $notifier;

    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct($db)
    {
        $this->db = $db;
        $this->notifier = new CongesRHNotifier($db);
    }

    /**
     * Submit a leave request from mobile app.
     *
     * @param User $actor User submitting the request.
     * @param array<string,mixed> $data Request payload.
     * @param string $channel Submission channel.
     * @return array<string,mixed>
     */
    public function submitRequest(User $actor, array $data, $channel = 'mobile')
    {
        global $conf;

        $fkUser = (int) ($data['fk_user'] ?? $actor->id);
        $dateStart = $this->normalizeDateInput($data['date_start'] ?? '');
        $dateEnd = $this->normalizeDateInput($data['date_end'] ?? '');
        $halfdayStart = !empty($data['halfday_start']) ? 1 : 0;
        $halfdayEnd = !empty($data['halfday_end']) ? 1 : 0;
        $reason = trim((string) ($data['reason'] ?? ''));
        $justificationText = isset($data['justification_text']) ? trim((string) $data['justification_text']) : null;
        $justificationUrl = isset($data['justification_url']) ? trim((string) $data['justification_url']) : null;

        if ($fkUser <= 0) {
            throw new RuntimeException('Utilisateur demandeur invalide.');
        }
        if (empty($dateStart) || empty($dateEnd)) {
            throw new RuntimeException('Les dates de debut et de fin sont obligatoires.');
        }
        if ($dateEnd < $dateStart) {
            throw new RuntimeException('La date de fin doit etre superieure ou egale a la date de debut.');
        }
        if ($reason === '') {
            throw new RuntimeException('Le motif de la demande est obligatoire.');
        }
        if (($justificationText === null || $justificationText === '') && ($justificationUrl === null || $justificationUrl === '')) {
            throw new RuntimeException('Une justification (texte ou piece jointe) est obligatoire.');
        }

        $nbDays = $this->computeWorkingDays($dateStart, $dateEnd, $halfdayStart, $halfdayEnd);
        if ($nbDays <= 0) {
            throw new RuntimeException('La demande ne contient aucun jour ouvrable a poser.');
        }

        $hierarchy = $this->getHierarchy($fkUser);
        $fkManager = (int) ($hierarchy['fk_manager'] ?? 0);
        $fkRhUser = (int) ($hierarchy['fk_rh_user'] ?? 0);
        $autoDirectRh = !empty($hierarchy['auto_direct_rh']);
        $requireManager = (int) getDolGlobalInt('CONGESRH_REQUIRE_MANAGER', 1);

        if ($fkRhUser <= 0) {
            $fallbackRh = (int) getDolGlobalInt('CONGESRH_DEFAULT_RH_USER', 0);
            if ($fallbackRh > 0) {
                $fkRhUser = $fallbackRh;
            }
        }
        if ($fkRhUser <= 0) {
            throw new RuntimeException('Aucun responsable RH defini pour cet employe.');
        }
        if ($requireManager && $fkManager <= 0) {
            // Cas limite: employe sans manager, on bascule vers validation RH directe.
            $autoDirectRh = true;
        }

        $year = (int) date('Y', strtotime($dateStart));
        $balance = $this->getUserBalance($fkUser, $year);
        if ($nbDays > (float) $balance['available']) {
            throw new RuntimeException('Solde insuffisant: disponible ' . $balance['available'] . ' jours.');
        }

        $this->enforceSpecificPolicies($fkUser, $dateStart, $nbDays, $justificationUrl);

        $this->db->begin();
        $lockName = 'congesrh_submit_user_' . $fkUser;
        $hasAdvisoryLock = false;

        try {
            $hasAdvisoryLock = $this->acquireAdvisoryLock($lockName, 10);
            if (!$hasAdvisoryLock) {
                throw new RuntimeException('Impossible de traiter la demande en ce moment. Veuillez reessayer.');
            }
            $this->lockUserRequests($fkUser, (int) $conf->entity);
            $overlapCount = $this->countOverlaps($fkUser, $dateStart, $dateEnd);
            if ($overlapCount > 0) {
                throw new RuntimeException('Demande en conflit avec un conge existant ou en cours de validation.');
            }

            $request = new CongesRHRequest($this->db);
            $request->fk_user = $fkUser;
            $request->fk_manager = ($fkManager > 0 ? $fkManager : null);
            $request->fk_rh_user = ($fkRhUser > 0 ? $fkRhUser : null);
            $request->date_start = strtotime($dateStart . ' 00:00:00');
            $request->date_end = strtotime($dateEnd . ' 00:00:00');
            $request->halfday_start = $halfdayStart;
            $request->halfday_end = $halfdayEnd;
            $request->nb_days = $nbDays;
            $request->reason = $reason;
            $request->justification_text = $justificationText;
            $request->justification_url = $justificationUrl;
            $request->status = CongesRHRequest::STATUS_SUBMITTED;
            $request->overlap_count = $overlapCount;
            $request->is_prolonged = ($nbDays >= (float) getDolGlobalInt('CONGESRH_PROLONGED_THRESHOLD', 10)) ? 1 : 0;
            $request->policy_snapshot = json_encode(array(
                'annual_quota' => (float) getDolGlobalInt('CONGESRH_ANNUAL_QUOTA', 25),
                'max_carryover' => (float) getDolGlobalInt('CONGESRH_MAX_CARRYOVER', 10),
                'require_manager' => $requireManager,
                'auto_direct_rh' => $autoDirectRh ? 1 : 0,
            ));

            $id = $request->create($actor);
            if ($id < 1) {
                throw new RuntimeException($request->error ?: 'Erreur de creation de la demande.');
            }
            $request->id = $id;
            $request->addHistory(null, CongesRHRequest::STATUS_SUBMITTED, (int) $actor->id, 'Soumission de la demande', $channel);

            if ($requireManager && $fkManager > 0) {
                $this->notifier->notifyUsers($request, array($fkManager), 'MANAGER_REVIEW_REQUIRED', array(
                    'message' => 'Nouvelle demande de conge a valider.',
                ));
            } else {
                $request->status = CongesRHRequest::STATUS_MANAGER_APPROVED;
                $request->manager_comment = 'Bypass automatique manager (politique RH ou hierarchie incomplete).';
                $request->manager_status_date = dol_now();
                $up = $request->update($actor);
                if ($up < 0) {
                    throw new RuntimeException($request->error ?: 'Erreur bypass manager.');
                }
                $request->addHistory(
                    CongesRHRequest::STATUS_SUBMITTED,
                    CongesRHRequest::STATUS_MANAGER_APPROVED,
                    (int) $actor->id,
                    'Bypass automatique manager',
                    'system'
                );
            }

            $this->notifier->notifyUsers($request, array($fkUser), 'REQUEST_SUBMITTED', array(
                'message' => 'Votre demande de conge a ete soumise.',
            ));

            if ($request->status === CongesRHRequest::STATUS_MANAGER_APPROVED) {
                $this->notifier->notifyUsers($request, array($fkRhUser), 'RH_REVIEW_REQUIRED', array(
                    'message' => 'Nouvelle demande de conge a valider par RH.',
                ));
            }

            $this->db->commit();
            if ($hasAdvisoryLock) {
                $this->releaseAdvisoryLock($lockName);
            }

            return array(
                'id' => (int) $request->id,
                'ref' => $request->ref,
                'status' => $request->status,
                'nb_days' => (float) $request->nb_days,
                'is_prolonged' => (int) $request->is_prolonged,
                'balance' => $balance,
            );
        } catch (Exception $e) {
            $this->db->rollback();
            if ($hasAdvisoryLock) {
                $this->releaseAdvisoryLock($lockName);
            }
            throw $e;
        }
    }

    /**
     * Manager approval or rejection.
     *
     * @param int $requestId Request id.
     * @param User $actor Actor.
     * @param bool $approve Decision.
     * @param string $comment Optional note.
     * @param string $channel Source channel.
     * @return array<string,mixed>
     */
    public function managerDecision($requestId, User $actor, $approve, $comment = '', $channel = 'mobile')
    {
        $request = new CongesRHRequest($this->db);
        $f = $request->fetch((int) $requestId);
        if ($f <= 0) {
            throw new RuntimeException('Demande introuvable.');
        }
        if ($request->status !== CongesRHRequest::STATUS_SUBMITTED) {
            throw new RuntimeException('Demande non modifiable a cette etape.');
        }

        if (!$this->canManagerAct($request, $actor)) {
            throw new RuntimeException('Utilisateur non autorise pour validation manager.');
        }

        $old = $request->status;
        $request->status = $approve ? CongesRHRequest::STATUS_MANAGER_APPROVED : CongesRHRequest::STATUS_MANAGER_REJECTED;
        $request->manager_comment = $comment;
        $request->manager_status_date = dol_now();
        $up = $request->update($actor);
        if ($up < 0) {
            throw new RuntimeException($request->error ?: 'Erreur mise a jour decision manager.');
        }
        $request->addHistory($old, $request->status, (int) $actor->id, $comment, $channel);

        $this->notifier->notifyUsers($request, array((int) $request->fk_user), 'MANAGER_DECISION', array(
            'approved' => $approve ? 1 : 0,
            'comment' => $comment,
            'message' => $approve ? 'Demande validee par le manager.' : 'Demande refusee par le manager.',
        ));

        if ($approve && !empty($request->fk_rh_user)) {
            $this->notifier->notifyUsers($request, array((int) $request->fk_rh_user), 'RH_REVIEW_REQUIRED', array(
                'message' => 'Demande de conge en attente de validation RH.',
            ));
        }

        return array(
            'id' => (int) $request->id,
            'status' => $request->status,
        );
    }

    /**
     * RH approval or rejection.
     *
     * @param int $requestId Request id.
     * @param User $actor Actor.
     * @param bool $approve Decision.
     * @param string $comment Optional note.
     * @param string $channel Source channel.
     * @return array<string,mixed>
     */
    public function rhDecision($requestId, User $actor, $approve, $comment = '', $channel = 'mobile')
    {
        $request = new CongesRHRequest($this->db);
        $f = $request->fetch((int) $requestId);
        if ($f <= 0) {
            throw new RuntimeException('Demande introuvable.');
        }

        $canContinue = in_array($request->status, array(
            CongesRHRequest::STATUS_MANAGER_APPROVED,
            CongesRHRequest::STATUS_SUBMITTED,
        ), true);
        if (!$canContinue) {
            throw new RuntimeException('Demande non modifiable a cette etape.');
        }
        if (!$this->canRhAct($request, $actor)) {
            throw new RuntimeException('Utilisateur non autorise pour validation RH.');
        }

        if ($request->status === CongesRHRequest::STATUS_SUBMITTED && (int) getDolGlobalInt('CONGESRH_REQUIRE_MANAGER', 1) === 1) {
            if (!empty($request->fk_manager)) {
                throw new RuntimeException('Validation manager requise avant RH.');
            }
        }

        $old = $request->status;
        $request->status = $approve ? CongesRHRequest::STATUS_RH_APPROVED : CongesRHRequest::STATUS_RH_REJECTED;
        $request->rh_comment = $comment;
        $request->rh_status_date = dol_now();
        $up = $request->update($actor);
        if ($up < 0) {
            throw new RuntimeException($request->error ?: 'Erreur mise a jour decision RH.');
        }
        $request->addHistory($old, $request->status, (int) $actor->id, $comment, $channel);

        $this->notifier->notifyUsers($request, array((int) $request->fk_user), 'RH_DECISION', array(
            'approved' => $approve ? 1 : 0,
            'comment' => $comment,
            'message' => $approve ? 'Demande validee par RH.' : 'Demande refusee par RH.',
        ));

        return array(
            'id' => (int) $request->id,
            'status' => $request->status,
        );
    }

    /**
     * List requests for a user.
     *
     * @param int $fkUser User id.
     * @param string $dateFrom Optional date from Y-m-d.
     * @param string $dateTo Optional date to Y-m-d.
     * @param string $status Optional status filter.
     * @return array<int,array<string,mixed>>
     */
    public function listRequests($fkUser, $dateFrom = '', $dateTo = '', $status = '')
    {
        global $conf;

        $sql = "SELECT rowid, ref, fk_user, fk_manager, fk_rh_user, date_start, date_end, nb_days, status,";
        $sql .= " reason, justification_url, date_creation, manager_comment, rh_comment, overlap_count, is_prolonged";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_request";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        if ((int) $fkUser > 0) {
            $sql .= " AND fk_user = " . (int) $fkUser;
        }
        if ($dateFrom !== '') {
            $sql .= " AND date_end >= '" . $this->db->escape($dateFrom) . "'";
        }
        if ($dateTo !== '') {
            $sql .= " AND date_start <= '" . $this->db->escape($dateTo) . "'";
        }
        if ($status !== '') {
            $sql .= " AND status = '" . $this->db->escape($status) . "'";
        }
        $sql .= " ORDER BY date_creation DESC, rowid DESC";

        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }

        $rows = array();
        while ($obj = $this->db->fetch_object($res)) {
            $rows[] = array(
                'id' => (int) $obj->rowid,
                'ref' => $obj->ref,
                'fk_user' => (int) $obj->fk_user,
                'fk_manager' => $obj->fk_manager !== null ? (int) $obj->fk_manager : null,
                'fk_rh_user' => $obj->fk_rh_user !== null ? (int) $obj->fk_rh_user : null,
                'date_start' => $obj->date_start,
                'date_end' => $obj->date_end,
                'nb_days' => (float) $obj->nb_days,
                'status' => $obj->status,
                'reason' => $obj->reason,
                'justification_url' => $obj->justification_url,
                'date_creation' => $obj->date_creation,
                'manager_comment' => $obj->manager_comment,
                'rh_comment' => $obj->rh_comment,
                'overlap_count' => (int) $obj->overlap_count,
                'is_prolonged' => (int) $obj->is_prolonged,
            );
        }

        return $rows;
    }

    /**
     * Get history for one request.
     *
     * @param int $requestId Request id.
     * @return array<int,array<string,mixed>>
     */
    public function getHistory($requestId)
    {
        global $conf;

        $sql = "SELECT rowid, fk_request, status_from, status_to, action_by, action_note, action_channel, payload, date_action";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_history";
        $sql .= " WHERE entity = " . (int) $conf->entity . " AND fk_request = " . (int) $requestId;
        $sql .= " ORDER BY rowid ASC";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }

        $rows = array();
        while ($obj = $this->db->fetch_object($res)) {
            $rows[] = array(
                'id' => (int) $obj->rowid,
                'fk_request' => (int) $obj->fk_request,
                'status_from' => $obj->status_from,
                'status_to' => $obj->status_to,
                'action_by' => (int) $obj->action_by,
                'action_note' => $obj->action_note,
                'action_channel' => $obj->action_channel,
                'payload' => $obj->payload ? json_decode($obj->payload, true) : null,
                'date_action' => $obj->date_action,
            );
        }

        return $rows;
    }

    /**
     * Calendar dataset (approved + pending for planning).
     *
     * @param string $dateFrom Y-m-d.
     * @param string $dateTo Y-m-d.
     * @param int $fkUser Optional user filter.
     * @return array<int,array<string,mixed>>
     */
    public function getCalendarEvents($dateFrom, $dateTo, $fkUser = 0)
    {
        global $conf;

        $sql = "SELECT rowid, ref, fk_user, date_start, date_end, status, nb_days, reason";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_request";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND status IN ('" . CongesRHRequest::STATUS_SUBMITTED . "','" . CongesRHRequest::STATUS_MANAGER_APPROVED . "','" . CongesRHRequest::STATUS_RH_APPROVED . "')";
        $sql .= " AND date_end >= '" . $this->db->escape($dateFrom) . "'";
        $sql .= " AND date_start <= '" . $this->db->escape($dateTo) . "'";
        if ((int) $fkUser > 0) {
            $sql .= " AND fk_user = " . (int) $fkUser;
        }
        $sql .= " ORDER BY date_start ASC";

        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }

        $rows = array();
        while ($obj = $this->db->fetch_object($res)) {
            $rows[] = array(
                'id' => (int) $obj->rowid,
                'ref' => $obj->ref,
                'fk_user' => (int) $obj->fk_user,
                'start' => $obj->date_start,
                'end' => $obj->date_end,
                'status' => $obj->status,
                'nb_days' => (float) $obj->nb_days,
                'title' => $obj->ref . ' - ' . $obj->reason,
            );
        }
        return $rows;
    }

    /**
     * Compute balance for yearly leave.
     *
     * @param int $fkUser User id.
     * @param int $year Year.
     * @return array<string,float|int>
     */
    public function getUserBalance($fkUser, $year)
    {
        $quota = (float) getDolGlobalInt('CONGESRH_ANNUAL_QUOTA', 25);
        $maxCarry = (float) getDolGlobalInt('CONGESRH_MAX_CARRYOVER', 10);
        $takenCurrent = $this->sumApprovedDaysForYear($fkUser, $year);
        $takenPrevious = $this->sumApprovedDaysForYear($fkUser, $year - 1);
        $unusedPrevious = max(0.0, $quota - $takenPrevious);
        $carryover = min($maxCarry, $unusedPrevious);
        $available = max(0.0, ($quota + $carryover) - $takenCurrent);

        return array(
            'year' => (int) $year,
            'quota' => (float) $quota,
            'taken_current' => (float) $takenCurrent,
            'taken_previous' => (float) $takenPrevious,
            'carryover' => (float) $carryover,
            'available' => (float) $available,
        );
    }

    /**
     * Count conflicts with already existing requests.
     *
     * @param int $fkUser User id.
     * @param string $dateStart Y-m-d.
     * @param string $dateEnd Y-m-d.
     * @return int
     */
    private function countOverlaps($fkUser, $dateStart, $dateEnd)
    {
        global $conf;

        $sql = "SELECT COUNT(rowid) as nb";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_request";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND fk_user = " . (int) $fkUser;
        $sql .= " AND status IN ('" . CongesRHRequest::STATUS_SUBMITTED . "','"
            . CongesRHRequest::STATUS_MANAGER_APPROVED . "','" . CongesRHRequest::STATUS_RH_APPROVED . "')";
        $sql .= " AND date_start <= '" . $this->db->escape($dateEnd) . "'";
        $sql .= " AND date_end >= '" . $this->db->escape($dateStart) . "'";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }
        $obj = $this->db->fetch_object($res);
        return (int) ($obj->nb ?? 0);
    }

    /**
     * Sum approved days for one year.
     *
     * @param int $fkUser User id.
     * @param int $year Year.
     * @return float
     */
    private function sumApprovedDaysForYear($fkUser, $year)
    {
        global $conf;

        $dateFrom = $year . '-01-01';
        $dateTo = $year . '-12-31';
        $sql = "SELECT COALESCE(SUM(nb_days),0) as total";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_request";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND fk_user = " . (int) $fkUser;
        $sql .= " AND status = '" . CongesRHRequest::STATUS_RH_APPROVED . "'";
        $sql .= " AND date_start <= '" . $this->db->escape($dateTo) . "'";
        $sql .= " AND date_end >= '" . $this->db->escape($dateFrom) . "'";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }
        $obj = $this->db->fetch_object($res);
        return (float) ($obj->total ?? 0);
    }

    /**
     * Compute working days excluding weekends and configured holidays.
     *
     * @param string $dateStart Y-m-d.
     * @param string $dateEnd Y-m-d.
     * @param int $halfdayStart Halfday start.
     * @param int $halfdayEnd Halfday end.
     * @return float
     */
    private function computeWorkingDays($dateStart, $dateEnd, $halfdayStart, $halfdayEnd)
    {
        $holidays = $this->getHolidaysMap($dateStart, $dateEnd);
        $startTs = strtotime($dateStart . ' 00:00:00');
        $endTs = strtotime($dateEnd . ' 00:00:00');
        $total = 0.0;

        for ($dayTs = $startTs; $dayTs <= $endTs; $dayTs += 86400) {
            $isoDate = date('Y-m-d', $dayTs);
            $weekDay = (int) date('N', $dayTs);
            if ($weekDay >= 6) {
                continue;
            }
            if (isset($holidays[$isoDate])) {
                continue;
            }
            $total += 1.0;
        }

        if ($total > 0.0) {
            if ($dateEnd === $dateStart) {
                if ($halfdayStart || $halfdayEnd) {
                    $total -= 0.5;
                }
            } else {
                if ($halfdayStart) {
                    $total -= 0.5;
                }
                if ($halfdayEnd) {
                    $total -= 0.5;
                }
            }
        }

        return max(0.0, round($total, 2));
    }

    /**
     * Read holiday map between 2 dates.
     *
     * @param string $dateStart Start date.
     * @param string $dateEnd End date.
     * @return array<string,bool>
     */
    private function getHolidaysMap($dateStart, $dateEnd)
    {
        global $conf;

        $sql = "SELECT date_holiday";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_public_holiday";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND active = 1";
        $sql .= " AND date_holiday >= '" . $this->db->escape($dateStart) . "'";
        $sql .= " AND date_holiday <= '" . $this->db->escape($dateEnd) . "'";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }

        $out = array();
        while ($obj = $this->db->fetch_object($res)) {
            $out[(string) $obj->date_holiday] = true;
        }
        return $out;
    }

    /**
     * Get hierarchy line for a user.
     *
     * @param int $fkUser User id.
     * @return array<string,mixed>
     */
    private function getHierarchy($fkUser)
    {
        global $conf;

        $sql = "SELECT fk_manager, fk_rh_user, auto_direct_rh";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_user_hierarchy";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND fk_user = " . (int) $fkUser;
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }
        if ($this->db->num_rows($res) < 1) {
            return array('fk_manager' => null, 'fk_rh_user' => null, 'auto_direct_rh' => 0);
        }
        $obj = $this->db->fetch_object($res);
        return array(
            'fk_manager' => $obj->fk_manager !== null ? (int) $obj->fk_manager : null,
            'fk_rh_user' => $obj->fk_rh_user !== null ? (int) $obj->fk_rh_user : null,
            'auto_direct_rh' => (int) $obj->auto_direct_rh,
        );
    }

    /**
     * Enforce custom policies from llx_congesrh_policy.
     *
     * @param int $fkUser User id.
     * @param string $dateStart Y-m-d.
     * @param float $nbDays Requested days.
     * @param string|null $justificationUrl Optional attachment URL.
     * @return void
     */
    private function enforceSpecificPolicies($fkUser, $dateStart, $nbDays, $justificationUrl = null)
    {
        global $conf;

        $sql = "SELECT code, value_json";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_policy";
        $sql .= " WHERE entity = " . (int) $conf->entity . " AND active = 1";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }

        while ($obj = $this->db->fetch_object($res)) {
            $value = json_decode((string) $obj->value_json, true);
            if (!is_array($value)) {
                continue;
            }
            $scalar = isset($value['value']) ? (float) $value['value'] : null;

            switch ((string) $obj->code) {
                case 'MAX_CONSECUTIVE_DAYS':
                    if ($scalar !== null && $nbDays > $scalar) {
                        throw new RuntimeException('Politique RH: maximum de jours consecutifs depasse.');
                    }
                    break;
                case 'REQUIRE_ATTACHMENT_AFTER_DAYS':
                    if ($scalar !== null && $nbDays >= $scalar && empty($justificationUrl)) {
                        throw new RuntimeException('Politique RH: piece jointe obligatoire pour cette duree.');
                    }
                    break;
                case 'MIN_NOTICE_DAYS':
                    if ($scalar !== null) {
                        $diff = floor((strtotime($dateStart) - strtotime(date('Y-m-d'))) / 86400);
                        if ($diff < $scalar) {
                            throw new RuntimeException('Politique RH: delai minimal avant debut non respecte.');
                        }
                    }
                    break;
                case 'MAX_PENDING_REQUESTS':
                    if ($scalar !== null) {
                        $pending = $this->countPendingRequests($fkUser);
                        if ($pending >= $scalar) {
                            throw new RuntimeException('Politique RH: nombre maximal de demandes en attente atteint.');
                        }
                    }
                    break;
            }
        }
    }

    /**
     * Count pending requests for user.
     *
     * @param int $fkUser User id.
     * @return int
     */
    private function countPendingRequests($fkUser)
    {
        global $conf;
        $sql = "SELECT COUNT(rowid) as nb";
        $sql .= " FROM " . MAIN_DB_PREFIX . "congesrh_request";
        $sql .= " WHERE entity = " . (int) $conf->entity;
        $sql .= " AND fk_user = " . (int) $fkUser;
        $sql .= " AND status IN ('" . CongesRHRequest::STATUS_SUBMITTED . "','" . CongesRHRequest::STATUS_MANAGER_APPROVED . "')";
        $res = $this->db->query($sql);
        if (!$res) {
            throw new RuntimeException($this->db->lasterror());
        }
        $obj = $this->db->fetch_object($res);
        return (int) ($obj->nb ?? 0);
    }

    /**
     * Lock user request rows during creation to reduce race conditions.
     *
     * @param int $fkUser User id.
     * @param int $entity Entity id.
     * @return void
     */
    private function lockUserRequests($fkUser, $entity)
    {
        $sql = "SELECT rowid FROM " . MAIN_DB_PREFIX . "congesrh_request";
        $sql .= " WHERE entity = " . (int) $entity;
        $sql .= " AND fk_user = " . (int) $fkUser;
        $sql .= " FOR UPDATE";
        $this->db->query($sql);
    }

    /**
     * Acquire advisory lock (MySQL).
     *
     * @param string $name Lock name.
     * @param int $timeoutSeconds Timeout.
     * @return bool
     */
    private function acquireAdvisoryLock($name, $timeoutSeconds)
    {
        $sql = "SELECT GET_LOCK('" . $this->db->escape($name) . "', " . (int) $timeoutSeconds . ") as lck";
        $res = $this->db->query($sql);
        if (!$res) {
            return false;
        }
        $obj = $this->db->fetch_object($res);
        return ((int) ($obj->lck ?? 0) === 1);
    }

    /**
     * Release advisory lock.
     *
     * @param string $name Lock name.
     * @return void
     */
    private function releaseAdvisoryLock($name)
    {
        $sql = "SELECT RELEASE_LOCK('" . $this->db->escape($name) . "')";
        $this->db->query($sql);
    }

    /**
     * Check if actor can take manager decision.
     *
     * @param CongesRHRequest $request Request.
     * @param User $actor User.
     * @return bool
     */
    private function canManagerAct(CongesRHRequest $request, User $actor)
    {
        if (!empty($actor->admin)) {
            return true;
        }
        if (!empty($actor->rights->congesrh->validate_manager)) {
            if (!empty($request->fk_manager) && (int) $request->fk_manager === (int) $actor->id) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if actor can take RH decision.
     *
     * @param CongesRHRequest $request Request.
     * @param User $actor User.
     * @return bool
     */
    private function canRhAct(CongesRHRequest $request, User $actor)
    {
        if (!empty($actor->admin)) {
            return true;
        }
        if (!empty($actor->rights->congesrh->validate_rh)) {
            if (!empty($request->fk_rh_user) && (int) $request->fk_rh_user === (int) $actor->id) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalize date input.
     *
     * @param string $input Input date.
     * @return string
     */
    private function normalizeDateInput($input)
    {
        $input = trim((string) $input);
        if ($input === '') {
            return '';
        }
        $ts = strtotime($input);
        if (!$ts) {
            return '';
        }
        return date('Y-m-d', $ts);
    }
}
