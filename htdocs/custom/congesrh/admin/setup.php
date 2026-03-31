<?php
/* Copyright (C) 2026 */

require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT . '/custom/congesrh/class/CongesRHService.class.php';

$langs->loadLangs(array('admin', 'congesrh@congesrh'));

if (empty($user->admin) && empty($user->rights->congesrh->admin)) {
    accessforbidden();
}

$action = GETPOST('action', 'alpha');

if ($action === 'save_globals') {
    dolibarr_set_const($db, 'CONGESRH_ANNUAL_QUOTA', GETPOST('CONGESRH_ANNUAL_QUOTA', 'int'), 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_MAX_CARRYOVER', GETPOST('CONGESRH_MAX_CARRYOVER', 'int'), 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_PROLONGED_THRESHOLD', GETPOST('CONGESRH_PROLONGED_THRESHOLD', 'int'), 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_REQUIRE_MANAGER', GETPOST('CONGESRH_REQUIRE_MANAGER', 'int'), 'yesno', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_DEFAULT_RH_USER', GETPOST('CONGESRH_DEFAULT_RH_USER', 'int'), 'chaine', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_NOTIFICATION_PUSH', GETPOST('CONGESRH_NOTIFICATION_PUSH', 'int'), 'yesno', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_NOTIFICATION_EMAIL', GETPOST('CONGESRH_NOTIFICATION_EMAIL', 'int'), 'yesno', 0, '', $conf->entity);
    dolibarr_set_const($db, 'CONGESRH_API_SHARED_TOKEN', GETPOST('CONGESRH_API_SHARED_TOKEN', 'alphanohtml'), 'chaine', 0, '', $conf->entity);
    setEventMessages('Configuration enregistree.', null, 'mesgs');
}

if ($action === 'add_policy') {
    $code = trim(GETPOST('code', 'alpha'));
    $label = trim(GETPOST('label', 'alphanohtml'));
    $value = GETPOST('policy_value', 'alpha');

    if ($code === '' || $label === '' || $value === '') {
        setEventMessages('Code, libelle et valeur sont obligatoires.', null, 'errors');
    } else {
        $valueJson = json_encode(array('value' => (float) $value));
        $sql = "INSERT INTO " . MAIN_DB_PREFIX . "congesrh_policy (entity, code, label, value_json, active, date_creation)";
        $sql .= " VALUES (" . (int) $conf->entity . ", '" . $db->escape($code) . "', '" . $db->escape($label) . "',";
        $sql .= " '" . $db->escape($valueJson) . "', 1, '" . $db->idate(dol_now()) . "')";
        $sql .= " ON DUPLICATE KEY UPDATE label='" . $db->escape($label) . "', value_json='" . $db->escape($valueJson) . "', active=1";
        if (!$db->query($sql)) {
            setEventMessages($db->lasterror(), null, 'errors');
        } else {
            setEventMessages('Politique enregistree.', null, 'mesgs');
        }
    }
}

if ($action === 'toggle_policy') {
    $id = (int) GETPOST('id', 'int');
    $active = (int) GETPOST('active', 'int');
    if ($id > 0) {
        $sql = "UPDATE " . MAIN_DB_PREFIX . "congesrh_policy SET active = " . ($active ? 1 : 0);
        $sql .= " WHERE rowid = " . $id . " AND entity = " . (int) $conf->entity;
        if (!$db->query($sql)) {
            setEventMessages($db->lasterror(), null, 'errors');
        } else {
            setEventMessages('Politique mise a jour.', null, 'mesgs');
        }
    }
}

if ($action === 'add_holiday') {
    $dateHoliday = GETPOST('date_holiday', 'alpha');
    $label = trim(GETPOST('holiday_label', 'alphanohtml'));
    if ($dateHoliday === '' || $label === '') {
        setEventMessages('Date et libelle du jour ferie sont obligatoires.', null, 'errors');
    } else {
        $sql = "INSERT INTO " . MAIN_DB_PREFIX . "congesrh_public_holiday (entity, date_holiday, label, active)";
        $sql .= " VALUES (" . (int) $conf->entity . ", '" . $db->escape($dateHoliday) . "', '" . $db->escape($label) . "', 1)";
        $sql .= " ON DUPLICATE KEY UPDATE label='" . $db->escape($label) . "', active=1";
        if (!$db->query($sql)) {
            setEventMessages($db->lasterror(), null, 'errors');
        } else {
            setEventMessages('Jour ferie enregistre.', null, 'mesgs');
        }
    }
}

$page_name = 'CongesRHSetup';
llxHeader('', 'Conges RH - Configuration');
print load_fiche_titre('Configuration du module Conges RH');

print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="action" value="save_globals">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><th colspan="2">Parametres globaux</th></tr>';

