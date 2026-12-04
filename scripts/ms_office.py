#!/usr/local/munkireport/munkireport-python3

# Some of the user elements are from the user_sessions.py script
# made by Clayton Burlison and Michael Lynn
# Other parts of the script from Paul Bowden's scripts found on his Github

# Version: 12
VERSION = '12'

import calendar
import subprocess
import os
import pwd
import re
import stat
import sys
import time
from collections.abc import Mapping, Sequence

sys.path.insert(0, '/usr/local/munkireport')

# Import ctypes before other framework imports to avoid conflicts
try:
    from ctypes import (CDLL,
                        Structure,
                        POINTER,
                        c_int64,
                        c_int32,
                        c_int16,
                        c_char,
                        c_uint32)
    from ctypes.util import find_library
except (AttributeError, ImportError) as e:
    # Python 3.12 ctypes compatibility issue - ctypes module is broken
    # This indicates a corrupted or incomplete Python 3.12 installation
    # The ctypes module itself fails to load, not our code
    error_msg = str(e) if e else "Unknown error"
    print(f"Error importing ctypes: {error_msg}", file=sys.stderr)
    print("This indicates a broken Python 3.12 installation. Please reinstall Python 3.12.", file=sys.stderr)
    sys.exit(1)

from munkilib import FoundationPlist
from CoreFoundation import CFPreferencesCopyAppValue, CFPreferencesAppValueIsForced

from SystemConfiguration import SCDynamicStoreCopyConsoleUser

# Apps / MAU paths scanned for versions and "is installed" (later merge overwrites).
# Classic Remote Desktop before Windows App so modern Windows App wins remote_desktop_*.
# Edge Canary/Dev/Beta before stable Edge; Defender ATP before Defender.app.
MS_OFFICE_SCAN_PATHS = (
    "/Applications/Microsoft Excel.app",
    "/Applications/Microsoft PowerPoint.app",
    "/Applications/Microsoft Outlook.app",
    "/Applications/Microsoft OneNote.app",
    "/Applications/Microsoft Remote Desktop.app",
    "/Applications/Windows App.app",
    "/Applications/Microsoft Word.app",
    "/Applications/OneDrive.app",
    # Stale transition name first so current Microsoft Teams.app wins if both exist
    "/Applications/Microsoft Teams (work or school).app",
    "/Applications/Microsoft Teams.app",
    "/Applications/Skype for Business.app",
    "/Applications/Company Portal.app",
    "/Applications/Microsoft Defender ATP.app",
    "/Applications/Microsoft Defender.app",
    "/Applications/Yammer.app",
    "/Applications/Microsoft 365 Copilot.app",
    "/Applications/Microsoft Edge Canary.app",
    "/Applications/Microsoft Edge Dev.app",
    "/Applications/Microsoft Edge Beta.app",
    "/Applications/Microsoft Edge.app",
    "/Library/Application Support/Microsoft/MAU2.0/Microsoft AutoUpdate.app",
)

_MAU_DOMAIN = 'com.microsoft.autoupdate2'
_MAX_TEXT_READ = 1024 * 1024
_user_homes_cache = None
# System trees root may read for Office/MAU prefs and license files
_SYSTEM_READ_ROOTS = (
    '/Library/Preferences',
    '/Library/Managed Preferences',
    '/Library/Microsoft',
    '/Library/Application Support/Microsoft',
    '/Applications',
    '/System/Applications',
)

class timeval(Structure):
    _fields_ = [
                ("tv_sec",  c_int64),
                ("tv_usec", c_int32),
               ]

class utmpx(Structure):
    _fields_ = [
                ("ut_user", c_char*256),
                ("ut_id",   c_char*4),
                ("ut_line", c_char*32),
                ("ut_pid",  c_int32),
                ("ut_type", c_int16),
                ("ut_tv",   timeval),
                ("ut_host", c_char*256),
                ("ut_pad",  c_uint32*16),
               ]

def _as_str(value):
    if value is None:
        return ''
    if isinstance(value, str):
        return value
    if isinstance(value, (bytes, bytearray)):
        return bytes(value).decode('utf-8', errors='ignore')
    # Reject containers (incl. PyObjC NSDictionary/NSArray — not Python dict/list)
    if isinstance(value, Mapping):
        return ''
    if isinstance(value, Sequence) and not isinstance(value, (str, bytes, bytearray)):
        return ''
    if isinstance(value, set):
        return ''
    # NSData-ish
    try:
        if hasattr(value, 'bytes') and not isinstance(value, (str, bytes, bytearray)):
            return ''
    except Exception:
        pass
    return str(value)

def _plist_get(pl, key, default=None):
    """Key lookup for dict or Foundation NSDictionary."""
    try:
        return pl[key]
    except (KeyError, TypeError):
        return default

