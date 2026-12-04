<?php

use CFPropertyList\CFPropertyList;

class Ms_office_model extends \Model
{
    public function __construct($serial = '')
    {
        parent::__construct('id', 'ms_office'); //primary key, tablename
        $this->rs['id'] = '';
        $this->rs['serial_number'] = $serial;
        $this->rs['channelname'] = '';
        $this->rs['howtocheck'] = '';
        $this->rs['lastcheckforupdates'] = '';
        $this->rs['manifestserver'] = '';
        $this->rs['o365_license_count'] = 0;
        $this->rs['o365_detected'] = 0;
        $this->rs['shared_o365_license'] = 0;
        $this->rs['enablecheckforupdatesbutton'] = 0;
        $this->rs['sendalltelemetryenabled'] = 0;
        $this->rs['disableinsidercheckbox'] = 0;
        $this->rs['startdaemononapplaunch'] = 0;
        $this->rs['updatecache'] = '';
        $this->rs['vl_license_type'] = '';
        $this->rs['registeredapplications'] = '';
        $this->rs['mau_privilegedhelpertool'] = '';
        $this->rs['autoupdate_app_version'] = '';
        $this->rs['autoupdate_mas'] = '';
        $this->rs['excel_app_version'] = '';
        $this->rs['excel_mas'] = '';
        $this->rs['excel_office_generation'] = 0;
        $this->rs['onedrive_app_version'] = '';
        $this->rs['onedrive_mas'] = '';
        $this->rs['onenote_app_version'] = '';
        $this->rs['onenote_mas'] = '';
        $this->rs['onenote_office_generation'] = 0;
        $this->rs['outlook_app_version'] = '';
        $this->rs['outlook_mas'] = '';
        $this->rs['outlook_office_generation'] = 0;
        $this->rs['powerpoint_app_version'] = '';
        $this->rs['powerpoint_mas'] = '';
        $this->rs['powerpoint_office_generation'] = 0;
        $this->rs['remote_desktop_app_version'] = '';
        $this->rs['remote_desktop_mas'] = '';
        $this->rs['skype_for_business_app_version'] = '';
        $this->rs['skype_for_business_mas'] = '';
        $this->rs['word_app_version'] = '';
        $this->rs['word_mas'] = '';
        $this->rs['word_office_generation'] = 0;
        $this->rs['suite_office_generation'] = 0;
        $this->rs['teams_app_version'] = '';
        $this->rs['teams_mas'] = '';
        $this->rs['msupdate_check_enabled'] = 0;
        $this->rs['company_portal_app_version'] = '';
        $this->rs['edge_app_version'] = '';
        $this->rs['atp_defender_app_version'] = '';
        $this->rs['yammer_app_version'] = '';
        $this->rs['o365_user_accounts'] = '';
        $this->rs['copilot_app_version'] = '';

        if ($serial) {
            $this->retrieve_record($serial);
        }

        $this->serial_number = $serial;
    }


