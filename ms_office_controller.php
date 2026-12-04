<?php
/**
 * ms_office module class
 *
 * @package munkireport
 * @author tuxudo
 **/
class Ms_office_controller extends Module_controller
{

    /*** Protect methods with auth! ****/
    public function __construct()
    {
        // Store module path
        $this->module_path = dirname(__FILE__);
    }

    private function require_auth()
    {
        if (! $this->authorized()) {
            jsonView([]);
            return false;
        }
        return true;
    }

    /**
     * Machine-group / archive / active-days SQL fragment.
     * Always returns a clause starting with WHERE so callers can append AND …
     */
    private function machine_group_sql($prefix = 'WHERE')
    {
        $filter = trim((string) get_machine_group_filter($prefix === 'WHERE' ? '' : $prefix));
        if ($filter === '') {
            return 'WHERE 1=1';
        }
        if ($prefix === 'WHERE' && stripos($filter, 'WHERE') !== 0) {
            return 'WHERE ' . $filter;
        }
        return $filter;
    }

    /**
    * Default method
    *
    * @author AvB
    **/
    public function index()
    {
        echo "You've loaded the ms_office module!";
    }

    /**
    * Retrieve MAU how to check data in json format
    *
    * @return void
    * @author tuxudo
    **/
    public function get_how_to_check()
    {
        if (! $this->require_auth()) {
            return;
        }
        $sql = "SELECT COUNT(1) as total,
                        COUNT(CASE WHEN `howtocheck` = 'Manual' THEN 1 END) AS 'Manual',
                        COUNT(CASE WHEN `howtocheck` = 'AutomaticCheck' THEN 1 END) AS 'AutomaticCheck',
                        COUNT(CASE WHEN `howtocheck` = 'AutomaticDownload' THEN 1 END) AS 'AutomaticDownload'
                        from ms_office
                        LEFT JOIN reportdata USING (serial_number)
                        ".$this->machine_group_sql();
        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
    * Retrieve MAU Channel data in json format
    *
    * @return void
    * @author joncrain
    **/
    public function get_channel()
    {
        if (! $this->require_auth()) {
            return;
        }
        $sql = "SELECT COUNT(1) as total,
                        COUNT(CASE WHEN `channelname` = 'InsiderFast' OR `channelname` = 'Beta' THEN 1 END) AS 'Beta',
                        COUNT(CASE WHEN `channelname` = 'External' OR `channelname` = 'Preview' THEN 1 END) AS 'Preview',
                        COUNT(CASE WHEN `channelname` = 'Production' OR `channelname` = 'Current' THEN 1 END) AS 'Current'
                        from ms_office
                        LEFT JOIN reportdata USING (serial_number)
                        ".$this->machine_group_sql();

        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
    * Retrieve license data in json format
    *
    * @return void
    * @author joncrain
    **/
    public function get_license_type()
    {
        if (! $this->require_auth()) {
            return;
        }
        // Retail labels include "Home" (Home/Student/Business, Consumer, Perpetual, 2011).
        // Also accept legacy strings from older client scripts.
        $sql = "SELECT COUNT(1) as total,
                        COUNT(CASE WHEN `o365_detected` = 1 THEN 1 END) AS 'o365',
                        COUNT(CASE WHEN `vl_license_type` LIKE '%Volume%' THEN 1 END) AS 'vl',
                        COUNT(CASE WHEN `vl_license_type` LIKE '%Home%'
                            OR `vl_license_type` LIKE '%Consumer%'
                            OR `vl_license_type` LIKE '%Perpetual%'
                            OR `vl_license_type` = 'Office 2011 License'
                            THEN 1 END) AS 'retail'
                        from ms_office
                        LEFT JOIN reportdata USING (serial_number)
                        ".$this->machine_group_sql();

        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
    * Retrieve msupdate_check_enabled data in json format
    *
    * @return void
    * @author tuxudo
    **/
    public function get_msupdate_check_enabled()
    {
        if (! $this->require_auth()) {
            return;
        }
        $sql = "SELECT COUNT(CASE WHEN `msupdate_check_enabled` = 1 THEN 1 END) AS 'enabled',
                        COUNT(CASE WHEN `msupdate_check_enabled` = 0 THEN 1 END) AS 'disabled'
                        from ms_office
                        LEFT JOIN reportdata USING (serial_number)
                        ".$this->machine_group_sql();

        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
    * Volume license version/Word app version mismatches
    *
    * @return void
    * @author tuxudo
    **/
    public function get_license_mismatch()
    {
        if (! $this->require_auth()) {
            return;
        }
        // suite_office_generation only (derived in process(); matches listing filters).
        // 'Office YYYY %' excludes stacked 'Office YYYY/YYYY … (Stacked)'.
        $sql = "SELECT COUNT(CASE WHEN `vl_license_type` LIKE 'Office 2024 %' AND suite_office_generation IS NOT NULL AND suite_office_generation != 0 AND suite_office_generation != 2024 THEN 1 END) AS 'v2024',
                        COUNT(CASE WHEN `vl_license_type` LIKE 'Office 2021 %' AND suite_office_generation IS NOT NULL AND suite_office_generation != 0 AND suite_office_generation != 2021 THEN 1 END) AS 'v2021',
                        COUNT(CASE WHEN `vl_license_type` LIKE 'Office 2019 %' AND suite_office_generation IS NOT NULL AND suite_office_generation != 0 AND suite_office_generation != 2019 THEN 1 END) AS 'v2019',
                        COUNT(CASE WHEN `vl_license_type` LIKE 'Office 2016 %' AND suite_office_generation IS NOT NULL AND suite_office_generation != 0 AND suite_office_generation != 2016 THEN 1 END) AS 'v2016',
                        COUNT(CASE WHEN `vl_license_type` LIKE 'Office 2011 %' AND suite_office_generation IS NOT NULL AND suite_office_generation != 0 AND suite_office_generation != 2011 THEN 1 END) AS 'v2011'
                        FROM ms_office
                        LEFT JOIN reportdata USING (serial_number)
                        ".$this->machine_group_sql();

        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
     * Get data for MAS widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_mas($app)
    {
        if (! $this->require_auth()) {
            return;
        }
        // Sanitize input - fix regex pattern
        $app = preg_replace("/[^a-z0-9_]+/", '', $app);
        
        // Whitelist allowed MS Office applications to prevent injection
        $allowed_apps = [
            'word', 'excel', 'powerpoint', 'outlook', 'onenote',
            'onedrive', 'remote_desktop', 'skype_for_business', 'autoupdate', 'teams'
        ];
        
        if (!in_array($app, $allowed_apps)) {
            jsonView([]);
            return;
        }

        // Safe to use app name since it's whitelisted
        $sql = "SELECT COUNT(CASE WHEN `{$app}_mas` = 1 THEN 1 END) AS 'yes',
                    COUNT(CASE WHEN `{$app}_mas` = 0 THEN 1 END) AS 'no'
                    FROM ms_office
                    LEFT JOIN reportdata USING (serial_number)
                    ".$this->machine_group_sql();

        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
     * Get data for generation widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_generation($app)
    {
        if (! $this->require_auth()) {
            return;
        }
        // Sanitize input - fix regex pattern
        $app = preg_replace("/[^a-z0-9_]+/", '', $app);
        
        // Whitelist allowed MS Office applications to prevent injection (generation widgets only work for these apps)
        $allowed_apps = [
            'word', 'excel', 'powerpoint', 'outlook', 'onenote'
        ];
        
        if (!in_array($app, $allowed_apps)) {
            jsonView([]);
            return;
        }

        // Safe to use app name since it's whitelisted
        $sql = "SELECT COUNT(CASE WHEN `{$app}_office_generation` = 2011 THEN 1 END) AS 'v2011',
                    COUNT(CASE WHEN `{$app}_office_generation` = 2016 THEN 1 END) AS 'v2016',
                    COUNT(CASE WHEN `{$app}_office_generation` = 2019 THEN 1 END) AS 'v2019',
                    COUNT(CASE WHEN `{$app}_office_generation` = 2021 THEN 1 END) AS 'v2021',
                    COUNT(CASE WHEN `{$app}_office_generation` = 2024 THEN 1 END) AS 'v2024'
                    FROM ms_office
                    LEFT JOIN reportdata USING (serial_number)
                    ".$this->machine_group_sql();

        $out = [];
        $queryobj = new Ms_office_model();
        foreach($queryobj->query($sql)[0] as $label => $value){
                $out[] = ['label' => $label, 'count' => $value];
        }

        jsonView($out);
    }

    /**
    * Retrieve data in json format
    *
    * @return void
    * @author tuxudo
    **/
    public function get_tab_data($serial_number = '')
    {
        if (! $this->require_auth()) {
            return;
        }
        // Sanitize input - fix regex pattern and validate
        $serial_number = preg_replace("/[^A-Za-z0-9_\-]+/", '', $serial_number);
        
        if (empty($serial_number) || ! authorized_for_serial($serial_number)) {
            jsonView([]);
            return;
        }

        // Use parameterized query to prevent SQL injection
        $sql = "SELECT `channelname`, `howtocheck`, `lastcheckforupdates`, `manifestserver`, `updatecache`, `msupdate_check_enabled`, `o365_license_count`, `o365_detected`, `o365_user_accounts`, `shared_o365_license`, `enablecheckforupdatesbutton`, `sendalltelemetryenabled`, `disableinsidercheckbox`, `startdaemononapplaunch`, `vl_license_type`, `mau_privilegedhelpertool`, `autoupdate_app_version`, `autoupdate_mas`, `company_portal_app_version`, `atp_defender_app_version`, `edge_app_version`, `excel_app_version`, `excel_mas`, `excel_office_generation`, `onedrive_app_version`, `onedrive_mas`, `onenote_app_version`, `onenote_mas`, `onenote_office_generation`, `outlook_app_version`, `outlook_mas`, `outlook_office_generation`, `powerpoint_app_version`, `powerpoint_mas`, `powerpoint_office_generation`, `remote_desktop_app_version`, `remote_desktop_mas`, `skype_for_business_app_version`, `skype_for_business_mas`, `teams_app_version`, `teams_mas`, `word_app_version`, `word_mas`, `word_office_generation`, `suite_office_generation`, `yammer_app_version`, `copilot_app_version`, `registeredapplications`
                        FROM ms_office 
                        LEFT JOIN reportdata USING (serial_number)
                        ".$this->machine_group_sql()."
                        AND serial_number = ?";

        $queryobj = new Ms_office_model();
        jsonView($queryobj->query($sql, [$serial_number]));
    }
} // END class Ms_office_controller