def _user_home_dirs():
    """Real user home directories once per run (pwd first, dscl fallback)."""
    global _user_homes_cache
    if _user_homes_cache is not None:
        return _user_homes_cache
    homes = []
    try:
        for pw in pwd.getpwall():
            if pw.pw_uid < 500:
                continue
            home = pw.pw_dir
            if not home or home == '/var/empty' or not os.path.isdir(home):
                continue
            homes.append(home)
    except Exception:
        homes = []
    if not homes:
        try:
            cmd = ['/usr/bin/dscl', '.', '-readall', '/Users', 'NFSHomeDirectory']
            proc = subprocess.Popen(cmd, shell=False, bufsize=-1,
                    stdin=subprocess.PIPE,
                    stdout=subprocess.PIPE, stderr=subprocess.PIPE)
            (output, unused_error) = proc.communicate()
            for line in output.decode("utf-8", errors="ignore").split('\n'):
                if 'NFSHomeDirectory' in line and '/var/empty' not in line:
                    home = line.split('NFSHomeDirectory:', 1)[-1].strip()
                    if home:
                        homes.append(home)
        except Exception:
            pass
    _user_homes_cache = homes
    return homes


def _realpath(path):
    try:
        return os.path.realpath(path)
    except Exception:
        return None

def _is_under_root(path, root):
    """True if realpath(path) is realpath(root) or a descendant."""
    real = _realpath(path) if path else None
    root_real = _realpath(root) if root else None
    if not real or not root_real:
        return False
    return real == root_real or real.startswith(root_real + os.sep)

def _is_under_any(path, roots):
    for root in roots or ():
        if root and _is_under_root(path, root):
            return True
    return False

def _allowed_read_roots(under=None):
    """Roots a resolved path must stay under. under=str|iterable overrides default trees."""
    if under is None:
        roots = list(_SYSTEM_READ_ROOTS)
        try:
            roots.extend(_user_home_dirs())
        except Exception:
            pass
        return roots
    if isinstance(under, str):
        return [under]
    return list(under)

def _is_regular_file(path):
    """True only for regular files (not FIFO/socket/dir/symlink-to-special)."""
    try:
        return stat.S_ISREG(os.lstat(path).st_mode)
    except Exception:
        return False

def _resolved_readable_file(path, under=None, max_bytes=_MAX_TEXT_READ):
    """
    Return realpath of path if it is a bounded regular file under allowed roots.
    Resolving first blocks intermediate-directory symlink escapes out of a home/app tree.
    """
    if not path or not isinstance(path, str):
        return None
    real = _realpath(path)
    if not real:
        return None
    if not _is_under_any(real, _allowed_read_roots(under)):
        return None
    try:
        st = os.stat(real)
        if not stat.S_ISREG(st.st_mode) or st.st_size > max_bytes:
            return None
    except Exception:
        return None
    return real

def _is_safe_app_path(path):
    """Limit app / Info.plist reads to Applications / Microsoft support / user home."""
    if not path or not isinstance(path, str):
        return False
    real_path = _realpath(path)
    if not real_path:
        return False
    prefixes = (
        '/Applications/',
        '/Library/Application Support/Microsoft/',
        '/System/Applications/',
    )
    if any(real_path == p.rstrip('/') or real_path.startswith(p) for p in prefixes):
        return True
    try:
        home = get_user_path()
    except Exception:
        home = ''
    if home and _is_under_root(real_path, home):
        return True
    return False

def _read_plist_bounded(path, max_bytes=_MAX_TEXT_READ, under=None):
    """readPlist only for bounded regular files under allowed roots; None on failure."""
    real = _resolved_readable_file(path, under=under, max_bytes=max_bytes)
    if not real:
        return None
    try:
        pl = FoundationPlist.readPlist(real)
        return pl if isinstance(pl, Mapping) else None
    except Exception:
        return None

def _read_text_file(path, max_bytes=_MAX_TEXT_READ, under=None):
    """Read a regular file as text under allowed roots; never raise — returns '' on failure."""
    real = _resolved_readable_file(path, under=under, max_bytes=max_bytes)
    if not real:
        return ''
    try:
        flags = os.O_RDONLY
        if hasattr(os, 'O_NOFOLLOW'):
            flags |= os.O_NOFOLLOW
        fd = os.open(real, flags)
        try:
            with os.fdopen(fd, 'rb') as fh:
                fd = None
                data = fh.read(max_bytes + 1)
        finally:
            if fd is not None:
                try:
                    os.close(fd)
                except Exception:
                    pass
        if len(data) > max_bytes:
            data = data[:max_bytes]
        return data.decode('utf-8', errors='ignore')
    except Exception:
        return ''

def _mau_present():
    """True if Microsoft AutoUpdate (or its prefs) exists on this Mac."""
    return (
        os.path.exists('/Library/Application Support/Microsoft/MAU2.0/Microsoft AutoUpdate.app')
        or os.path.exists('/Library/Preferences/com.microsoft.autoupdate2.plist')
        or os.path.exists('/Library/Managed Preferences/com.microsoft.autoupdate2.plist')
        or os.path.exists('/Library/PrivilegedHelperTools/com.microsoft.autoupdate.helper')
    )