    // ------------------------------------------------------------------------
    /**
     * Process data sent by postflight
     *
     * @param string data
     *
     **/
    public function process($data)
    {
        // If data is empty, echo out error
        if (! $data) {
            echo ("Error Processing ms_office module: No data found");
            return;
        }

        // Reject XML entity expansion payloads
        if (stripos($data, '<!ENTITY') !== false) {
            echo ("Error Processing ms_office module: Invalid plist");
            return;
        }

        try {
            $parser = new CFPropertyList();
            $parser->parse($data, CFPropertyList::FORMAT_AUTO);
            $plist = $parser->toArray();
        } catch (\Throwable $e) {
            echo ("Error Processing ms_office module: " . $e->getMessage());
            return;
        }

        if (! is_array($plist)) {
            echo ("Error Processing ms_office module: Unexpected plist root");
            return;
        }

        // Empty {} from client (Office not installed) — null all fields / clear prior data
        $int_keys = array(
            'lastcheckforupdates', 'o365_license_count', 'o365_detected', 'shared_o365_license',
            'enablecheckforupdatesbutton', 'sendalltelemetryenabled', 'disableinsidercheckbox',
            'startdaemononapplaunch', 'mau_privilegedhelpertool', 'autoupdate_mas', 'excel_mas',
            'excel_office_generation', 'onedrive_mas', 'onenote_mas', 'onenote_office_generation',
            'outlook_mas', 'outlook_office_generation', 'powerpoint_mas', 'powerpoint_office_generation',
            'remote_desktop_mas', 'skype_for_business_mas', 'word_mas', 'word_office_generation',
            'suite_office_generation', 'teams_mas', 'msupdate_check_enabled',
        );
        $bool_keys = array(
            'o365_detected', 'shared_o365_license', 'enablecheckforupdatesbutton',
            'sendalltelemetryenabled', 'disableinsidercheckbox', 'startdaemononapplaunch',
            'mau_privilegedhelpertool', 'autoupdate_mas', 'excel_mas', 'onedrive_mas', 'onenote_mas',
            'outlook_mas', 'powerpoint_mas', 'remote_desktop_mas', 'skype_for_business_mas',
            'word_mas', 'teams_mas', 'msupdate_check_enabled',
        );

        foreach (array('channelname', 'howtocheck', 'lastcheckforupdates', 'manifestserver', 'o365_license_count', 'o365_detected', 'shared_o365_license', 'enablecheckforupdatesbutton', 'sendalltelemetryenabled', 'disableinsidercheckbox', 'startdaemononapplaunch', 'updatecache', 'vl_license_type', 'registeredapplications', 'mau_privilegedhelpertool', 'autoupdate_app_version', 'autoupdate_mas', 'excel_app_version', 'excel_mas', 'excel_office_generation', 'onedrive_app_version', 'onedrive_mas', 'onenote_app_version', 'onenote_mas', 'onenote_office_generation', 'outlook_app_version', 'outlook_mas', 'outlook_office_generation', 'powerpoint_app_version', 'powerpoint_mas', 'powerpoint_office_generation', 'remote_desktop_app_version', 'remote_desktop_mas', 'skype_for_business_app_version', 'skype_for_business_mas', 'word_app_version', 'word_mas', 'word_office_generation', 'suite_office_generation', 'teams_app_version', 'teams_mas', 'msupdate_check_enabled', 'company_portal_app_version', 'edge_app_version', 'atp_defender_app_version', 'yammer_app_version', 'o365_user_accounts', 'copilot_app_version') as $item) {
            if (! array_key_exists($item, $plist)) {
                $this->$item = null;
                continue;
            }

            $val = $plist[$item];

            // registeredapplications must be a JSON object (assoc array)
            if ($item === 'registeredapplications') {
                $encoded = null;
                if (is_array($val)) {
                    if ($val === array() || $this->isAssocArray($val)) {
                        if ($val === array()) {
                            $encoded = null;
                        } else {
                            $encoded = json_encode($val);
                            if ($encoded === false) {
                                $encoded = null;
                            }
                        }
                    }
                } elseif (is_string($val) && $val !== '') {
                    $decoded = json_decode($val, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && $this->isAssocArray($decoded) && $decoded !== array()) {
                        $encoded = $val;
                    }
                }
                if ($encoded !== null && strlen($encoded) > 65536) {
                    $encoded = null;
                }
                $this->$item = $encoded;
                continue;
            }

            // Reject non-scalars
            if (is_array($val) || is_object($val)) {
                $this->$item = null;
                continue;
            }

            if ($val === '' || $val === null) {
                $this->$item = null;
                continue;
            }

            if (in_array($item, $int_keys, true)) {
                if (! is_numeric($val) && ! is_bool($val)) {
                    $this->$item = null;
                    continue;
                }
                $intVal = (int) $val;
                if (in_array($item, $bool_keys, true)) {
                    $this->$item = $intVal ? 1 : 0;
                } elseif ($item === 'lastcheckforupdates') {
                    // BIGINT unix timestamp — do not clamp to signed 32-bit
                    $this->$item = $intVal;
                } else {
                    // Clamp signed 32-bit INT range
                    if ($intVal > 2147483647) {
                        $intVal = 2147483647;
                    } elseif ($intVal < -2147483648) {
                        $intVal = -2147483648;
                    }
                    $this->$item = $intVal;
                }
                continue;
            }

            $str = is_bool($val) ? ($val ? '1' : '0') : (string) $val;
            $max = ($item === 'o365_user_accounts') ? 8192 : 255;
            if ($item === 'o365_user_accounts' && strlen($str) > $max) {
                // Prefer cutting on ", " so partial "user - email" pairs are dropped cleanly
                $cut = function_exists('mb_strcut')
                    ? mb_strcut($str, 0, $max, 'UTF-8')
                    : substr($str, 0, $max);
                $comma = strrpos($cut, ', ');
                $str = ($comma !== false && $comma > 0) ? substr($cut, 0, $comma) : $cut;
            } elseif (function_exists('mb_strcut')) {
                $str = mb_strcut($str, 0, $max, 'UTF-8');
            } elseif (strlen($str) > $max) {
                $str = substr($str, 0, $max);
            }
            $this->$item = $str;
        }

        // Sole suite derivation (Word→Excel→PowerPoint→Outlook→OneNote).
        $suite = null;
        foreach (array(
            'word_office_generation',
            'excel_office_generation',
            'powerpoint_office_generation',
            'outlook_office_generation',
            'onenote_office_generation',
        ) as $gen_key) {
            $val = $this->$gen_key;
            if ($val !== null && $val !== '' && (int) $val !== 0) {
                $suite = (int) $val;
                break;
            }
        }
        $this->suite_office_generation = $suite;

        // Normalize legacy MAU channel names to match listing filters / widget buckets
        $channel_aliases = array(
            'InsiderFast' => 'Beta',
            'External' => 'Preview',
            'Production' => 'Current',
        );
        if ($this->channelname && isset($channel_aliases[$this->channelname])) {
            $this->channelname = $channel_aliases[$this->channelname];
        }

        $this->save();
    }

    /**
     * True for non-empty arrays with string keys (JSON object), false for lists.
     */
    private function isAssocArray($arr)
    {
        if (! is_array($arr) || $arr === array()) {
            return false;
        }
        return array_keys($arr) !== range(0, count($arr) - 1);
    }
}