print '<tr><td>Quota annuel (jours)</td><td><input type="number" name="CONGESRH_ANNUAL_QUOTA" value="' . (int) getDolGlobalInt('CONGESRH_ANNUAL_QUOTA', 25) . '"></td></tr>';
print '<tr><td>Cumul max non pris (jours)</td><td><input type="number" name="CONGESRH_MAX_CARRYOVER" value="' . (int) getDolGlobalInt('CONGESRH_MAX_CARRYOVER', 10) . '"></td></tr>';
print '<tr><td>Seuil absence prolongee</td><td><input type="number" name="CONGESRH_PROLONGED_THRESHOLD" value="' . (int) getDolGlobalInt('CONGESRH_PROLONGED_THRESHOLD', 10) . '"></td></tr>';
print '<tr><td>Validation manager obligatoire</td><td><input type="checkbox" name="CONGESRH_REQUIRE_MANAGER" value="1" ' . ((int) getDolGlobalInt('CONGESRH_REQUIRE_MANAGER', 1) ? 'checked' : '') . '></td></tr>';
print '<tr><td>Utilisateur RH par defaut (ID)</td><td><input type="number" name="CONGESRH_DEFAULT_RH_USER" value="' . (int) getDolGlobalInt('CONGESRH_DEFAULT_RH_USER', 0) . '"></td></tr>';
print '<tr><td>Notifications push</td><td><input type="checkbox" name="CONGESRH_NOTIFICATION_PUSH" value="1" ' . ((int) getDolGlobalInt('CONGESRH_NOTIFICATION_PUSH', 1) ? 'checked' : '') . '></td></tr>';
print '<tr><td>Notifications email</td><td><input type="checkbox" name="CONGESRH_NOTIFICATION_EMAIL" value="1" ' . ((int) getDolGlobalInt('CONGESRH_NOTIFICATION_EMAIL', 1) ? 'checked' : '') . '></td></tr>';
print '<tr><td>Jeton API mobile partage</td><td><input type="text" class="minwidth400" name="CONGESRH_API_SHARED_TOKEN" value="' . dol_escape_htmltag((string) getDolGlobalString('CONGESRH_API_SHARED_TOKEN', '')) . '"></td></tr>';
print '</table>';
print '<div class="tabsAction">';
print '<input class="button button-save" type="submit" value="Enregistrer">';
print '</div>';
print '</form>';

print '<br>';
print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="action" value="add_policy">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><th colspan="4">Politiques RH specifiques</th></tr>';
print '<tr><td>Code</td><td>Libelle</td><td>Valeur</td><td>Action</td></tr>';
print '<tr>';
print '<td><input type="text" name="code" placeholder="MAX_CONSECUTIVE_DAYS"></td>';
print '<td><input type="text" name="label" placeholder="Maximum jours consecutifs"></td>';
print '<td><input type="number" step="0.1" name="policy_value"></td>';
print '<td><input class="button" type="submit" value="Ajouter/Mettre a jour"></td>';
print '</tr>';

$sqlPolicies = "SELECT rowid, code, label, value_json, active FROM " . MAIN_DB_PREFIX . "congesrh_policy";
$sqlPolicies .= " WHERE entity = " . (int) $conf->entity . " ORDER BY code";
$resPolicies = $db->query($sqlPolicies);
if ($resPolicies) {
    while ($obj = $db->fetch_object($resPolicies)) {
        $json = json_decode((string) $obj->value_json, true);
        $val = is_array($json) && isset($json['value']) ? $json['value'] : '';
        $toggleAction = $obj->active ? 0 : 1;
        $toggleLabel = $obj->active ? 'Desactiver' : 'Activer';
        print '<tr>';
        print '<td>' . dol_escape_htmltag($obj->code) . '</td>';
        print '<td>' . dol_escape_htmltag($obj->label) . '</td>';
        print '<td>' . dol_escape_htmltag((string) $val) . '</td>';
        print '<td><a class="button" href="' . $_SERVER["PHP_SELF"] . '?action=toggle_policy&id=' . (int) $obj->rowid . '&active=' . $toggleAction . '">' . $toggleLabel . '</a></td>';
        print '</tr>';
    }
}
print '</table>';
print '</form>';

print '<br>';
print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
print '<input type="hidden" name="action" value="add_holiday">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><th colspan="4">Jours feries</th></tr>';
print '<tr><td>Date</td><td>Libelle</td><td colspan="2">Action</td></tr>';
print '<tr>';
print '<td><input type="date" name="date_holiday"></td>';
print '<td><input type="text" name="holiday_label"></td>';
print '<td colspan="2"><input class="button" type="submit" value="Ajouter/Mettre a jour"></td>';
print '</tr>';

$sqlHolidays = "SELECT rowid, date_holiday, label, active FROM " . MAIN_DB_PREFIX . "congesrh_public_holiday";
$sqlHolidays .= " WHERE entity = " . (int) $conf->entity . " ORDER BY date_holiday";
$resHolidays = $db->query($sqlHolidays);
if ($resHolidays) {
    while ($obj = $db->fetch_object($resHolidays)) {
        print '<tr>';
        print '<td>' . dol_escape_htmltag($obj->date_holiday) . '</td>';
        print '<td>' . dol_escape_htmltag($obj->label) . '</td>';
        print '<td>' . ((int) $obj->active ? 'Actif' : 'Inactif') . '</td>';
        print '<td></td>';
        print '</tr>';
    }
}
print '</table>';
print '</form>';

llxFooter();
$db->close();