def _unix_from_mau_date(value):
    """Parse MAU/NSDate-ish values to UTC unix seconds; None if unusable."""
    if value is None:
        return None
    # PyObjC NSDate
    try:
        if hasattr(value, 'timeIntervalSince1970'):
            ts = int(value.timeIntervalSince1970())
            return ts if ts > 0 else None
    except Exception:
        pass
    text = _as_str(value).replace(' at ', ', ').strip()
    if not text or text.startswith('Dec 29, 1'):
        return None
    for pattern in ('%Y-%m-%d %H:%M:%S +0000', '%b %d, %Y, %I:%M:%S %p'):
        try:
            return int(calendar.timegm(time.strptime(text, pattern)))
        except Exception:
            continue
    return None

def _mau_pref_forced(key):
    try:
        return bool(CFPreferencesAppValueIsForced(key, _MAU_DOMAIN))
    except Exception:
        return False

def _apply_mau_cf_string(mau_config_items, key, dest_key):
    """Apply CFPreferences string only when forced or user value missing."""
    value = CFPreferencesCopyAppValue(key, _MAU_DOMAIN)
    if value is None:
        return
    if _mau_pref_forced(key) or dest_key not in mau_config_items:
        text = _as_str(value)
        if text != '':
            mau_config_items[dest_key] = text

def _apply_mau_cf_bool(mau_config_items, key, dest_key, default=None):
    value = CFPreferencesCopyAppValue(key, _MAU_DOMAIN)
    if value is not None and (_mau_pref_forced(key) or dest_key not in mau_config_items):
        mau_config_items[dest_key] = to_bool(value)
    elif dest_key not in mau_config_items and default is not None:
        mau_config_items[dest_key] = default

def get_mau_prefs():
    # Get the MAU's config as seen from the current or last person logged in
    # because some settings are user specific, then process forced/managed prefs

    mau_config_items = {}
    mau_config_items['msupdate_check_enabled'] = 0 # This is disabled because it doesn't really work
    has_mau = _mau_present()

    try:
        home = get_user_path()
        user_plist = os.path.join(home, 'Library/Preferences/com.microsoft.autoupdate2.plist') if home else ''
        # under=home blocks ~/Library/Preferences → symlink-out-of-home escapes
        mau_config = _read_plist_bounded(user_plist, under=home) if user_plist and home else None

        # FoundationPlist may return NSDictionary (Mapping but not dict)
        if isinstance(mau_config, Mapping):
            has_mau = True
            # Process user level config (per-key so one bad value does not skip the rest)
            for item in mau_config:
                try:
                    if item == 'UpdateCache':
                        mau_config_items['updatecache'] = _as_str(mau_config[item])
                    elif item == 'ManifestServer':
                        mau_config_items['manifestserver'] = _as_str(mau_config[item])
                    elif item == 'AutoUpdateVersion':
                        mau_config_items['autoupdateversion'] = _as_str(mau_config[item])
                    elif item == 'ChannelName':
                        mau_config_items['channelname'] = _as_str(mau_config[item])
                    elif item == 'HowToCheck':
                        mau_config_items['howtocheck'] = _as_str(mau_config[item])
                    elif item == 'LastCheckForUpdates' or item == 'LastUpdate':
                        ts = _unix_from_mau_date(mau_config[item])
                        if ts is not None:
                            prev = mau_config_items.get('lastcheckforupdates')
                            mau_config_items['lastcheckforupdates'] = ts if prev is None else max(int(prev), ts)
                    elif item == 'StartDaemonOnAppLaunch':
                        mau_config_items['startdaemononapplaunch'] = to_bool(mau_config[item])
                    elif item == 'Applications':
                        mau_config_items['registeredapplications'] = process_registered_apps(mau_config['Applications'])
                except Exception:
                    continue
    except Exception:
        pass

    try:
        # Forced/managed values override user; otherwise fill gaps only (match MAU)
        _apply_mau_cf_string(mau_config_items, 'UpdateCache', 'updatecache')
        _apply_mau_cf_string(mau_config_items, 'ManifestServer', 'manifestserver')
        _apply_mau_cf_string(mau_config_items, 'ChannelName', 'channelname')
        # Only invent MAU defaults when MAU is actually present (not Edge/OneDrive-only Macs)
        if has_mau and 'channelname' not in mau_config_items:
            mau_config_items['channelname'] = "Current"

        _apply_mau_cf_string(mau_config_items, 'HowToCheck', 'howtocheck')
        if has_mau:
            _apply_mau_cf_bool(mau_config_items, 'StartDaemonOnAppLaunch', 'startdaemononapplaunch', default=1)
            _apply_mau_cf_bool(mau_config_items, 'DisableInsiderCheckbox', 'disableinsidercheckbox', default=0)
            _apply_mau_cf_bool(mau_config_items, 'SendAllTelemetryEnabled', 'sendalltelemetryenabled', default=1)
            _apply_mau_cf_bool(mau_config_items, 'EnableCheckForUpdatesButton', 'enablecheckforupdatesbutton', default=1)
        else:
            _apply_mau_cf_bool(mau_config_items, 'StartDaemonOnAppLaunch', 'startdaemononapplaunch')
            _apply_mau_cf_bool(mau_config_items, 'DisableInsiderCheckbox', 'disableinsidercheckbox')
            _apply_mau_cf_bool(mau_config_items, 'SendAllTelemetryEnabled', 'sendalltelemetryenabled')
            _apply_mau_cf_bool(mau_config_items, 'EnableCheckForUpdatesButton', 'enablecheckforupdatesbutton')

        LastUpdate = CFPreferencesCopyAppValue('LastUpdate', _MAU_DOMAIN)
        if LastUpdate is not None:
            ts = _unix_from_mau_date(LastUpdate)
            if ts is not None:
                if _mau_pref_forced('LastUpdate') or 'lastcheckforupdates' not in mau_config_items:
                    mau_config_items['lastcheckforupdates'] = ts
                else:
                    mau_config_items['lastcheckforupdates'] = max(int(mau_config_items['lastcheckforupdates']), ts)

        try:
            Applications = CFPreferencesCopyAppValue('Applications', _MAU_DOMAIN)
            if Applications is not None:
                cf_apps = process_registered_apps(Applications)
                user_apps = mau_config_items.get('registeredapplications', {})
                if _mau_pref_forced('Applications'):
                    # Forced wins on key clash
                    mau_config_items['registeredapplications'] = merge_two_dicts(user_apps, cf_apps)
                else:
                    # System/CF as base; user-registered apps win on clash
                    mau_config_items['registeredapplications'] = merge_two_dicts(cf_apps, user_apps)
        except Exception:
            pass

    except Exception:
        pass

    # Always record helper status (do not skip if a pref parse failed above)
    if os.path.exists('/Library/PrivilegedHelperTools/com.microsoft.autoupdate.helper'):
        mau_config_items['mau_privilegedhelpertool'] = 1
    else:
        mau_config_items['mau_privilegedhelpertool'] = 0

    return mau_config_items

