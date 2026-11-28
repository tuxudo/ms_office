<div id="lister" style="font-size: large; float: right;">
    <a href="/show/listing/ms_office/ms_office" title="List">
        <i class="btn btn-default tab-btn fa fa-list-alt"></i>
    </a>
</div>
<div id="report_btn" style="font-size: large; float: right;">
    <a href="/show/report/ms_office/ms_office_report" title="Report">
        <i class="btn btn-default tab-btn fa fa-bar-chart-o"></i>
    </a>
</div>
<h2><i class="fa fa-windows"></i> <span data-i18n="ms_office.ms_office"></span></h2>
<div id="ms_office-tab"></div>

<script>
$(document).on('appReady', function(){
    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }
    function escAttr(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }
    function rowHtml(label, cellHtml) {
        return '<tr><th>' + escapeHtml(label) + '</th><td>' + cellHtml + '</td></tr>';
    }
    function textRow(label, value) {
        return rowHtml(label, escapeHtml(value));
    }
    // Bootstrap labels — colors match ms_office / ms_mau listings + generation widgets
    function labelSpan(cls, text) {
        return '<span class="label label-' + cls + '">' + escapeHtml(text) + '</span>';
    }
    function labelRow(label, cls, text) {
        return rowHtml(label, labelSpan(cls, text));
    }
    function yesNoMasRow(label, value) {
        // MAS / O365 flags: Yes = danger, No = success (same as listing)
        return labelRow(label, value == 1 ? 'danger' : 'success', i18n.t(value == 1 ? 'yes' : 'no'));
    }
    function enabledDisabledRow(label, value, enabledIsDanger) {
        var on = value == 1;
        var dangerWhenOn = enabledIsDanger !== false;
        var cls = on ? (dangerWhenOn ? 'danger' : 'success') : (dangerWhenOn ? 'success' : 'danger');
        return labelRow(label, cls, i18n.t(on ? 'enabled' : 'disabled'));
    }
    function generationLabel(year) {
        if (year === null || year === undefined || year === '') {
            return '';
        }
        var y = parseInt(year, 10);
        if (isNaN(y) || y <= 0) {
            return '';
        }
        var cls = (y >= 2024) ? 'success' : 'danger';
        return labelSpan(cls, y);
    }
    function channelLabel(channel) {
        var c = String(channel || '');
        if (c === 'Beta' || c === 'InsiderFast') {
            return labelSpan('danger', channel);
        }
        if (c === 'Preview' || c === 'External') {
            return labelSpan('warning', channel);
        }
        if (c === 'Current' || c === 'Production') {
            return labelSpan('success', channel);
        }
        return escapeHtml(channel);
    }
    function howToCheckLabel(how) {
        var h = String(how || '');
        if (h === 'AutomaticDownload') {
            return labelSpan('danger', how);
        }
        if (h === 'AutomaticCheck') {
            return labelSpan('warning', how);
        }
        if (h === 'Manual') {
            return labelSpan('success', how);
        }
        return escapeHtml(how);
    }
    function appFieldRow(label, prop, value) {
        return textRow(label, value);
    }

    function buildRegisteredAppsTable(reg_apps_data) {
        // Columns in display order. Only keys with at least one non-empty value are shown.
        var colDefs = [
            { key: 'application', label: i18n.t('ms_office.application'), fromName: true },
            { key: 'application_id', label: i18n.t('ms_office.application_id') },
            { key: 'applicationpath', label: i18n.t('ms_office.applicationpath') },
            { key: 'title', label: i18n.t('ms_office.title') },
            { key: 'versionondisk', label: i18n.t('ms_office.versionondisk') },
            { key: 'baseline_version', label: i18n.t('ms_office.baseline_version') },
            { key: 'update_version', label: i18n.t('ms_office.update_version') },
            { key: 'date', label: i18n.t('ms_office.date') },
            { key: 'lastupdateseen', label: i18n.t('ms_office.lastupdateseen'), isUnix: true }
        ];
        var active = colDefs.filter(function(col) {
            if (col.fromName) {
                return true;
            }
            var found = false;
            $.each(reg_apps_data, function(_name, appData) {
                var v = appData && appData[col.key];
                if (v !== undefined && v !== null && String(v) !== '') {
                    found = true;
                    return false;
                }
            });
            return found;
        });
        if (!active.length) {
            return '<tr><td>' + escapeHtml(i18n.t('ms_office.no_registeredapplications')) + '</td></tr>';
        }
        var header = '<tr>' + active.map(function(col) {
            return '<th>' + escapeHtml(col.label) + '</th>';
        }).join('') + '</tr>';
        var body = '';
        $.each(reg_apps_data, function(appName, appData) {
            body += '<tr>' + active.map(function(col) {
                var raw = col.fromName ? appName : ((appData && appData[col.key]) || '');
                if (col.isUnix && raw !== '' && !isNaN(raw)) {
                    var date = new Date(Number(raw) * 1000);
                    return '<td><span title="' + escAttr(moment(date).format('llll')) + '">' +
                        escapeHtml(moment(date).fromNow()) + '</span></td>';
                }
                return '<td>' + escapeHtml(raw) + '</td>';
            }).join('') + '</tr>';
        });
        return header + body;
    }

    $.getJSON(appUrl + '/module/ms_office/get_tab_data/' + serialNumber, function(data){
        // Generation years are shown in section headings; suite is mismatch-only
        var skipThese = ['id','serial_number','suite_office_generation'];
        var $msOfficeTab = $('#ms_office-tab'); // Cache the jQuery selector

        if (!data || !data.length) {
            $msOfficeTab.html('<div class="alert alert-info">' + escapeHtml(i18n.t('no_data')) + '</div>');
            return;
        }

        $.each(data, function(i, d){
            var html = ''; // Initialize an empty string for HTML

            // Generate rows from data
            var rows = ''
            var rows_mau = ''
            var rows_excel = ''
            var rows_word = ''
            var rows_ppt = ''
            var rows_outlook = ''
            var rows_onenote = ''
            var rows_onedrive = ''
            var rows_teams = ''
            var rows_reportdestkop = ''
            var rows_sfb = ''
            var rows_edge = ''
            var rows_company_portal = ''
            var rows_defender = ''
            var rows_yammer = ''
            var rows_copilot = ''
            var rows_reg_apps = '<tr><td>'+escapeHtml(i18n.t('ms_office.no_registeredapplications'))+'</td></tr>'
            var rdp_win_app = "win"
            var remoteDesktopProps = []

            for (var prop in d) {
                // Skip skipThese, empty values, and per-app generation (shown in heading)
                if (skipThese.indexOf(prop) !== -1 || d[prop] === '' || d[prop] === null) {
                    continue;
                }
                if (prop.indexOf('_office_generation') > -1) {
                    continue;
                }

                const propTranslation = i18n.t('ms_office.' + prop);
                const value = d[prop];

                // Format enabled/disabled (enabled = danger, matches MAU listing)
                if (prop === 'enablecheckforupdatesbutton' || prop === 'sendalltelemetryenabled') {
                    rows_mau += enabledDisabledRow(propTranslation, value, true);

                // Insider: disableinsidercheckbox 1 = checkbox disabled = success
                } else if (prop === 'disableinsidercheckbox') {
                    rows_mau += labelRow(
                        propTranslation,
                        value == 1 ? 'success' : 'danger',
                        i18n.t(value == 1 ? 'disabled' : 'enabled')
                    );

                // Format helper tool
                } else if (prop === 'mau_privilegedhelpertool') {
                    rows_mau += labelRow(
                        propTranslation,
                        value == 1 ? 'success' : 'danger',
                        i18n.t(value == 1 ? 'ms_office.installed' : 'ms_office.not_installed')
                    );

                // O365 detected: Yes = success (normal). Shared O365: Yes = danger.
                } else if (prop === 'o365_detected') {
                    rows += labelRow(
                        propTranslation,
                        value == 1 ? 'success' : 'danger',
                        i18n.t(value == 1 ? 'yes' : 'no')
                    );
                } else if (prop === 'shared_o365_license') {
                    rows += yesNoMasRow(propTranslation, value);

                // MS Update check: enabled = danger (matches widget)
                } else if (prop === 'msupdate_check_enabled') {
                    rows += enabledDisabledRow(propTranslation, value, true);

                // Daemon / MAU MAS
                } else if (prop === 'startdaemononapplaunch') {
                    rows_mau += yesNoMasRow(propTranslation, value);
                } else if (prop === 'autoupdate_mas') {
                    rows_mau += yesNoMasRow(propTranslation, value);

                // Format MAS apps yes/no
                } else if (prop === 'excel_mas') {
                    rows_excel += yesNoMasRow(propTranslation, value);
                } else if (prop === 'word_mas') {
                    rows_word += yesNoMasRow(propTranslation, value);
                } else if (prop === 'powerpoint_mas') {
                    rows_ppt += yesNoMasRow(propTranslation, value);
                } else if (prop === 'outlook_mas') {
                    rows_outlook += yesNoMasRow(propTranslation, value);
                } else if (prop === 'onenote_mas') {
                    rows_onenote += yesNoMasRow(propTranslation, value);
                } else if (prop === 'onedrive_mas') {
                    rows_onedrive += yesNoMasRow(propTranslation, value);
                } else if (prop === 'skype_for_business_mas') {
                    rows_sfb += yesNoMasRow(propTranslation, value);
                } else if (prop === 'teams_mas') {
                    rows_teams += yesNoMasRow(propTranslation, value);

                // Format O365 user accounts
                } else if (prop === 'o365_user_accounts' && value !== '') {
                    var accountsHtml = String(value).split(', ').map(escapeHtml).join('<br>');
                    rows += rowHtml(propTranslation, accountsHtml);

                // AutoUpdate properties
                } else if (prop.indexOf('autoupdate_') > -1 || ['channelname', 'howtocheck', 'lastcheckforupdates', 'manifestserver', 'updatecache'].includes(prop)) {
                    if (prop === 'lastcheckforupdates' && !isNaN(value) && value !== '') {
                        const date = new Date(value * 1000);
                        rows_mau += rowHtml(propTranslation, '<span title="' + escAttr(moment(date).format('llll')) + '">' + escapeHtml(moment(date).fromNow()) + '</span>');
                    } else if (prop === 'channelname') {
                        rows_mau += rowHtml(propTranslation, channelLabel(value));
                    } else if (prop === 'howtocheck') {
                        rows_mau += rowHtml(propTranslation, howToCheckLabel(value));
                    } else {
                        rows_mau += textRow(propTranslation, value);
                    }

                // App-specific properties (generation years get severity labels)
                } else if (prop.indexOf('excel_') > -1) {
                    rows_excel += appFieldRow(propTranslation, prop, value);
                } else if (prop.indexOf('outlook_') > -1) {
                    rows_outlook += appFieldRow(propTranslation, prop, value);
                } else if (prop.indexOf('onenote_') > -1) {
                    rows_onenote += appFieldRow(propTranslation, prop, value);
                } else if (prop.indexOf('onedrive_') > -1) {
                    rows_onedrive += appFieldRow(propTranslation, prop, value);
                } else if (prop.indexOf('powerpoint_') > -1) {
                    rows_ppt += appFieldRow(propTranslation, prop, value);
                } else if (prop === 'remote_desktop_mas' || prop.indexOf('remote_desktop_') === 0) {
                    // Defer rows until version is known (classic RDP vs Windows App labels)
                    if (prop === 'remote_desktop_app_version' && parseInt(value, 10) < 11) {
                        rdp_win_app = 'rdp';
                    }
                    remoteDesktopProps.push({prop: prop, value: value});
                } else if (prop.indexOf('skype_for_business_') > -1) {
                    rows_sfb += textRow(propTranslation, value);
                } else if (prop.indexOf('teams_') > -1) {
                    rows_teams += textRow(propTranslation, value);
                } else if (prop.indexOf('word_') > -1) {
                    rows_word += appFieldRow(propTranslation, prop, value);
                } else if (prop.indexOf('company_portal_') > -1) {
                    rows_company_portal += textRow(propTranslation, value);
                } else if (prop.indexOf('edge_') > -1) {
                    rows_edge += textRow(propTranslation, value);
                } else if (prop.indexOf('atp_defender_') > -1) {
                    rows_defender += textRow(propTranslation, value);
                } else if (prop.indexOf('yammer_app_') > -1) {
                    rows_yammer += textRow(propTranslation, value);
                } else if (prop.indexOf('copilot_app_') > -1) {
                    rows_copilot += textRow(propTranslation, value);

                // Registered applications
                } else if (prop === 'registeredapplications') {
                    var reg_apps_data = null;
                    try {
                        reg_apps_data = JSON.parse(value);
                    } catch (err) {
                        reg_apps_data = null;
                    }
                    var regEmpty = !reg_apps_data
                        || typeof reg_apps_data !== 'object'
                        || Array.isArray(reg_apps_data)
                        || Object.keys(reg_apps_data).length === 0;
                    if (regEmpty) {
                        rows_reg_apps = '<tr><td>'+escapeHtml(i18n.t('ms_office.no_registeredapplications'))+'</td></tr>';
                    } else {
                        rows_reg_apps = buildRegisteredAppsTable(reg_apps_data);
                    }

                // Default case
                } else {
                    rows += textRow(propTranslation, value);
                }
            }

            // Build Remote Desktop / Windows App rows with the correct product labels
            $.each(remoteDesktopProps, function(_, item) {
                var labelKey = 'ms_office.' + item.prop;
                if (rdp_win_app === 'rdp') {
                    if (item.prop === 'remote_desktop_app_version') {
                        labelKey = 'ms_office.remote_desktop_classic_app_version';
                    } else if (item.prop === 'remote_desktop_mas') {
                        labelKey = 'ms_office.remote_desktop_classic_mas';
                    }
                }
                var label = i18n.t(labelKey);
                if (item.prop === 'remote_desktop_mas') {
                    rows_reportdestkop += yesNoMasRow(label, item.value);
                } else {
                    rows_reportdestkop += textRow(label, item.value);
                }
            });

            // Generate the main detail table
            html += `<div style="max-width:550px;">
                         <table class="table table-striped table-condensed">
                             <tbody>${rows}</tbody>
                         </table>
                     </div>`;

            // Registered apps block
            var regAppsWidth = (typeof d.registeredapplications !== "string") ? '400px' : '1050px';
            html += `<h4><i class="fa fa-registered"></i> ${i18n.t('ms_office.registeredapplications')}</h4>
                     <div style="max-width:${regAppsWidth};">
                         <table class="table table-striped table-condensed">
                             <tbody>${rows_reg_apps}</tbody>
                         </table>
                     </div>`;

            // MAU block
            if (rows_mau !== ''){
                html += `<h4><i class="fa fa-clock-o"></i> AutoUpdate</h4>
                         <div style="max-width:475px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_mau}</tbody>
                             </table>
                         </div>`;
            }

            // Excel block
            if (rows_excel !== ''){
                html += `<h4><i class="fa fa-file-excel-o"></i> Excel ${generationLabel(d.excel_office_generation)}</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_excel}</tbody>
                             </table>
                         </div>`;
            }

            // PowerPoint block
            if (rows_ppt !== ''){
                html += `<h4><i class="fa fa-file-powerpoint-o"></i> PowerPoint ${generationLabel(d.powerpoint_office_generation)}</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_ppt}</tbody>
                             </table>
                         </div>`;
            }

            // Outlook block
            if (rows_outlook !== ''){
                html += `<h4><i class="fa fa-envelope"></i> Outlook ${generationLabel(d.outlook_office_generation)}</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_outlook}</tbody>
                             </table>
                         </div>`;
            }

            // OneNote block
            if (rows_onenote !== ''){
                html += `<h4><i class="fa fa-sticky-note"></i> OneNote ${generationLabel(d.onenote_office_generation)}</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_onenote}</tbody>
                             </table>
                         </div>`;
            }

            // Word block
            if (rows_word !== ''){
                html += `<h4><i class="fa fa-file-word-o"></i> Word ${generationLabel(d.word_office_generation)}</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_word}</tbody>
                             </table>
                         </div>`;
            }

            // OneDrive block
            if (rows_onedrive !== ''){
                html += `<h4><i class="fa fa-cloud"></i> OneDrive</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_onedrive}</tbody>
                             </table>
                         </div>`;
            }

            // MS RDP block
            if (rows_reportdestkop !== '' && rdp_win_app == "rdp"){
                html += `<h4><i class="fa fa-desktop"></i> Remote Desktop</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_reportdestkop}</tbody>
                             </table>
                         </div>`;
            }

            // Windows App (eww) block
            if (rows_reportdestkop !== '' && rdp_win_app == "win"){
                html += `<h4><i class="fa fa-windows"></i> Windows App</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_reportdestkop}</tbody>
                             </table>
                         </div>`;
            }

            // SfB block
            if (rows_sfb !== ''){
                html += `<h4><i class="fa fa-skype"></i> Skype for Business</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_sfb}</tbody>
                             </table>
                         </div>`;
            }

            // Edge block
            if (rows_edge !== ''){
                html += `<h4><i class="fa fa-edge"></i> Edge</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_edge}</tbody>
                             </table>
                         </div>`;
            }

            // Teams block
            if (rows_teams !== ''){
                html += `<h4><i class="fa fa-users"></i> Teams</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_teams}</tbody>
                             </table>
                         </div>`;
            }

            // Company Portal block
            if (rows_company_portal !== ''){
                html += `<h4><i class="fa fa-building-o"></i> Company Portal</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_company_portal}</tbody>
                             </table>
                         </div>`;
            }

            // ATP Defender block
            if (rows_defender !== ''){
                html += `<h4><i class="fa fa-shield"></i> ATP Defender</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_defender}</tbody>
                             </table>
                         </div>`;
            }

            // Yammer block
            if (rows_yammer !== ''){
                html += `<h4><i class="fa fa-yoast"></i> Yammer</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_yammer}</tbody>
                             </table>
                         </div>`;
            }

            // Copilot block
            if (rows_copilot !== ''){
                html += `<h4><i class="fa fa-robot"></i> Copilot</h4>
                         <div style="max-width:350px;">
                             <table class="table table-striped table-condensed">
                                 <tbody>${rows_copilot}</tbody>
                             </table>
                         </div>`;
            }

            // Append the constructed HTML to the DOM once
            $msOfficeTab.append(html);
        });
    });
});
</script>
