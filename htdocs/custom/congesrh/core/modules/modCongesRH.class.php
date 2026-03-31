<?php
/* Copyright (C) 2026 */

require_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * Description and activation file for module CongesRH.
 */
class modCongesRH extends DolibarrModules
{
    /**
     * Constructor.
     *
     * @param DoliDB $db Database handler.
     */
    public function __construct($db)
    {
        global $langs;

        $this->db = $db;
        $this->numero = 106000;
        $this->rights_class = 'congesrh';
        $this->family = 'hr';
        $this->name = preg_replace('/^mod/i', '', get_class($this));
        $this->description = 'Gestion RH des conges employes avec workflow manager/RH, mobile et notifications.';
        $this->version = '1.0.0';
        $this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);
        $this->picto = 'holiday';

        $this->module_parts = array(
            'triggers' => 0,
            'hooks' => array(),
            'login' => 0,
            'substitutions' => 0,
            'menus' => 0,
            'theme' => 0,
            'tpl' => 0,
            'barcode' => 0,
            'models' => 0,
            'css' => array(),
            'js' => array(),
            'emailtemplates' => array(),
        );

        $this->dirs = array('/congesrh/temp');
        $this->config_page_url = array('setup.php@congesrh');

        $this->hidden = false;
        $this->depends = array();
        $this->requiredby = array();
        $this->conflictwith = array();
        $this->langfiles = array('congesrh@congesrh');
        $this->phpmin = array(7, 4);
        $this->need_dolibarr_version = array(16, -3);
        $this->need_javascript_ajax = 0;

        $this->const = array(
            array('CONGESRH_ANNUAL_QUOTA', 'chaine', '25', 'Nombre de jours de conge annuel alloues', 1, 'current', 0),
            array('CONGESRH_MAX_CARRYOVER', 'chaine', '10', 'Nombre maximum de jours reportables', 1, 'current', 0),
            array('CONGESRH_PROLONGED_THRESHOLD', 'chaine', '10', 'Seuil en jours pour absence prolongee', 1, 'current', 0),
            array('CONGESRH_REQUIRE_MANAGER', 'yesno', '1', 'Validation manager obligatoire', 1, 'current', 0),
            array('CONGESRH_DEFAULT_RH_USER', 'chaine', '0', 'Utilisateur RH par defaut en cas d absence de rattachement', 1, 'current', 0),
            array('CONGESRH_NOTIFICATION_PUSH', 'yesno', '1', 'Activer notifications push', 1, 'current', 0),
            array('CONGESRH_NOTIFICATION_EMAIL', 'yesno', '1', 'Activer notifications email', 1, 'current', 0),
            array('CONGESRH_API_SHARED_TOKEN', 'chaine', '', 'Jeton partage API mobile', 1, 'current', 0),
        );

        $this->tabs = array();

        $this->rights = array();
        $r = 0;
        $this->rights[$r][0] = 106001;
        $this->rights[$r][1] = 'Lire les demandes de conges';
        $this->rights[$r][4] = 'read';
        $this->rights[$r][5] = 1;
        $r++;
        $this->rights[$r][0] = 106002;
        $this->rights[$r][1] = 'Creer une demande de conge';
        $this->rights[$r][4] = 'write';
        $this->rights[$r][5] = 1;
        $r++;
        $this->rights[$r][0] = 106003;
        $this->rights[$r][1] = 'Valider manager';
        $this->rights[$r][4] = 'validate_manager';
        $this->rights[$r][5] = 0;
        $r++;
        $this->rights[$r][0] = 106004;
        $this->rights[$r][1] = 'Valider RH';
        $this->rights[$r][4] = 'validate_rh';
        $this->rights[$r][5] = 0;
        $r++;
        $this->rights[$r][0] = 106005;
        $this->rights[$r][1] = 'Administrer politiques RH des conges';
        $this->rights[$r][4] = 'admin';
        $this->rights[$r][5] = 0;

        $this->menu = array();
    }

    /**
     * Init module.
     *
     * @param string $options Options.
     * @return int
     */
    public function init($options = '')
    {
        $sql = array();
        $result = $this->_load_tables('/congesrh/sql/');
        if ($result < 0) {
            return -1;
        }

        return $this->_init($sql, $options);
    }

    /**
     * Remove module.
     *
     * @param string $options Options.
     * @return int
     */
    public function remove($options = '')
    {
        $sql = array();
        return $this->_remove($sql, $options);
    }
}