def process_registered_apps(apps):
    registered_apps = {}
    if not isinstance(apps, Mapping):
        return registered_apps

    for app in apps:
        try:
            app_name = app.split("/")[-1].split(".")[0]
            if app_name == "" or app_name == "com":
                continue
            app_info = apps[app]
            if not isinstance(app_info, Mapping):
                continue
            registered_apps[app_name] = {}
            for item in app_info:
                if item == 'Application ID':
                    registered_apps[app_name]['application_id'] = _as_str(app_info[item])
                    registered_apps[app_name]['applicationpath'] = _as_str(app)
                    try:
                        info_path = os.path.join(app, 'Contents', 'Info.plist')
                        # Bundle must be in allowed trees; Info.plist realpath must stay under the .app
                        if _is_safe_app_path(app):
                            app_real = _realpath(app)
                            info_plist = _read_plist_bounded(info_path, under=app_real) if app_real else None
                            if info_plist is not None:
                                # Normalize spaces so "Windows App" / "Microsoft Remote Desktop" match
                                app_name_key = app_name.lower().replace(' ', '_')
                                use_short = any(
                                    token in app_name_key
                                    for token in (
                                        'remote_desktop', 'windows_app', 'onedrive',
                                        'teams', 'company', 'edge',
                                    )
                                )
                                ver_key = 'CFBundleShortVersionString' if use_short else 'CFBundleVersion'
                                ver = _plist_get(info_plist, ver_key)
                                if ver is not None:
                                    registered_apps[app_name]['versionondisk'] = _as_str(ver)
                    except Exception:
                        pass
                elif item == 'Last Update Seen':
                    ts = _unix_from_mau_date(app_info[item])
                    if ts is not None:
                        registered_apps[app_name]['lastupdateseen'] = str(ts)
        except Exception:
            continue

    return registered_apps

