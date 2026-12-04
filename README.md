Microsoft Office Module
==============

Gets data about MS Office applications, licensing, and updates on the clients.

Table Schema
------
* channelname - VARCHAR(255) - Name of the channel MAU uses to check for updates
* howtocheck - VARCHAR(255) - How MAU checks for updates
* lastcheckforupdates - bigint - Local time of client when MAU last checked for updates, in UNIX time
* manifestserver - VARCHAR(255) - Manifest server MAU uses, if set
* o365_license_count - INT(11) - How many Office 365 license were counted on client
* o365_detected - boolean - If at least one Office 365 license was detected
* shared_o365_license - boolean - Shared Office 365 license detected
* enablecheckforupdatesbutton - boolean - Check for updates button enabled
* sendalltelemetryenabled - boolean - MAU to send telemetry or not
* disableinsidercheckbox - boolean - If insider checkbox is disabled
* startdaemononapplaunch - boolean - MAU daemon launches on app start
* updatecache - VARCHAR(255) - MAU's update cache location, if set
* vl_license_type - VARCHAR(255) - Perpetual license type
* registeredapplications - longtext - JSON object of applications registered with MAU (keys = app names)
* mau_privilegedhelpertool - boolean - If MAU helper tool is installed
* autoupdate_app_version - VARCHAR(255) - MAU version
* autoupdate_mas - boolean - If MAU is from MAS
* excel_app_version - VARCHAR(255) - Excel version
* excel_mas - boolean - If Excel is from MAS
* excel_office_generation - INT(11) - Excel generation year from CFBundleShortVersionString (2011/2016/2019/2021/2024)
* onedrive_app_version - VARCHAR(255) - OneDrive version
* onedrive_mas - boolean - If OneDrive is from MAS
* onenote_app_version - VARCHAR(255) - OneNote version
* onenote_mas - boolean - If OneNote is from MAS
* onenote_office_generation - INT(11) - OneNote generation year (2011/2016/2019/2021/2024)
* outlook_app_version - VARCHAR(255) - Outlook version
* outlook_mas - boolean - If Outlook is from MAS
* outlook_office_generation - INT(11) - Outlook generation year (2011/2016/2019/2021/2024)
* powerpoint_app_version - VARCHAR(255) - PowerPoint version
* powerpoint_mas - boolean - If PowerPoint is from MAS
* powerpoint_office_generation - INT(11) - PowerPoint generation year (2011/2016/2019/2021/2024)
* remote_desktop_app_version - VARCHAR(255) - Windows App version
* remote_desktop_mas - boolean - If Windows App is from MAS
* skype_for_business_app_version - VARCHAR(255) - Skype for Business version
* skype_for_business_mas - boolean - If Skype for Business is from MAS
* word_app_version - VARCHAR(255) - Word version
* word_mas - boolean - If Word is from MAS
* word_office_generation - INT(11) - Word generation year (2011/2016/2019/2021/2024)
* suite_office_generation - INT(11) - Suite generation for mismatch widget/listing (Word→Excel→PowerPoint→Outlook→OneNote)

Office app generation (client script)
------
Derived from `CFBundleShortVersionString` major.minor with integer compare (not float).

| Generation | Version range |
|---|---|
| 2011 | ≤ 14.x |
| 2016 | 15.x – 16.16 |
| 2019 | 16.17 – 16.52 |
| 2021 | 16.53 – 16.88 |
| 2024 | ≥ 16.89 |

Sources: [Microsoft Learn – Office for Mac version numbers](https://learn.microsoft.com/en-us/microsoft-365-apps/mac/overview#version-numbers) (LTSC 2021 ≥ 16.53, LTSC 2024 ≥ 16.89); 2016 ends at 16.16 / 2019 starts at 16.17.

Generation is the version train (same binaries as Microsoft 365). License type (`vl_license_type` / O365) is detected separately.

`suite_office_generation` is the first non-zero of Word → Excel → PowerPoint → Outlook → OneNote. License mismatch widget/listing compare perpetual `Office YYYY %` (excludes stacked) against this field.

Retail / Home labels (for license-type widget `%Home%`):
* `Office Home Consumer License` — VNEXT `/Library/Microsoft/Office/Licenses` (yearless; avoids false year mismatch)
* `Office Home Perpetual License` — unrecognized V2 perpetual signature
* `Office 2011 Home License` — V1 non-VL
* Plus year-tagged Home and Student / Home and Business

* teams_app_version - VARCHAR(255) - Teams version
* teams_mas - boolean - If Teams is from MAS
* msupdate_check_enabled - boolean - Legacy MS Update flag (client always reports 0; collector unwired)
* company_portal_app_version - VARCHAR(255) - Company Portal version
* edge_app_version - VARCHAR(255) - Edge version
* atp_defender_app_version - VARCHAR(255) - Defender ATP version
* yammer_app_version - VARCHAR(255) - Yammer version
* o365_user_accounts - TEXT - A list of users and what Office 365 account they are signed into
* copilot_app_version - VARCHAR(255) - Copilot version