def get_msupdate_update_check(mau_update_items):
    # Quickly check for updates as the current or last person logged in
    # This is disabled and unused as of 2024-10-15
    try:
        username=current_user()

        cmd = ['/bin/launchctl', 'asuser', get_uid(username), '/usr/bin/sudo', '-u', username, '/Library/Application Support/Microsoft/MAU2.0/Microsoft AutoUpdate.app/Contents/MacOS/msupdate', '-l', '-f','plist']

        proc = subprocess.Popen(cmd, shell=False, bufsize=-1,
                                stdin=subprocess.PIPE,
                                stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        (output, unused_error) = proc.communicate()

        mau_update = FoundationPlist.readPlistFromString(output.split(b"\n",2)[2])

        for app in mau_update:
            app_name = app['ApplicationToBeUpdatedPath'].split("/")[-1].split(".")[0]
            for item in app:
                if item == 'Application ID':
                    mau_update_items['registeredapplications'][app_name]['application_id'] = app[item]
               # elif item == 'ApplicationToBeUpdatedPath':
               #     mau_update_items['registeredapplications'][app_name]['applicationpathtobeupdated'] = app[item]
                elif item == 'Baseline Version':
                    mau_update_items['registeredapplications'][app_name]['baseline_version'] = app[item]
                elif item == 'Date':
                    mau_update_items['registeredapplications'][app_name]['date'] = app[item]
                elif item == 'FullUpdaterLocation':
                    mau_update_items['registeredapplications'][app_name]['fullupdaterlocation'] = app[item]
                elif item == 'FullUpdaterSize':
                    mau_update_items['registeredapplications'][app_name]['fullupdatersize'] = app[item]
                elif item == 'Location':
                    mau_update_items['registeredapplications'][app_name]['deltalocation'] = app[item]
                elif item == 'Payload':
                    mau_update_items['registeredapplications'][app_name]['payload'] = app[item]
                elif item == 'Size':
                    mau_update_items['registeredapplications'][app_name]['deltasize'] = app[item]
                elif item == 'Title':
                    mau_update_items['registeredapplications'][app_name]['title'] = app[item]
                elif item == 'Update Version':
                    mau_update_items['registeredapplications'][app_name]['update_version'] = app[item]
        return (mau_update_items)

    except Exception:
        return {}

def _vnext_has_license_file(root, max_depth=4):
    """True if a non-empty regular file exists under the VNEXT Licenses tree."""
    if not root or not os.path.isdir(root):
        return False
    root = os.path.realpath(root)
    try:
        for dirpath, dirnames, filenames in os.walk(root):
            rel = os.path.relpath(dirpath, root)
            depth = 0 if rel == '.' else rel.count(os.sep) + 1
            if depth >= max_depth:
                dirnames[:] = []
            for name in filenames:
                if name.startswith('.'):
                    continue
                path = os.path.join(dirpath, name)
                if _read_text_file(path, under=root):
                    return True
    except Exception:
        return False
    return False

def vl_license_detect():
    # Detect perpetual/volume license type (Paul Bowden signatures + Jamf 2024 VL)

    v2_path = '/Library/Preferences/com.microsoft.office.licensingV2.plist'
    v1_path = '/Library/Preferences/com.microsoft.office.licensing.plist'
    # Bowden Unlicense: consumer perpetual (Home) lives under this path
    vnext_path = '/Library/Microsoft/Office/Licenses'
    prefs_root = '/Library/Preferences'

    if os.path.exists(v2_path):
        office_vl = _read_text_file(v2_path, under=prefs_root)
        if office_vl:
            has_2024 = 'Bozo+MzVxzFzbIo+hhzTl41DwAFJEitHSg5IiCEeuI' in office_vl
            has_2024_prev = 'Bozo+MzVxzFzbIo+hhzTl4hlrSMvpMqJ/gUHjvPE8/' in office_vl
            has_2021_prev = 'Bozo+MzVxzFzbIo+hhzTl43O7w5oMsJ7M3Q4vhvz/j' in office_vl
            has_2021 = 'Bozo+MzVxzFzbIo+hhzTl4xkRZSjOUX8J8nIgpXuMa' in office_vl
            has_2019 = 'A7vRjN2l/dCJHZOm8LKan11/zCYPCRpyChB6lOrgfi' in office_vl
            has_2019_prev = 'Bozo+MzVxzFzbIo+hhzTl4JKv18WeUuUhLXtH0z36s' in office_vl
            has_2016 = 'A7vRjN2l/dCJHZOm8LKan1Jax2s2f21lEF8Pe11Y+V' in office_vl

            # Stacked pairs before single-year (require both year signatures)
            if has_2024 and has_2021:
                vl_license = "Office 2024/2021 Volume License (Stacked)"
            elif has_2024:
                vl_license = "Office 2024 Volume License"
            elif has_2024_prev:
                vl_license = "Office 2024 Preview Volume License"
            elif has_2021_prev:
                vl_license = "Office 2021 Preview Volume License"
            elif has_2021 and has_2019:
                vl_license = "Office 2021/2019 Volume License (Stacked)"
            elif has_2021:
                vl_license = "Office 2021 Volume License"
            elif has_2019 and has_2016:
                vl_license = "Office 2019/2016 Volume License (Stacked)"
            elif has_2019:
                vl_license = "Office 2019 Volume License"
            elif has_2019_prev:
                vl_license = "Office 2019 Preview Volume License"
            elif has_2016:
                vl_license = "Office 2016 Volume License"
            elif 'DrL/l9tx4T9MsjKloHI5eX' in office_vl:
                vl_license = "Office 2016 Home and Business License"
            elif 'C8l2E2OeU13/p1FPI6EJAn' in office_vl:
                vl_license = "Office 2016 Home and Student License"
            elif 'Bozo+MzVxzFzbIo+hhzTl4m' in office_vl:
                vl_license = "Office 2019 Home and Business License"
            elif 'Bozo+MzVxzFzbIo+hhzTl4j' in office_vl:
                vl_license = "Office 2019 Home and Student License"
            else:
                # Known V2 plist but unrecognized signature (incl. newer retail).
                # "Home" keeps this in the retail bucket / %Home% listing filter.
                vl_license = "Office Home Perpetual License"

            return {"vl_license_type": vl_license}
        # Unreadable V2 — do not guess retail via VNEXT
        return {}

    if _vnext_has_license_file(vnext_path):
        # Yearless: same path is used for 2021/2024 Home consumer; avoid false year mismatch
        return {"vl_license_type": "Office Home Consumer License"}

    if os.path.exists(v1_path):
        office_vl = _read_text_file(v1_path, under=prefs_root)
        if office_vl:
            if 'A7vRjN2l/dCJHZOm8LKan1E3WP6ExkrygJtGyujbPR' in office_vl:
                vl_license = "Office 2011 Volume License"
            else:
                # Include "Home" so retail widget/listing %Home% matches
                vl_license = "Office 2011 Home License"
            return {"vl_license_type": vl_license}

    return {}

def _activation_email_accounts():
    """Build 'user - email' list once from Office prefs (Mapping-safe)."""
    out = []
    for home in _user_home_dirs():
        pref = os.path.join(home, 'Library/Preferences/com.microsoft.office.plist')
        pl = _read_plist_bounded(pref, under=home)
        if pl is None:
            continue
        try:
            email = pl['OfficeActivationEmailAddress']
        except (KeyError, TypeError):
            continue
        email = _as_str(email).strip()
        if not email:
            continue
        label = home.replace('/Users/', '').lstrip('/') or home
        out.append(label + " - " + email)
    return out

def o365_license_detect():
    # Check all users' home folders for Office 365 license

    o365_count = 0
    o365_detect = 0

    for home in _user_home_dirs():
        office_gc = os.path.join(home, 'Library/Group Containers/UBF8T346G9.Office')
        userpath1 = os.path.join(office_gc, 'com.microsoft.Office365V2.plist')
        userpath2 = os.path.join(office_gc, 'com.microsoft.O4kTOBJ0M5ITQxATLEJkQ40SNwQDNtQUOxATL1YUNxQUO2E0e.plist')
        userpath3 = os.path.join(office_gc, 'O4kTOBJ0M5ITQxATLEJkQ40SNwQDNtQUOxATL1YUNxQUO2E0e')

        userpath4 = False
        licenses5 = os.path.join(office_gc, 'Licenses/5')
        # Only treat Licenses/5 as present if its realpath stays under this home
        if _is_under_root(licenses5, home) and os.path.isdir(_realpath(licenses5) or ''):
            # This directory is now protected by TCC on macOS 15+
            try:
                for licenseFile in os.listdir(licenses5):
                    if licenseFile.startswith('.'):
                        continue
                    license_path = os.path.join(licenses5, licenseFile)
                    license_file_contents = _read_text_file(license_path, under=home)
                    # This file is weird, we have to check for {
                    if '{' in license_file_contents:
                        userpath4 = True
                        break
            except Exception:
                # Assume yes to having an O365 license if directory exists
                userpath4 = True

        # Existence of O365 marker paths — require containment under home
        o365_markers = (
            _resolved_readable_file(userpath1, under=home) is not None
            or _resolved_readable_file(userpath2, under=home) is not None
            or (_is_under_root(userpath3, home) and os.path.exists(userpath3))
            or userpath4
        )
        if o365_markers:
            o365_count += 1
            o365_detect = 1

    o365_user_accounts = ""
    if o365_detect:
        o365_user_accounts = ", ".join(_activation_email_accounts())

    return {"o365_license_count": o365_count, "o365_detected": o365_detect, "o365_user_accounts": o365_user_accounts}

def shared_o365_license_detect():
    # Check if there is a shared Office 365 license in use

    if (os.path.exists("/Library/Application Support/Microsoft/Office365/com.microsoft.Office365.plist")):
        shared_o365 = {"shared_o365_license":1}
    else:
        shared_o365 = {"shared_o365_license":0}

    return shared_o365   

def _resolve_app_info_plist(app_path):
    """Return (bundle_path, info_plist_path) for a contained Info.plist, or (None, None)."""
    # Classic Remote Desktop: if modern Windows App is installed, skip — that scan owns remote_desktop_*
    if "Microsoft Remote Desktop" in app_path:
        win_app = app_path.replace("Microsoft Remote Desktop", "Windows App")
        if os.path.exists(win_app):
            return None, None
    candidates = [app_path]
    if any(name in app_path for name in ("Excel", "Outlook", "PowerPoint", "Word", "OneNote")):
        candidates.append(app_path.replace("Applications", "Applications/Microsoft Office 2011/", 1))
    for base in candidates:
        if not _is_safe_app_path(base):
            continue
        base_real = _realpath(base)
        if not base_real:
            continue
        info_path = os.path.join(base, "Contents", "Info.plist")
        # Info.plist realpath must stay under the .app (blocks Contents → symlink escape)
        if _resolved_readable_file(info_path, under=base_real):
            return base, info_path
    return None, None

def get_app_data(app_path):
    # Read in Info.plist for processing 

    try:
        resolved_path, info_path = _resolve_app_info_plist(app_path)
        if not info_path:
            return {}
        app_real = _realpath(resolved_path) if resolved_path else None
        info_plist = _read_plist_bounded(info_path, under=app_real) if app_real else None
        if info_plist is None:
            return {}

        app_name = app_path.split("/")[-1].split(".")[0].replace("Microsoft ", "").replace(" Beta", "").replace(" Canary", "").replace(" Dev", "").replace(" ", "_").lower()
        # Map derived names onto DB column prefixes
        name_aliases = {
            'defender_atp': 'atp_defender',
            'defender': 'atp_defender',
            '365_copilot': 'copilot',
            'windows_app': 'remote_desktop',
            'teams_(work_or_school)': 'teams',
        }
        app_name = name_aliases.get(app_name, app_name)

        app_data = {}
        if "remote_desktop" in app_name or "onedrive" in app_name or "teams" in app_name or "company" in app_name or "edge" in app_name:
            ver = _plist_get(info_plist, 'CFBundleShortVersionString')
        else:
            ver = _plist_get(info_plist, 'CFBundleVersion')
        if ver is None:
            return {}
        app_data[app_name+'_app_version'] = _as_str(ver)

        # Office generation from CFBundleShortVersionString major.minor (integer compare;
        # float() mis-buckets 16.100+ as 2016). Boundaries from Microsoft:
        # 2016 ends 16.16; 2019 from 16.17; 2021 from 16.53; 2024 from 16.89
        # https://learn.microsoft.com/en-us/microsoft-365-apps/mac/overview#version-numbers
        office_apps = ("excel", "outlook", "onenote", "powerpoint", "word")
        if any(name in app_name for name in office_apps):
            major = None
            minor = None
            has_minor = False
            try:
                short_ver = _as_str(_plist_get(info_plist, 'CFBundleShortVersionString', '')).strip()
                ver_match = re.match(
                    r'^(\d+)(?:\.(\d+))?',
                    short_ver
                )
                if ver_match:
                    major = int(ver_match.group(1))
                    if ver_match.group(2) is not None:
                        minor = int(ver_match.group(2))
                        has_minor = True
            except (ValueError, TypeError):
                major = None
                minor = None
                has_minor = False

            if major is not None:
                if major <= 14:
                    app_data[app_name + '_office_generation'] = 2011
                elif major == 15:
                    app_data[app_name + '_office_generation'] = 2016
                elif major == 16 and not has_minor:
                    # Bare "16" is ambiguous — leave generation unset
                    pass
                elif major == 16 and minor <= 16:
                    app_data[app_name + '_office_generation'] = 2016
                elif major == 16 and minor <= 52:
                    app_data[app_name + '_office_generation'] = 2019
                elif major == 16 and minor <= 88:
                    app_data[app_name + '_office_generation'] = 2021
                elif major == 16:
                    # 16.89+ (Office LTSC 2024 / current Microsoft 365)
                    app_data[app_name + '_office_generation'] = 2024
                # major > 16: leave unset until a known boundary exists

        # Check if app is a Mac App Store app (use resolved bundle path)
        mas_path = resolved_path or app_path
        if os.path.exists(mas_path+"/Contents/_MASReceipt") and "autoupdate" not in app_name and "skype" not in app_name and "company" not in app_name and "edge" not in app_name and "defender" not in app_name and "yammer" not in app_name:
            app_data[app_name+'_mas'] = 1
        elif (( "excel" in app_name or "outlook" in app_name or "powerpoint" in app_name or "word" in app_name ) and app_data.get(app_name+'_office_generation') == 2011) or "autoupdate" in app_name or "skype" in app_name or "company" in app_name or "edge" in app_name or "defender" in app_name or "yammer" in app_name or "copilot" in app_name:
            # Do nothing as app is an Office 2011 app or not in the app store
            pass
        else:
            app_data[app_name+'_mas'] = 0

        return app_data
    except Exception:
        return {}

def to_bool(s):
    if s == True:
        return 1
    else:
        return 0

def merge_two_dicts(x, y):
    z = x.copy()
    z.update(y)
    return z

def current_user():

    # local constants
    c = CDLL(find_library("System"))
    username = (SCDynamicStoreCopyConsoleUser(None, None, None) or [None])[0]
    username = [username,""][username in ["loginwindow", None, ""]]

    # If we can't get the current user, get last console login
    if username == "":
        setutxent_wtmp = c.setutxent_wtmp
        setutxent_wtmp.restype = None
        try:
            setutxent_wtmp.argtypes = [c_int32]
        except Exception:
            pass
        getutxent_wtmp = c.getutxent_wtmp
        getutxent_wtmp.restype = POINTER(utmpx)
        # endutxent_wtmp closes; setutxent_wtmp rewinds (do not bind end → set)
        endutxent_wtmp = c.endutxent_wtmp
        endutxent_wtmp.restype = None
        setutxent_wtmp(0)
        entry = getutxent_wtmp()
        while entry:
            # getutxent_wtmp uses a static buffer — copy fields before advancing
            e = entry.contents
            ut_type = e.ut_type
            ut_line = bytes(e.ut_line).split(b'\0')[0]
            user = _as_str(bytes(e.ut_user).split(b'\0')[0])
            entry = getutxent_wtmp()
            if ut_type == 7 and ut_line == b"console" and user not in ("", "root"):
                endutxent_wtmp()
                return user
        endutxent_wtmp()
        return ""
    else:
        return _as_str(username)

def get_uid(username):
    cmd = ['/usr/bin/id', '-u', username]
    proc = subprocess.Popen(cmd, shell=False, bufsize=-1,
                            stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    (output, unused_error) = proc.communicate()
    return output.decode("utf-8", errors="ignore").strip()

def get_user_path():

    # Attempt to get currently logged in person
    username = (SCDynamicStoreCopyConsoleUser(None, None, None) or [None])[0]
    username = [username,""][username in ["loginwindow", None, ""]]

    # If we can't get the current user, get last console login
    if username == "":
        username = current_user()

    username = _as_str(username)
    if not username:
        return ""

    try:
        return pwd.getpwnam(username).pw_dir
    except Exception:
        pass

    # Get the user's home folder
    cmd = ['/usr/bin/dscl', '.', '-read', '/Users/'+username, 'NFSHomeDirectory']
    proc = subprocess.Popen(cmd, shell=False, bufsize=-1,
                            stdin=subprocess.PIPE,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    (output, unused_error) = proc.communicate()
    parts = output.decode("utf-8", errors="ignore").split(" ", 1)
    if len(parts) < 2:
        return ""
    return parts[1].strip()

def get_user_prefs():
    prefs = []
    for home in _user_home_dirs():
        user_pref = os.path.join(home, 'Library/Preferences/com.microsoft.office.plist')
        if _resolved_readable_file(user_pref, under=home):
            prefs.append(user_pref)
    return '\n'.join(prefs)

def is_office_installed():
    # Same app set as version collection, plus license / user-pref fallbacks
    for app in MS_OFFICE_SCAN_PATHS:
        if os.path.exists(app):
            return True

    # Check for Office license files
    if os.path.exists("/Library/Preferences/com.microsoft.office.licensingV2.plist"):
        return True
    if os.path.exists("/Library/Preferences/com.microsoft.office.licensing.plist"):
        return True

    # Check for user Office preferences (at least one user might have Office)
    try:
        user_prefs = get_user_prefs()
        if user_prefs:
            return True
    except Exception:
        pass

    return False

def main():

    # Check if MS Office is installed, create empty plist if not
    if not is_office_installed():
        cachedir = '%s/cache' % os.path.dirname(os.path.realpath(__file__))
        try:
            os.makedirs(cachedir, exist_ok=True)
        except:
            pass
        output_plist = os.path.join(cachedir, 'ms_office.plist')
        # Create empty plist (clear stale on write failure)
        try:
            FoundationPlist.writePlist({}, output_plist)
        except Exception:
            try:
                if os.path.exists(output_plist):
                    os.remove(output_plist)
            except Exception:
                pass
        sys.exit(0)

    # Get results — each collector isolated so one failure cannot leave a stale cache
    result = dict()

    def _safe_merge(fn, *args):
        try:
            return merge_two_dicts(result, fn(*args) if args else fn())
        except Exception:
            return result

    result = _safe_merge(get_mau_prefs)
    result = _safe_merge(vl_license_detect)
    result = _safe_merge(o365_license_detect)
    result = _safe_merge(shared_o365_license_detect)
    for app_path in MS_OFFICE_SCAN_PATHS:
        result = _safe_merge(get_app_data, app_path)

    # suite_office_generation is derived once server-side in Ms_office_model::process()

    # Write office results to cache
    cachedir = '%s/cache' % os.path.dirname(os.path.realpath(__file__))
    try:
        os.makedirs(cachedir, exist_ok=True)
    except Exception:
        pass
    output_plist = os.path.join(cachedir, 'ms_office.plist')
    try:
        FoundationPlist.writePlist(result, output_plist)
    except Exception:
        sys.stderr.write('ms_office: failed to write cache %s\n' % output_plist)
        # Drop stale cache so upload does not re-report old data as current
        try:
            if os.path.exists(output_plist):
                os.remove(output_plist)
        except Exception:
            pass
        sys.exit(0)

if __name__ == "__main__":
    main()
